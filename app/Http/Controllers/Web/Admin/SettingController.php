<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Services\XenditService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class SettingController extends Controller
{
    public function __construct(protected XenditService $xenditService) {}

    public function index()
    {
        $settings = [
            'app_name' => config('app.name', 'Absensi Gaji'),
            'support_email' => PlatformSetting::getValue('support_email', 'support@absensigaji.com'),
            'support_phone' => PlatformSetting::getValue('support_phone', '+62 812-3456-7890'),
            'trial_days' => PlatformSetting::getInt('trial_days', 30),
            'payment_admin_fee' => PlatformSetting::getInt('payment_admin_fee', 10000),
            'payment_tax_percent' => (float) PlatformSetting::getValue('payment_tax_percent', '0'),
            'payment_categories' => $this->xenditService->getPaymentCategoriesConfig(),
            'active_payment_methods_count' => count($this->xenditService->getActivePaymentMethods()),
            'maintenance_mode' => false,
            'allow_registration' => true,
            'default_currency' => 'IDR',
            'system_version' => 'v2.5.0-L13',
            'php_version' => PHP_VERSION,
            'laravel_version' => app()->version(),
            'xendit_configured' => !empty(config('services.xendit.secret_key')) && !empty(config('services.xendit.callback_token')),
        ];

        return Inertia::render('Admin/Settings/Index', [
            'settings' => $settings,
            'paymentCatalog' => XenditService::PAYMENT_CATALOG,
        ]);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'support_email' => 'required|email|max:255',
            'support_phone' => 'required|string|max:30',
            'trial_days' => 'required|integer|min:1|max:90',
            'payment_admin_fee' => 'required|integer|min:0|max:1000000',
            'payment_tax_percent' => 'required|numeric|min:0|max:100',
            'payment_categories' => 'nullable|array',
        ]);

        if ($request->has('payment_categories')) {
            $sanitizedCategories = $this->validateAndSanitizeCategories(
                (array) $request->input('payment_categories', [])
            );

            PlatformSetting::setValue('xendit_payment_methods_config', json_encode($sanitizedCategories));
        }

        foreach (['support_email', 'support_phone', 'trial_days', 'payment_admin_fee', 'payment_tax_percent'] as $key) {
            PlatformSetting::setValue($key, $validated[$key]);
        }

        return back()->with('success', 'Pengaturan platform, biaya admin, dan metode pembayaran Xendit berhasil diperbarui.');
    }

    /**
     * Validate each enabled category has >= 1 valid channel and >= 1 total channel active globally.
     *
     * @param  array<string, mixed>  $inputCategories
     * @return array<string, array{enabled: bool, channels: array<int, string>}>
     */
    protected function validateAndSanitizeCategories(array $inputCategories): array
    {
        $result = [];
        $errors = [];
        $totalActiveChannels = 0;

        foreach (XenditService::PAYMENT_CATALOG as $category) {
            $key = $category['key'];
            $label = $category['label'];
            $validCodes = collect($category['channels'])->pluck('code')->all();
            $entry = $inputCategories[$key] ?? ['enabled' => false, 'channels' => []];

            $enabled = filter_var($entry['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $channels = array_values(array_unique(array_intersect(
                $validCodes,
                array_map('strval', (array) ($entry['channels'] ?? []))
            )));

            if ($enabled && empty($channels)) {
                $errors["payment_categories.{$key}"] = "Kategori {$label} aktif: wajib pilih minimal 1 metode pembayaran di dalamnya.";
            }

            if ($enabled) {
                $totalActiveChannels += count($channels);
            }

            $result[$key] = [
                'enabled' => $enabled,
                'channels' => $channels,
            ];
        }

        if ($totalActiveChannels === 0 && empty($errors)) {
            $errors['payment_categories'] = 'Pilih minimal 1 kategori dan 1 metode pembayaran aktif.';
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return $result;
    }
}
