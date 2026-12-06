<?php

namespace App\Services;

use App\Models\PlatformSetting;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Xendit\Invoice;
use Xendit\Xendit;

/**
 * Wrapper around xendit/xendit-php v2 Invoice SDK for SaaS subscription payments.
 */
class XenditService
{
    /**
     * Canonical Xendit payment categories and their supported channel codes.
     */
    public const PAYMENT_CATALOG = [
        [
            'key' => 'bank_transfer',
            'label' => 'Transfer Bank',
            'description' => 'Virtual Account bank di Indonesia.',
            'default_enabled' => true,
            'channels' => [
                ['code' => 'BCA', 'label' => 'BCA', 'default' => true],
                ['code' => 'MANDIRI', 'label' => 'Mandiri', 'default' => true],
                ['code' => 'BRI', 'label' => 'BRI', 'default' => true],
                ['code' => 'BNI', 'label' => 'BNI', 'default' => true],
                ['code' => 'PERMATA', 'label' => 'Permata', 'default' => true],
                ['code' => 'BSI', 'label' => 'BSI', 'default' => true],
                ['code' => 'CIMB', 'label' => 'CIMB Niaga', 'default' => false],
                ['code' => 'MUAMALAT', 'label' => 'Muamalat', 'default' => false],
                ['code' => 'BJB', 'label' => 'BJB', 'default' => false],
                ['code' => 'BNC', 'label' => 'BNC', 'default' => false],
                ['code' => 'SAHABAT_SAMPOERNA', 'label' => 'Sahabat Sampoerna', 'default' => false],
            ],
        ],
        [
            'key' => 'credit_card',
            'label' => 'Kartu Kredit',
            'description' => 'Kartu Kredit / Debit (Visa, Mastercard, JCB, Amex).',
            'default_enabled' => false,
            'channels' => [
                ['code' => 'CREDIT_CARD', 'label' => 'Kartu Kredit / Debit', 'default' => true],
            ],
        ],
        [
            'key' => 'retail_outlet',
            'label' => 'Outlet Ritel',
            'description' => 'Pembayaran tunai melalui gerai minimarket.',
            'default_enabled' => false,
            'channels' => [
                ['code' => 'ALFAMART', 'label' => 'Alfamart', 'default' => true],
                ['code' => 'INDOMARET', 'label' => 'Indomaret', 'default' => true],
            ],
        ],
        [
            'key' => 'ewallet',
            'label' => 'E-Wallet',
            'description' => 'Dompet digital populer di Indonesia.',
            'default_enabled' => false,
            'channels' => [
                ['code' => 'OVO', 'label' => 'OVO', 'default' => true],
                ['code' => 'DANA', 'label' => 'DANA', 'default' => true],
                ['code' => 'SHOPEEPAY', 'label' => 'ShopeePay', 'default' => true],
                ['code' => 'GOPAY', 'label' => 'GoPay', 'default' => true],
                ['code' => 'LINKAJA', 'label' => 'LinkAja', 'default' => false],
                ['code' => 'ASTRAPAY', 'label' => 'AstraPay', 'default' => false],
                ['code' => 'JENIUSPAY', 'label' => 'Jenius Pay', 'default' => false],
                ['code' => 'NEXCASH', 'label' => 'NexCash', 'default' => false],
            ],
        ],
        [
            'key' => 'qris',
            'label' => 'QRIS',
            'description' => 'Scan QR dari seluruh bank & dompet digital.',
            'default_enabled' => true,
            'channels' => [
                ['code' => 'QRIS', 'label' => 'QRIS', 'default' => true],
            ],
        ],
        [
            'key' => 'direct_debit',
            'label' => 'Direct Debit',
            'description' => 'Debit langsung dari rekening bank terhubung.',
            'default_enabled' => false,
            'channels' => [
                ['code' => 'DD_BRI', 'label' => 'BRI Direct Debit', 'default' => true],
                ['code' => 'DD_MANDIRI', 'label' => 'Mandiri Direct Debit', 'default' => true],
            ],
        ],
    ];

    public function configure(): void
    {
        $secretKey = (string) config('services.xendit.secret_key');
        if ($secretKey === '') {
            throw new RuntimeException('Konfigurasi XENDIT_SECRET_KEY belum diatur.');
        }

        Xendit::setApiKey($secretKey);
    }

    /**
     * Default per-category payment configuration (Transfer Bank + QRIS enabled).
     *
     * @return array<string, array{enabled: bool, channels: array<int, string>}>
     */
    public static function defaultCategoriesConfig(): array
    {
        $config = [];
        foreach (self::PAYMENT_CATALOG as $category) {
            $defaults = collect($category['channels'])
                ->filter(fn ($ch) => !empty($ch['default']))
                ->pluck('code')
                ->values()
                ->all();

            $config[$category['key']] = [
                'enabled' => (bool) $category['default_enabled'],
                'channels' => $defaults,
            ];
        }

        return $config;
    }

    /**
     * Return saved payment category/channel config from DB, merged safely with catalog defaults.
     *
     * @return array<string, array{enabled: bool, channels: array<int, string>}>
     */
    public function getPaymentCategoriesConfig(): array
    {
        $defaults = self::defaultCategoriesConfig();

        if (!Schema::hasTable('platform_settings')) {
            return $defaults;
        }

        $rawJson = PlatformSetting::getValue('xendit_payment_methods_config');
        if (!$rawJson) {
            return $defaults;
        }

        $decoded = json_decode((string) $rawJson, true);
        if (!is_array($decoded)) {
            return $defaults;
        }

        $result = [];
        foreach (self::PAYMENT_CATALOG as $category) {
            $key = $category['key'];
            $validCodes = collect($category['channels'])->pluck('code')->all();
            $entry = $decoded[$key] ?? null;

            if (!is_array($entry)) {
                $result[$key] = $defaults[$key];
                continue;
            }

            $channels = array_values(array_intersect(
                $validCodes,
                array_map('strval', (array) ($entry['channels'] ?? []))
            ));

            $enabled = (bool) ($entry['enabled'] ?? false);
            if ($enabled && empty($channels)) {
                $enabled = false;
            }

            $result[$key] = [
                'enabled' => $enabled,
                'channels' => $channels,
            ];
        }

        return $result;
    }

    /**
     * Flatten active channels from DB category settings (or .env fallback).
     *
     * @return array<int, string>
     */
    public function getActivePaymentMethods(): array
    {
        $methods = [];
        foreach ($this->getPaymentCategoriesConfig() as $categoryConfig) {
            if (!empty($categoryConfig['enabled']) && !empty($categoryConfig['channels'])) {
                foreach ($categoryConfig['channels'] as $code) {
                    $methods[] = $code;
                }
            }
        }

        $methods = array_values(array_unique($methods));
        if (!empty($methods)) {
            return $methods;
        }

        $envMethods = config('services.xendit.payment_methods', []);

        return is_array($envMethods) ? array_values($envMethods) : [];
    }

    /**
     * Create a hosted checkout invoice in Xendit.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createInvoice(array $params): array
    {
        $this->configure();

        $payload = [
            'external_id' => (string) $params['external_id'],
            'amount' => (int) $params['amount'],
            'payer_email' => (string) $params['payer_email'],
            'description' => (string) ($params['description'] ?? 'Langganan Absensi Gaji'),
            'currency' => 'IDR',
            'locale' => (string) ($params['locale'] ?? 'id'),
        ];

        if (!empty($params['invoice_duration'])) {
            $payload['invoice_duration'] = (int) $params['invoice_duration'];
        }

        if (!empty($params['success_redirect_url'])) {
            $payload['success_redirect_url'] = $params['success_redirect_url'];
        }

        if (!empty($params['failure_redirect_url'])) {
            $payload['failure_redirect_url'] = $params['failure_redirect_url'];
        }

        if (!empty($params['customer']) && is_array($params['customer'])) {
            $payload['customer'] = $params['customer'];
        }

        if (!empty($params['items']) && is_array($params['items'])) {
            $payload['items'] = $params['items'];
        }

        $configuredMethods = $params['payment_methods'] ?? $this->getActivePaymentMethods();
        if (!empty($configuredMethods) && is_array($configuredMethods)) {
            $payload['payment_methods'] = array_values($configuredMethods);
        }

        return Invoice::create($payload);
    }

    /**
     * Retrieve invoice status and metadata from Xendit.
     *
     * @return array<string, mixed>
     */
    public function getInvoice(string $xenditInvoiceId): array
    {
        $this->configure();

        return Invoice::retrieve($xenditInvoiceId);
    }

    /**
     * Expire an open Xendit invoice (used when user cancels a pending bill).
     *
     * @return array<string, mixed>
     */
    public function expireInvoice(string $xenditInvoiceId): array
    {
        $this->configure();

        return Invoice::expireInvoice($xenditInvoiceId);
    }

    /**
     * Verify incoming x-callback-token header using timing-safe comparison.
     */
    public function verifyCallbackToken(?string $headerToken): bool
    {
        $expected = (string) config('services.xendit.callback_token');
        if ($expected === '' || $headerToken === null || $headerToken === '') {
            return false;
        }

        return hash_equals($expected, $headerToken);
    }
}
