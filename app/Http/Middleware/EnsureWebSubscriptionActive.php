<?php

namespace App\Http\Middleware;

use App\Services\SubscriptionService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks Web Dashboard access for Owner/Employee accounts whose company is on Free or Expired status.
 */
class EnsureWebSubscriptionActive
{
    public function __construct(protected SubscriptionService $subscriptionService) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (!Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();

        if ($user->isAdmin()) {
            return $next($request);
        }

        $company = $user->getCompany();
        if (!$company) {
            return $this->denyAccess($request, 'Akun Anda belum terhubung dengan perusahaan yang memiliki langganan aktif.');
        }

        $check = $this->subscriptionService->checkFeatureAccess($company, 'web_dashboard');
        if (!$check['allowed']) {
            return $this->denyAccess(
                $request,
                'Akses Web Dashboard hanya tersedia untuk perusahaan dengan paket Trial atau Premium aktif. Silakan aktivasi atau perpanjang paket melalui aplikasi mobile.'
            );
        }

        return $next($request);
    }

    protected function denyAccess(Request $request, string $message): Response
    {
        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json([
                'status' => false,
                'code' => 'PREMIUM_REQUIRED',
                'message' => $message,
            ], 403);
        }

        Auth::logout();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return redirect()->route('login')->withErrors([
            'email' => $message,
        ]);
    }
}
