<?php

namespace App\Services;

use App\Exceptions\SubscriptionQuotaException;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanySubscription;
use App\Models\Division;
use App\Models\Employee;
use App\Models\PlatformSetting;
use App\Models\Position;
use App\Models\Shift;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Central domain service for SaaS plans, quota enforcement, Xendit billing, and Free downgrade.
 */
class SubscriptionService
{
    public const FREE_DEFAULTS = [
        'employees' => 5,
        'branches' => 1,
        'divisions' => 2,
        'positions' => 2,
        'shifts' => 1,
    ];

    public const PREMIUM_DEFAULTS = [
        'employees' => 30,
        'branches' => null,
        'divisions' => null,
        'positions' => null,
        'shifts' => null,
    ];

    public const FREE_LOCKED_FEATURES = [
        'web_dashboard',
        'payrolls',
        'thr',
        'announcements',
    ];

    public const RESOURCE_LABELS = [
        'employees' => 'karyawan',
        'branches' => 'cabang',
        'divisions' => 'divisi',
        'positions' => 'jabatan',
        'shifts' => 'shift',
    ];

    public const FEATURE_LABELS = [
        'web_dashboard' => 'Web Dashboard',
        'payrolls' => 'Penggajian & Slip Gaji',
        'thr' => 'THR',
        'announcements' => 'Pengumuman',
    ];

    public function __construct(protected XenditService $xendit) {}

    /**
     * Initialize a 30-day Trial Premium subscription when a new company is created.
     */
    public function initializeTrialForCompany(Company $company): ?CompanySubscription
    {
        if (!Schema::hasTable('company_subscriptions') || !Schema::hasTable('subscription_plans')) {
            return null;
        }

        $existing = CompanySubscription::where('company_id', $company->id)->first();
        if ($existing) {
            return $existing;
        }

        $premiumPlan = SubscriptionPlan::where('slug', 'premium')->first();
        $trialDays = max(1, PlatformSetting::getInt('trial_days', 30));
        $now = now();
        $endsAt = $now->copy()->addDays($trialDays);

        $subscription = CompanySubscription::create([
            'company_id' => $company->id,
            'plan_id' => $premiumPlan?->id,
            'status' => CompanySubscription::STATUS_TRIAL,
            'trial_used' => true,
            'extra_employees' => 0,
            'subscription_months' => 0,
            'starts_at' => $now,
            'ends_at' => $endsAt,
        ]);

        SubscriptionTransaction::create([
            'invoice_number' => $this->generateTrialInvoiceNumber($company->id),
            'external_id' => 'TRIAL-' . $company->id . '-' . $now->format('YmdHis'),
            'company_id' => $company->id,
            'user_id' => $company->user_id,
            'plan_id' => $premiumPlan?->id,
            'type' => 'trial',
            'description' => 'Trial Premium',
            'plan_name' => 'Trial Premium',
            'months' => 1,
            'extra_employees' => 0,
            'extra_months' => 1,
            'base_amount' => 0,
            'extra_amount' => 0,
            'subtotal' => 0,
            'discount_amount' => 0,
            'admin_fee' => 0,
            'tax_percent' => 0,
            'tax_amount' => 0,
            'total_amount' => 0,
            'status' => SubscriptionTransaction::STATUS_PAID,
            'payment_method' => 'TRIAL',
            'payment_channel' => 'TRIAL',
            'period_starts_at' => $now,
            'period_ends_at' => $endsAt,
            'paid_at' => $now,
        ]);

        return $subscription;
    }

    /**
     * Resolve company's current subscription, syncing expired status if end date has passed.
     */
    public function resolveSubscription(Company $company): CompanySubscription
    {
        $subscription = CompanySubscription::with('plan')->where('company_id', $company->id)->first();

        if (!$subscription) {
            $subscription = $this->initializeTrialForCompany($company);
            $subscription->load('plan');
        }

        if (
            in_array($subscription->status, [CompanySubscription::STATUS_TRIAL, CompanySubscription::STATUS_ACTIVE], true)
            && $subscription->ends_at
            && $subscription->ends_at->isPast()
        ) {
            $subscription->update(['status' => CompanySubscription::STATUS_EXPIRED]);
        }

        return $subscription;
    }

    /**
     * Return full subscription status, quota usage, limits, locked features, and pricing config.
     *
     * @return array<string, mixed>
     */
    public function getSummary(Company $company): array
    {
        $subscription = $this->resolveSubscription($company);
        $status = $subscription->effective_status;
        $limits = $this->getEffectiveLimits($subscription);
        $usage = $this->getResourceCounts($company);
        $premiumPlan = SubscriptionPlan::where('slug', 'premium')->first();

        $activeInvoicesCount = SubscriptionTransaction::where('company_id', $company->id)
            ->where('status', SubscriptionTransaction::STATUS_PENDING)
            ->count();

        $planName = match ($status) {
            CompanySubscription::STATUS_TRIAL => 'Trial Premium',
            CompanySubscription::STATUS_ACTIVE => $subscription->plan?->name ?? 'Paket Premium',
            CompanySubscription::STATUS_FREE => 'Akun Free',
            CompanySubscription::STATUS_EXPIRED => 'Langganan Berakhir',
            default => '-',
        };

        $daysRemaining = 0;
        if (in_array($status, [CompanySubscription::STATUS_TRIAL, CompanySubscription::STATUS_ACTIVE], true) && $subscription->ends_at) {
            $daysRemaining = max(0, (int) now()->startOfDay()->diffInDays($subscription->ends_at->copy()->startOfDay(), false));
        }

        $lockedFeatures = match ($status) {
            CompanySubscription::STATUS_TRIAL, CompanySubscription::STATUS_ACTIVE => [],
            CompanySubscription::STATUS_FREE => self::FREE_LOCKED_FEATURES,
            default => array_keys(self::FEATURE_LABELS),
        };

        $adminFee = PlatformSetting::getInt('payment_admin_fee', 10000);
        $taxPercent = (float) PlatformSetting::getValue('payment_tax_percent', '0');

        $isFree = $status === CompanySubscription::STATUS_FREE;

        return [
            'status' => $status,
            'plan_slug' => $status === CompanySubscription::STATUS_ACTIVE ? ($subscription->plan?->slug ?? 'premium') : $status,
            'plan_name' => $planName,
            'is_paid_or_trial' => in_array($status, [CompanySubscription::STATUS_TRIAL, CompanySubscription::STATUS_ACTIVE], true),
            'is_trial' => $status === CompanySubscription::STATUS_TRIAL,
            'is_active_paid' => $status === CompanySubscription::STATUS_ACTIVE,
            'is_free' => $isFree,
            'is_expired' => $status === CompanySubscription::STATUS_EXPIRED,
            'extra_employees' => (int) $subscription->extra_employees,
            'subscription_months' => (int) $subscription->subscription_months,
            'active_invoices_count' => $activeInvoicesCount,
            'starts_at' => $isFree ? null : $subscription->starts_at?->toIso8601String(),
            'ends_at' => $isFree ? null : $subscription->ends_at?->toIso8601String(),
            'starts_at_formatted' => $isFree ? null : $subscription->starts_at?->translatedFormat('d M Y'),
            'ends_at_formatted' => $isFree ? null : $subscription->ends_at?->translatedFormat('d M Y'),
            'days_remaining' => $daysRemaining,
            'limits' => $limits,
            'usage' => $usage,
            'locked_features' => $lockedFeatures,
            'pricing' => [
                'base_price' => (int) ($premiumPlan?->price ?? 30000),
                'extra_employee_price' => (int) ($premiumPlan?->extra_employee_price ?? 2000),
                'base_employees_quota' => (int) ($premiumPlan?->max_employees ?? 30),
                'admin_fee' => $adminFee,
                'tax_percent' => $taxPercent,
            ],
        ];
    }

    /**
     * Resolve effective numeric/unlimited limits for a company subscription.
     *
     * @return array<string, int|null>
     */
    public function getEffectiveLimits(CompanySubscription $subscription): array
    {
        $status = $subscription->effective_status;

        if ($status === CompanySubscription::STATUS_FREE) {
            $freePlan = SubscriptionPlan::where('slug', 'free')->first();

            return [
                'employees' => $freePlan?->max_employees ?? self::FREE_DEFAULTS['employees'],
                'branches' => $freePlan?->max_branches ?? self::FREE_DEFAULTS['branches'],
                'divisions' => $freePlan?->max_divisions ?? self::FREE_DEFAULTS['divisions'],
                'positions' => $freePlan?->max_positions ?? self::FREE_DEFAULTS['positions'],
                'shifts' => $freePlan?->max_shifts ?? self::FREE_DEFAULTS['shifts'],
            ];
        }

        $premiumPlan = SubscriptionPlan::where('slug', 'premium')->first();
        $baseEmployees = $premiumPlan?->max_employees ?? self::PREMIUM_DEFAULTS['employees'];

        return [
            'employees' => $baseEmployees + (int) $subscription->extra_employees,
            'branches' => $premiumPlan?->max_branches,
            'divisions' => $premiumPlan?->max_divisions,
            'positions' => $premiumPlan?->max_positions,
            'shifts' => $premiumPlan?->max_shifts,
        ];
    }

    /**
     * Count current organizational and employee resources for a company.
     *
     * @return array<string, int>
     */
    public function getResourceCounts(Company $company): array
    {
        return [
            'employees' => $company->employees()->count(),
            'branches' => $company->branches()->count(),
            'divisions' => $company->divisions()->count(),
            'positions' => $company->positions()->count(),
            'shifts' => $company->shifts()->count(),
        ];
    }

    /**
     * Check whether a company can create or approve an additional resource item.
     *
     * @return array{allowed: bool, code: ?string, message: ?string, limit: ?int, current: int}
     */
    public function checkResourceQuota(Company $company, string $resource, int $additional = 1): array
    {
        $subscription = $this->resolveSubscription($company);
        $status = $subscription->effective_status;
        $label = self::RESOURCE_LABELS[$resource] ?? $resource;

        if ($status === CompanySubscription::STATUS_EXPIRED) {
            return [
                'allowed' => false,
                'code' => 'SUBSCRIPTION_EXPIRED',
                'message' => 'Langganan perusahaan Anda telah berakhir. Silakan perpanjang atau beralih ke akun Free untuk melanjutkan.',
                'limit' => null,
                'current' => 0,
                'subscription_status' => $status,
            ];
        }

        $limits = $this->getEffectiveLimits($subscription);
        $counts = $this->getResourceCounts($company);
        $limit = $limits[$resource] ?? null;
        $current = $counts[$resource] ?? 0;

        if ($limit !== null && ($current + $additional) > $limit) {
            $extraHint = $resource === 'employees'
                ? 'Silakan beli slot extra karyawan melalui menu Langganan.'
                : 'Silakan upgrade atau hubungi Super Admin untuk penyesuaian kuota.';

            $message = $status === CompanySubscription::STATUS_FREE
                ? "Batas maksimal {$label} pada akun Free ({$limit}) telah tercapai. Silakan upgrade ke Paket Premium."
                : "Kuota {$label} Anda saat ini ({$limit}) telah tercapai. {$extraHint}";

            return [
                'allowed' => false,
                'code' => 'QUOTA_EXCEEDED',
                'message' => $message,
                'limit' => $limit,
                'current' => $current,
                'subscription_status' => $status,
            ];
        }

        return [
            'allowed' => true,
            'code' => null,
            'message' => null,
            'limit' => $limit,
            'current' => $current,
            'subscription_status' => $status,
        ];
    }

    /**
     * Lock the company row inside an active DB transaction and assert quota atomically
     * to prevent concurrent creations/approvals from exceeding plan limits.
     *
     * @throws SubscriptionQuotaException
     */
    public function lockAndAssertResourceQuota(Company $company, string $resource, int $additional = 1): void
    {
        $lockedCompany = Company::whereKey($company->id)->lockForUpdate()->firstOrFail();
        $check = $this->checkResourceQuota($lockedCompany, $resource, $additional);

        if (!$check['allowed']) {
            throw new SubscriptionQuotaException($resource, $check);
        }
    }

    /**
     * Check whether a company can access a feature (blocks Free on locked features and Expired on all operational features).
     *
     * @return array{allowed: bool, code: ?string, message: ?string}
     */
    public function checkFeatureAccess(Company $company, string $feature): array
    {
        $subscription = $this->resolveSubscription($company);
        $status = $subscription->effective_status;

        if ($status === CompanySubscription::STATUS_EXPIRED) {
            return [
                'allowed' => false,
                'code' => 'SUBSCRIPTION_EXPIRED',
                'message' => 'Langganan akun perusahaan Anda telah berakhir. Silakan hubungi Owner atau perbarui langganan terlebih dahulu.',
            ];
        }

        if ($status === CompanySubscription::STATUS_FREE && in_array($feature, self::FREE_LOCKED_FEATURES, true)) {
            $featureLabel = self::FEATURE_LABELS[$feature] ?? $feature;

            return [
                'allowed' => false,
                'code' => 'PREMIUM_REQUIRED',
                'message' => "Fitur {$featureLabel} hanya tersedia untuk Paket Premium. Silakan upgrade langganan untuk menggunakan fitur ini.",
            ];
        }

        return [
            'allowed' => true,
            'code' => null,
            'message' => null,
        ];
    }

    /**
     * Build server-side price quote for subscription renewal/upgrade or extra employee quota add-on.
     *
     * @return array<string, mixed>
     */
    public function calculateQuote(Company $company, int $months, int $extraEmployees, int $discountAmount = 0): array
    {
        $subscription = $this->resolveSubscription($company);
        $premiumPlan = SubscriptionPlan::where('slug', 'premium')->firstOrFail();

        if ($months < 0 || $extraEmployees < 0) {
            throw new InvalidArgumentException('Jumlah bulan dan extra karyawan tidak boleh bernilai negatif.');
        }

        if ($months === 0 && $extraEmployees === 0) {
            throw new InvalidArgumentException('Pilih minimal 1 bulan langganan atau 1 extra karyawan.');
        }

        if ($months === 0 && $subscription->effective_status !== CompanySubscription::STATUS_ACTIVE) {
            throw new InvalidArgumentException('Penambahan extra karyawan saja hanya dapat dilakukan saat paket Premium sedang aktif.');
        }

        $extraMonths = $months > 0 ? $months : $this->resolveRemainingBillingMonths($subscription);
        $baseAmount = $months > 0 ? ($premiumPlan->price * $months) : 0;
        $extraAmount = $premiumPlan->extra_employee_price * $extraEmployees * $extraMonths;
        $subtotal = $baseAmount + $extraAmount;

        $adminFee = PlatformSetting::getInt('payment_admin_fee', 10000);
        $taxPercent = (float) PlatformSetting::getValue('payment_tax_percent', '0');

        $discount = min($subtotal, max(0, $discountAmount));
        $taxable = max(0, $subtotal - $discount);
        $taxAmount = (int) round($taxable * ($taxPercent / 100));
        $totalAmount = max(0, $taxable + $adminFee + $taxAmount);

        $type = match (true) {
            $months === 0 => 'extra_quota',
            $subscription->effective_status === CompanySubscription::STATUS_ACTIVE => 'renewal',
            default => 'subscription',
        };

        $description = match ($type) {
            'extra_quota' => 'Tambah Extra Karyawan',
            'renewal' => $extraEmployees > 0
                ? 'Perpanjang Paket Premium & Extra Karyawan'
                : 'Perpanjang Paket Premium',
            default => $extraEmployees > 0
                ? 'Langganan Fitur Premium & Extra Karyawan'
                : 'Langganan Fitur Premium',
        };

        return [
            'plan' => $premiumPlan,
            'type' => $type,
            'description' => $description,
            'months' => $months,
            'extra_employees' => $extraEmployees,
            'extra_months' => $extraMonths,
            'base_unit_price' => (int) $premiumPlan->price,
            'extra_unit_price' => (int) $premiumPlan->extra_employee_price,
            'base_amount' => (int) $baseAmount,
            'extra_amount' => (int) $extraAmount,
            'subtotal' => (int) $subtotal,
            'discount_amount' => (int) $discount,
            'admin_fee' => (int) $adminFee,
            'tax_percent' => $taxPercent,
            'tax_amount' => (int) $taxAmount,
            'total_amount' => (int) $totalAmount,
        ];
    }

    /**
     * Create a pending invoice preview record (before calling Xendit payment checkout).
     */
    public function createDraftTransaction(
        Company $company,
        User $user,
        int $months,
        int $extraEmployees,
        ?string $appVersion = null
    ): SubscriptionTransaction {
        $quote = $this->calculateQuote($company, $months, $extraEmployees);

        return SubscriptionTransaction::create([
            'invoice_number' => $this->generateInvoiceNumber(),
            'external_id' => $this->generateExternalId($company->id),
            'company_id' => $company->id,
            'user_id' => $user->id,
            'plan_id' => $quote['plan']->id,
            'type' => $quote['type'],
            'description' => $quote['description'],
            'plan_name' => $quote['plan']->name,
            'months' => $quote['months'],
            'extra_employees' => $quote['extra_employees'],
            'extra_months' => $quote['extra_months'],
            'base_amount' => $quote['base_amount'],
            'extra_amount' => $quote['extra_amount'],
            'subtotal' => $quote['subtotal'],
            'discount_amount' => $quote['discount_amount'],
            'admin_fee' => $quote['admin_fee'],
            'tax_percent' => $quote['tax_percent'],
            'tax_amount' => $quote['tax_amount'],
            'total_amount' => $quote['total_amount'],
            'status' => SubscriptionTransaction::STATUS_PENDING,
            'app_version' => $appVersion,
        ]);
    }

    /**
     * Create or return an existing Xendit invoice checkout URL for a pending transaction.
     *
     * @param  array<string, string>  $redirectUrls
     */
    public function initiateXenditPayment(SubscriptionTransaction $transaction, array $redirectUrls = []): SubscriptionTransaction
    {
        if ($transaction->status !== SubscriptionTransaction::STATUS_PENDING) {
            throw new RuntimeException('Hanya tagihan dengan status Menunggu Pembayaran yang dapat dibayar.');
        }

        if ($transaction->type === 'extra_quota' && (int) $transaction->months === 0) {
            $company = $transaction->company;
            $subscription = $company ? $this->resolveSubscription($company) : null;

            if (!$subscription || $subscription->effective_status !== CompanySubscription::STATUS_ACTIVE) {
                throw new RuntimeException('Paket Premium perusahaan Anda sudah berakhir. Tagihan tambah extra karyawan tidak dapat dibayar tanpa paket aktif; silakan buat tagihan perpanjangan paket.');
            }
        }

        if (
            $transaction->checkout_url
            && $transaction->expires_at
            && $transaction->expires_at->isFuture()
        ) {
            return $transaction;
        }

        $company = $transaction->company;
        $user = $transaction->user ?? $company?->owner;
        $payerEmail = $user?->email ?? $company?->email ?? 'billing@absensigaji.com';

        $xenditInvoice = $this->xendit->createInvoice([
            'external_id' => $transaction->external_id,
            'amount' => $transaction->total_amount,
            'payer_email' => $payerEmail,
            'description' => "{$transaction->description} ({$company?->name})",
            'success_redirect_url' => $redirectUrls['success_redirect_url'] ?? route('payments.status', ['status' => 'success', 'external_id' => $transaction->external_id]),
            'failure_redirect_url' => $redirectUrls['failure_redirect_url'] ?? route('payments.status', ['status' => 'failed', 'external_id' => $transaction->external_id]),
            'customer' => [
                'given_names' => $user?->name ?? $company?->name ?? 'Pelanggan',
                'email' => $payerEmail,
                'mobile_number' => $user?->phone ?? $company?->phone ?? null,
            ],
        ]);

        $expiresAt = $this->parseXenditTimestamp(
            $xenditInvoice['expiry_date'] ?? null,
            now()->addHours(24)
        );

        $transaction->update([
            'xendit_invoice_id' => $xenditInvoice['id'] ?? $transaction->xendit_invoice_id,
            'checkout_url' => $xenditInvoice['invoice_url'] ?? $transaction->checkout_url,
            'expires_at' => $expiresAt,
        ]);

        return $transaction->fresh();
    }

    /**
     * Cancel a pending transaction and expire its Xendit invoice if already generated.
     */
    public function cancelTransaction(SubscriptionTransaction $transaction): SubscriptionTransaction
    {
        if ($transaction->status !== SubscriptionTransaction::STATUS_PENDING) {
            throw new RuntimeException('Hanya tagihan Menunggu Pembayaran yang dapat dibatalkan.');
        }

        if ($transaction->xendit_invoice_id) {
            try {
                $this->xendit->expireInvoice($transaction->xendit_invoice_id);
            } catch (\Throwable $e) {
                Log::warning("Gagal expire invoice Xendit {$transaction->xendit_invoice_id}: " . $e->getMessage());
            }
        }

        $transaction->update([
            'status' => SubscriptionTransaction::STATUS_CANCELLED,
            'cancelled_at' => now(),
        ]);

        return $transaction->fresh();
    }

    /**
     * Sync latest status of a pending transaction directly from Xendit API (useful as fallback if webhook delayed).
     */
    public function syncTransactionFromXendit(SubscriptionTransaction $transaction): SubscriptionTransaction
    {
        if (!$transaction->xendit_invoice_id || $transaction->status === SubscriptionTransaction::STATUS_PAID) {
            return $transaction;
        }

        $remote = $this->xendit->getInvoice($transaction->xendit_invoice_id);

        return $this->processXenditStatusPayload($remote);
    }

    /**
     * Idempotently handle incoming Xendit invoice webhook or retrieved invoice payload.
     *
     * @param  array<string, mixed>  $payload
     */
    public function processXenditStatusPayload(array $payload): SubscriptionTransaction
    {
        $externalId = $payload['external_id'] ?? null;
        $xenditInvoiceId = $payload['id'] ?? null;
        $remoteStatus = strtoupper((string) ($payload['status'] ?? ''));

        if (!$externalId && !$xenditInvoiceId) {
            throw new InvalidArgumentException('Payload webhook tidak memiliki external_id maupun invoice id.');
        }

        return DB::transaction(function () use ($payload, $externalId, $xenditInvoiceId, $remoteStatus) {
            $query = SubscriptionTransaction::query()->lockForUpdate();

            if ($externalId) {
                $query->where('external_id', $externalId);
            } else {
                $query->where('xendit_invoice_id', $xenditInvoiceId);
            }

            $transaction = $query->first();

            if (!$transaction && $xenditInvoiceId && $externalId) {
                $transaction = SubscriptionTransaction::where('xendit_invoice_id', $xenditInvoiceId)
                    ->lockForUpdate()
                    ->first();
            }

            if (!$transaction) {
                throw new RuntimeException('Transaksi langganan tidak ditemukan.');
            }

            // Already paid -> idempotent no-op to avoid double extending active period
            if ($transaction->status === SubscriptionTransaction::STATUS_PAID) {
                return $transaction;
            }

            if (in_array($remoteStatus, ['PAID', 'SETTLED'], true)) {
                if (!empty($externalId) && $externalId !== $transaction->external_id) {
                    throw new InvalidArgumentException('External ID pembayaran Xendit tidak cocok dengan transaksi.');
                }

                $reportedAmount = $payload['paid_amount'] ?? $payload['amount'] ?? null;
                if ($reportedAmount === null || !is_numeric($reportedAmount) || (int) round((float) $reportedAmount) < (int) $transaction->total_amount) {
                    throw new InvalidArgumentException('Nominal pembayaran Xendit tidak sesuai dengan total tagihan.');
                }

                $this->activateTransaction($transaction, $payload);
            } elseif ($remoteStatus === 'EXPIRED' && $transaction->status === SubscriptionTransaction::STATUS_PENDING) {
                $transaction->update([
                    'status' => SubscriptionTransaction::STATUS_EXPIRED,
                    'webhook_payload' => $payload,
                ]);
            } elseif ($remoteStatus === 'FAILED' && $transaction->status === SubscriptionTransaction::STATUS_PENDING) {
                $transaction->update([
                    'status' => SubscriptionTransaction::STATUS_FAILED,
                    'webhook_payload' => $payload,
                ]);
            }

            return $transaction->fresh();
        });
    }

    /**
     * Downgrade a company to the Free plan once all resource counts satisfy Free limits.
     *
     * @return array{success: bool, message: string, violations: array<int, array<string, mixed>>, summary?: array<string, mixed>}
     */
    public function downgradeToFree(Company $company): array
    {
        $freePlan = SubscriptionPlan::where('slug', 'free')->firstOrFail();
        $counts = $this->getResourceCounts($company);
        $limits = [
            'employees' => $freePlan->max_employees ?? self::FREE_DEFAULTS['employees'],
            'branches' => $freePlan->max_branches ?? self::FREE_DEFAULTS['branches'],
            'divisions' => $freePlan->max_divisions ?? self::FREE_DEFAULTS['divisions'],
            'positions' => $freePlan->max_positions ?? self::FREE_DEFAULTS['positions'],
            'shifts' => $freePlan->max_shifts ?? self::FREE_DEFAULTS['shifts'],
        ];

        $violations = [];
        foreach ($limits as $key => $limit) {
            $current = $counts[$key] ?? 0;
            if ($current > $limit) {
                $label = self::RESOURCE_LABELS[$key] ?? $key;
                $violations[] = [
                    'resource' => $key,
                    'label' => $label,
                    'current' => $current,
                    'limit' => $limit,
                    'excess' => $current - $limit,
                    'message' => "Maksimal jumlah {$label} di akun free adalah {$limit}, silahkan hapus data untuk melanjutkan !",
                ];
            }
        }

        if (!empty($violations)) {
            return [
                'success' => false,
                'message' => $violations[0]['message'],
                'violations' => $violations,
            ];
        }

        $subscription = $this->resolveSubscription($company);
        $subscription->update([
            'plan_id' => $freePlan->id,
            'status' => CompanySubscription::STATUS_FREE,
            'extra_employees' => 0,
            'ends_at' => null,
            'downgraded_at' => now(),
        ]);

        return [
            'success' => true,
            'message' => 'Akun perusahaan berhasil beralih ke paket Free.',
            'violations' => [],
            'summary' => $this->getSummary($company),
        ];
    }

    /**
     * Safely delete an organizational/employee item during the downgrade-to-free cleanup step.
     */
    public function deleteCleanupItem(Company $company, string $type, int $id): void
    {
        DB::transaction(function () use ($company, $type, $id) {
            switch ($type) {
                case 'employees':
                    $employee = Employee::where('company_id', $company->id)->with('user')->findOrFail($id);
                    if ($employee->user) {
                        if ($employee->user->avatar && Storage::disk('public')->exists($employee->user->avatar)) {
                            Storage::disk('public')->delete($employee->user->avatar);
                        }
                        $employee->user->delete();
                    } else {
                        $employee->delete();
                    }
                    break;

                case 'branches':
                    $branch = Branch::where('company_id', $company->id)->findOrFail($id);
                    $branch->positions()->detach();
                    $branch->delete();
                    break;

                case 'divisions':
                    $division = Division::where('company_id', $company->id)->findOrFail($id);
                    $division->positions()->detach();
                    $division->delete();
                    break;

                case 'positions':
                    $position = Position::where('company_id', $company->id)->findOrFail($id);
                    $position->branches()->detach();
                    $position->divisions()->detach();
                    $position->delete();
                    break;

                case 'shifts':
                    $shift = Shift::where('company_id', $company->id)->findOrFail($id);
                    $shift->delete();
                    break;

                default:
                    throw new InvalidArgumentException("Tipe data '{$type}' tidak valid.");
            }
        });
    }

    /**
     * Confirm/mark an existing pending transaction as paid manually by Super Admin and activate subscription.
     *
     * @param  array<string, mixed>  $overrides
     */
    public function confirmTransactionManually(SubscriptionTransaction $transaction, array $overrides = []): SubscriptionTransaction
    {
        return DB::transaction(function () use ($transaction, $overrides) {
            $locked = SubscriptionTransaction::whereKey($transaction->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (!empty($overrides)) {
                $locked->fill(array_filter([
                    'description' => $overrides['description'] ?? null,
                    'total_amount' => isset($overrides['total_amount']) ? (int) $overrides['total_amount'] : null,
                    'months' => isset($overrides['months']) ? (int) $overrides['months'] : null,
                    'extra_employees' => isset($overrides['extra_employees']) ? (int) $overrides['extra_employees'] : null,
                ], fn ($val) => $val !== null));

                if (isset($overrides['total_amount'])) {
                    $locked->subtotal = max(0, (int) $overrides['total_amount'] - (int) $locked->admin_fee - (int) $locked->tax_amount);
                }

                $locked->save();
            }

            if ($locked->status !== SubscriptionTransaction::STATUS_PAID) {
                $this->activateTransaction($locked, [
                    'payment_method' => $overrides['payment_method'] ?? 'MANUAL_ADMIN',
                    'payment_channel' => $overrides['payment_channel'] ?? 'ADMIN_CONFIRMED',
                    'paid_at' => now()->toIso8601String(),
                ]);
            }

            return $locked->fresh();
        });
    }

    /**
     * Allow Super Admin to flexibly set FREE or PREMIUM (any duration / custom end date / extra employees) for a company.
     *
     * @param  array<string, mixed>  $data
     * @return array{subscription: CompanySubscription, transaction: ?SubscriptionTransaction, summary: array<string, mixed>}
     */
    public function applyAdminSubscriptionOverride(Company $company, array $data, ?User $adminUser = null): array
    {
        return DB::transaction(function () use ($company, $data, $adminUser) {
            $subscription = $this->resolveSubscription($company);
            $subscription = CompanySubscription::whereKey($subscription->id)
                ->lockForUpdate()
                ->firstOrFail();

            $targetStatus = (string) ($data['status'] ?? CompanySubscription::STATUS_ACTIVE);
            $extraEmployees = max(0, (int) ($data['extra_employees'] ?? 0));
            $now = now();
            $createdTx = null;

            $freePlan = SubscriptionPlan::where('slug', 'free')->first();
            $premiumPlan = SubscriptionPlan::where('slug', 'premium')->first();

            if ($targetStatus === CompanySubscription::STATUS_FREE) {
                $subscription->update([
                    'plan_id' => $freePlan?->id ?? $subscription->plan_id,
                    'status' => CompanySubscription::STATUS_FREE,
                    'extra_employees' => 0,
                    'starts_at' => $now,
                    'ends_at' => null,
                    'downgraded_at' => $now,
                ]);
            } elseif ($targetStatus === CompanySubscription::STATUS_EXPIRED) {
                $subscription->update([
                    'status' => CompanySubscription::STATUS_EXPIRED,
                    'ends_at' => $now->copy()->subMinute(),
                ]);
            } elseif ($targetStatus === CompanySubscription::STATUS_TRIAL) {
                $trialDays = PlatformSetting::getInt('trial_days', 30);
                $trialStart = $company->created_at ? $company->created_at->copy() : ($subscription->starts_at ?? $now);
                $endsAt = $trialStart->copy()->addDays($trialDays);

                $subscription->update([
                    'plan_id' => $premiumPlan?->id ?? $subscription->plan_id,
                    'status' => CompanySubscription::STATUS_TRIAL,
                    'trial_used' => true,
                    'extra_employees' => 0,
                    'starts_at' => $trialStart,
                    'ends_at' => $endsAt,
                    'downgraded_at' => null,
                ]);
            } else {
                // Active PREMIUM with flexible duration (months or custom ends_at) & custom extra_employees
                $durationMode = (string) ($data['duration_mode'] ?? 'months');
                $extendFromCurrent = filter_var($data['extend_from_current'] ?? false, FILTER_VALIDATE_BOOLEAN);
                $isCurrentlyPaid = $subscription->status === CompanySubscription::STATUS_ACTIVE
                    && $subscription->ends_at
                    && $subscription->ends_at->isFuture();

                if ($durationMode === 'custom_date' && !empty($data['ends_at'])) {
                    $periodStart = $now;
                    $periodEnd = Carbon::parse($data['ends_at'])->endOfDay();
                    if ($periodEnd->lessThanOrEqualTo($now)) {
                        throw new InvalidArgumentException('Tanggal berakhir paket harus lebih besar dari waktu saat ini.');
                    }
                    $days = max(1, (int) $now->diffInDays($periodEnd));
                    $months = max(1, (int) ceil($days / 30));
                } else {
                    $months = max(1, (int) ($data['months'] ?? 1));
                    $durationDays = ($premiumPlan?->duration_days ?? 30) * $months;
                    $periodStart = ($extendFromCurrent && $isCurrentlyPaid)
                        ? $subscription->ends_at->copy()
                        : $now;
                    $periodEnd = $periodStart->copy()->addDays($durationDays);
                }

                $subscriptionStart = ($extendFromCurrent && $isCurrentlyPaid && $subscription->starts_at)
                    ? $subscription->starts_at
                    : $periodStart;

                $subscription->update([
                    'plan_id' => $premiumPlan?->id ?? $subscription->plan_id,
                    'status' => CompanySubscription::STATUS_ACTIVE,
                    'trial_used' => true,
                    'extra_employees' => $extraEmployees,
                    'subscription_months' => (int) $subscription->subscription_months + $months,
                    'starts_at' => $subscriptionStart,
                    'ends_at' => $periodEnd,
                    'downgraded_at' => null,
                ]);

                if (filter_var($data['record_transaction'] ?? true, FILTER_VALIDATE_BOOLEAN)) {
                    $manualAmount = max(0, (int) ($data['total_amount'] ?? 0));
                    $note = trim((string) ($data['description'] ?? ''));
                    $description = $note !== ''
                        ? $note
                        : "Aktivasi Manual Admin ({$months} bln, +{$extraEmployees} extra karyawan)";

                    $createdTx = SubscriptionTransaction::create([
                        'invoice_number' => $this->generateInvoiceNumber(),
                        'external_id' => $this->generateExternalId($company->id),
                        'company_id' => $company->id,
                        'user_id' => $adminUser?->id ?? $company->user_id,
                        'plan_id' => $premiumPlan?->id,
                        'type' => 'subscription',
                        'description' => $description,
                        'plan_name' => $premiumPlan?->name ?? 'Paket Premium',
                        'months' => $months,
                        'extra_employees' => $extraEmployees,
                        'extra_months' => $months,
                        'base_amount' => $manualAmount,
                        'extra_amount' => 0,
                        'subtotal' => $manualAmount,
                        'discount_amount' => 0,
                        'admin_fee' => 0,
                        'tax_percent' => 0,
                        'tax_amount' => 0,
                        'total_amount' => $manualAmount,
                        'status' => SubscriptionTransaction::STATUS_PAID,
                        'payment_method' => 'MANUAL_ADMIN',
                        'payment_channel' => $manualAmount > 0 ? 'TRANSFER_DIRECT' : 'ADMIN_OVERRIDE',
                        'period_starts_at' => $periodStart,
                        'period_ends_at' => $periodEnd,
                        'paid_at' => $now,
                    ]);
                }
            }

            return [
                'subscription' => $subscription->fresh(),
                'transaction' => $createdTx,
                'summary' => $this->getSummary($company->fresh()),
            ];
        });
    }

    /**
     * Activate or extend subscription period inside a locked DB transaction.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function activateTransaction(SubscriptionTransaction $transaction, array $payload): void
    {
        $subscription = CompanySubscription::where('company_id', $transaction->company_id)
            ->lockForUpdate()
            ->first();

        if (!$subscription) {
            $subscription = CompanySubscription::create([
                'company_id' => $transaction->company_id,
                'plan_id' => $transaction->plan_id,
                'status' => CompanySubscription::STATUS_EXPIRED,
                'trial_used' => true,
            ]);
        }

        $premiumPlan = $transaction->plan ?? SubscriptionPlan::where('slug', 'premium')->first();
        $now = now();
        $paidAt = $this->parseXenditTimestamp($payload['paid_at'] ?? null, $now);

        if ($transaction->type === 'extra_quota' && (int) $transaction->months === 0) {
            $hasActivePaidPeriod = $subscription->status === CompanySubscription::STATUS_ACTIVE
                && $subscription->ends_at
                && $subscription->ends_at->isFuture();

            if ($hasActivePaidPeriod) {
                $periodStart = $subscription->starts_at ?? $now;
                $periodEnd = $subscription->ends_at;

                $subscription->update([
                    'extra_employees' => (int) $subscription->extra_employees + (int) $transaction->extra_employees,
                ]);
            } else {
                // Stale extra_quota invoices paid after expiry or downgrade must never reactivate or grant free days.
                $periodStart = $subscription->starts_at ?? $now;
                $periodEnd = $subscription->ends_at ?? $now;

                if ($subscription->status !== CompanySubscription::STATUS_FREE) {
                    $subscription->update([
                        'extra_employees' => (int) $subscription->extra_employees + (int) $transaction->extra_employees,
                    ]);
                }
            }
        } else {
            $durationDays = ($premiumPlan?->duration_days ?? 30) * max(1, (int) $transaction->months);
            $isCurrentlyPaidActive = $subscription->status === CompanySubscription::STATUS_ACTIVE
                && $subscription->ends_at
                && $subscription->ends_at->isFuture();

            $periodStart = $isCurrentlyPaidActive ? $subscription->ends_at->copy() : $now;
            $periodEnd = $periodStart->copy()->addDays($durationDays);

            $subscriptionStart = $isCurrentlyPaidActive && $subscription->starts_at
                ? $subscription->starts_at
                : $periodStart;

            $subscription->update([
                'plan_id' => $premiumPlan?->id ?? $subscription->plan_id,
                'status' => CompanySubscription::STATUS_ACTIVE,
                'trial_used' => true,
                'extra_employees' => (int) $transaction->extra_employees,
                'subscription_months' => (int) $subscription->subscription_months + (int) $transaction->months,
                'starts_at' => $subscriptionStart,
                'ends_at' => $periodEnd,
                'downgraded_at' => null,
            ]);
        }

        $transaction->update([
            'status' => SubscriptionTransaction::STATUS_PAID,
            'xendit_invoice_id' => $payload['id'] ?? $transaction->xendit_invoice_id,
            'payment_method' => $payload['payment_method'] ?? $transaction->payment_method,
            'payment_channel' => $payload['payment_channel'] ?? $transaction->payment_channel,
            'paid_at' => $paidAt,
            'period_starts_at' => $periodStart,
            'period_ends_at' => $periodEnd,
            'webhook_payload' => $payload,
        ]);
    }

    protected function parseXenditTimestamp(mixed $value, ?Carbon $fallback = null): ?Carbon
    {
        if (empty($value)) {
            return $fallback;
        }

        return Carbon::parse((string) $value)->timezone(config('app.timezone'));
    }

    protected function resolveRemainingBillingMonths(CompanySubscription $subscription): int
    {
        if (!$subscription->ends_at || $subscription->ends_at->isPast()) {
            return 1;
        }

        $remainingDays = max(1, (int) now()->diffInDays($subscription->ends_at, false));

        return max(1, (int) ceil($remainingDays / 30));
    }

    protected function generateInvoiceNumber(): string
    {
        return 'INV' . now()->format('YmdHis') . str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT);
    }

    protected function generateTrialInvoiceNumber(int $companyId): string
    {
        return 'INV000000' . str_pad((string) $companyId, 6, '0', STR_PAD_LEFT);
    }

    protected function generateExternalId(int $companyId): string
    {
        return 'SUB-' . $companyId . '-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(4));
    }
}
