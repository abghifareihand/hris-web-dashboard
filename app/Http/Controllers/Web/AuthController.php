<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Mail\SendOtpMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Inertia\Inertia;

class AuthController extends Controller
{
    public function showLoginForm()
    {
        return Inertia::render('Login');
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required',
        ]);

        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            $user = Auth::user();
            $request->session()->regenerate();

            if ($user->role === 'owner' || $user->role === 'employee') {
                $company = $user->getCompany();
                if ($company) {
                    $subCheck = app(\App\Services\SubscriptionService::class)->checkFeatureAccess($company, 'web_dashboard');
                    if (!$subCheck['allowed']) {
                        Auth::logout();
                        $request->session()->invalidate();
                        $request->session()->regenerateToken();

                        return back()->withErrors([
                            'email' => 'Akses Web Dashboard hanya tersedia untuk perusahaan dengan paket Trial atau Premium aktif. Silakan aktivasi atau perpanjang melalui aplikasi mobile.',
                        ])->onlyInput('email');
                    }
                }

                return redirect()->intended(route('owner.dashboard'));
            }

            Auth::logout();
            return back()->withErrors([
                'email' => 'Akun anda tidak memiliki akses ke portal ini.',
            ])->onlyInput('email');
        }

        return back()->withErrors([
            'email' => 'Email atau password salah.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('info', 'Anda telah berhasil keluar.');
    }

    public function showForgotPasswordForm()
    {
        return Inertia::render('ForgotPassword');
    }

    public function sendForgotPasswordOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
        ]);

        $email = strtolower(trim($request->input('email')));
        $user = $this->findPortalUserByEmail($email);

        if (!$user) {
            return back()->withErrors([
                'email' => 'Email belum terdaftar di sistem.',
            ])->withInput();
        }

        $otp = (string) random_int(100000, 999999);
        Cache::put($this->resetOtpCacheKey($email), $otp, now()->addMinutes(5));

        try {
            Mail::to($user->email)->send(new SendOtpMail($otp, 'reset_password'));
        } catch (\Exception $e) {
            Log::error("Gagal mengirim email OTP reset password web ke {$user->email}: " . $e->getMessage());

            return back()->withErrors([
                'email' => 'Gagal mengirim email OTP. Silakan periksa konfigurasi email server atau coba lagi nanti.',
            ])->withInput();
        }

        return back()->with('success', "Kode OTP telah dikirim ke {$user->email}. Silakan periksa kotak masuk atau folder spam.");
    }

    public function verifyForgotPasswordOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255',
            'otp' => 'required|string|size:6',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.size' => 'Kode OTP harus terdiri dari 6 digit.',
        ]);

        $email = strtolower(trim($request->input('email')));
        $user = $this->findPortalUserByEmail($email);

        if (!$user || !$this->isValidResetOtp($user->email, (string) $request->input('otp'))) {
            return back()->withErrors([
                'otp' => 'Kode OTP salah atau telah kadaluarsa. Silakan periksa kembali email Anda atau kirim ulang kode.',
            ]);
        }

        return back()->with('success', 'Kode OTP terverifikasi. Silakan buat password baru Anda.');
    }

    public function resetForgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email|max:255',
            'otp' => 'required|string|size:6',
            'password' => 'required|string|min:8|confirmed',
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.size' => 'Kode OTP harus terdiri dari 6 digit.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi password tidak cocok.',
        ]);

        $email = strtolower(trim($request->input('email')));
        $user = $this->findPortalUserByEmail($email);

        if (!$user) {
            return back()->withErrors([
                'email' => 'Email belum terdaftar di sistem.',
            ]);
        }

        if (!$this->isValidResetOtp($user->email, (string) $request->input('otp'))) {
            return back()->withErrors([
                'otp' => 'Kode OTP salah atau telah kadaluarsa. Silakan kirim ulang kode OTP.',
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($request->input('password')),
            'remember_token' => Str::random(60),
        ])->save();

        // Revoke active Sanctum tokens after password reset
        $user->tokens()->delete();

        Cache::forget($this->resetOtpCacheKey($user->email));

        return redirect()->route('login')->with('success', 'Password berhasil diubah. Silakan login dengan password baru Anda.');
    }

    private function findPortalUserByEmail(string $email): ?User
    {
        return User::whereRaw('LOWER(email) = ?', [strtolower($email)])
            ->whereIn('role', ['owner', 'employee'])
            ->first();
    }

    private function resetOtpCacheKey(string $email): string
    {
        return 'otp_reset_password_' . strtolower(trim($email));
    }

    private function isValidResetOtp(string $email, string $otp): bool
    {
        $cachedOtp = Cache::get($this->resetOtpCacheKey($email));

        return is_string($cachedOtp) && $cachedOtp !== '' && hash_equals($cachedOtp, trim($otp));
    }
}
