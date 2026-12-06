<?php

namespace App\Http\Controllers\Api\Owner;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Shift;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionTransaction;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use RuntimeException;

class SubscriptionController extends Controller
{
    public function __construct(protected SubscriptionService $subscriptionService) {}

    /**
     * Subscription overview: active status, quota usage/limits, plans, and billing history.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $company = $user->getCompany();

        if (!$company) {
            return response()->json([
                'status' => false,
                'message' => 'Perusahaan tidak ditemukan.',
            ], 404);
        }

        $summary = $this->subscriptionService->getSummary($company);

        $plans = SubscriptionPlan::where('is_active', true)
            ->orderBy('sort_order')
            ->get()
            ->map(fn (SubscriptionPlan $plan) => [
                'id' => $plan->id,
                'slug' => $plan->slug,
                'name' => $plan->name,
                'badge' => $plan->badge,
                'description' => $plan->description,
                'price' => $plan->price,
                'extra_employee_price' => $plan->extra_employee_price,
                'duration_days' => $plan->duration_days,
                'max_employees' => $plan->max_employees,
                'max_branches' => $plan->max_branches,
                'max_divisions' => $plan->max_divisions,
                'max_positions' => $plan->max_positions,
                'max_shifts' => $plan->max_shifts,
                'features' => $plan->features ?? [],
                'is_popular' => $plan->is_popular,
            ]);

        $transactions = SubscriptionTransaction::where('company_id', $company->id)
            ->where('status', '!=', SubscriptionTransaction::STATUS_CANCELLED)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (SubscriptionTransaction $tx) => $this->formatTransaction($tx, $summary));

        return response()->json([
            'status' => true,
            'message' => 'Data langganan berhasil diambil.',
            'data' => [
                'summary' => $summary,
                'plans' => $plans,
                'transactions' => $transactions,
            ],
        ]);
    }

    /**
     * Preview billing breakdown (months + extra employees + admin fee + tax).
     */
    public function preview(Request $request)
    {
        $company = $request->user()->getCompany();
        if (!$company) {
            return response()->json([
                'status' => false,
                'message' => 'Perusahaan tidak ditemukan.',
            ], 404);
        }

        $validator = Validator::make($request->all(), [
            'months' => 'required|integer|min:0|max:36',
            'extra_employees' => 'nullable|integer|min:0|max:5000',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        try {
            $quote = $this->subscriptionService->calculateQuote(
                $company,
                (int) $request->input('months'),
                (int) $request->input('extra_employees', 0)
            );

            return response()->json([
                'status' => true,
                'message' => 'Rincian pembayaran berhasil dihitung.',
                'data' => [
                    'type' => $quote['type'],
                    'description' => $quote['description'],
                    'months' => $quote['months'],
                    'extra_employees' => $quote['extra_employees'],
                    'extra_months' => $quote['extra_months'],
                    'base_unit_price' => $quote['base_unit_price'],
                    'extra_unit_price' => $quote['extra_unit_price'],
                    'base_amount' => $quote['base_amount'],
                    'extra_amount' => $quote['extra_amount'],
                    'subtotal' => $quote['subtotal'],
                    'discount_amount' => $quote['discount_amount'],
                    'admin_fee' => $quote['admin_fee'],
                    'tax_percent' => $quote['tax_percent'],
                    'tax_amount' => $quote['tax_amount'],
                    'total_amount' => $quote['total_amount'],
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Create a pending subscription invoice (optionally immediately initiating Xendit checkout URL).
     */
    public function createInvoice(Request $request)
    {
        $user = $request->user();
        $company = $user->getCompany();

        if (!$company) {
            return response()->json([
                'status' => false,
                'message' => 'Perusahaan tidak ditemukan.',
            ], 404);
        }

        if (!$user->isOwner()) {
            return response()->json([
                'status' => false,
                'message' => 'Hanya Owner perusahaan yang dapat membuat tagihan langganan.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'months' => 'required|integer|min:0|max:36',
            'extra_employees' => 'nullable|integer|min:0|max:5000',
            'app_version' => 'nullable|string|max:50',
            'pay_immediately' => 'nullable|boolean',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => false,
                'message' => $validator->errors()->first(),
            ], 422);
        }

        try {
            $transaction = $this->subscriptionService->createDraftTransaction(
                $company,
                $user,
                (int) $request->input('months'),
                (int) $request->input('extra_employees', 0),
                $request->input('app_version')
            );

            if ($request->boolean('pay_immediately')) {
                $transaction = $this->subscriptionService->initiateXenditPayment($transaction);
            }

            return response()->json([
                'status' => true,
                'message' => 'Tagihan berhasil dibuat.',
                'data' => $this->formatTransaction($transaction),
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (RuntimeException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 502);
        }
    }

    /**
     * Get single invoice detail (with optional ?sync=1 to query Xendit live status).
     */
    public function showInvoice(Request $request, $id)
    {
        $company = $request->user()->getCompany();
        if (!$company) {
            return response()->json([
                'status' => false,
                'message' => 'Perusahaan tidak ditemukan.',
            ], 404);
        }

        $transaction = SubscriptionTransaction::where('company_id', $company->id)
            ->where(function ($q) use ($id) {
                $q->where('id', $id)
                  ->orWhere('external_id', $id)
                  ->orWhere('invoice_number', $id);
            })
            ->first();

        if (!$transaction) {
            return response()->json([
                'status' => false,
                'message' => 'Tagihan tidak ditemukan.',
            ], 404);
        }

        if ($request->boolean('sync') && $transaction->status === SubscriptionTransaction::STATUS_PENDING && $transaction->xendit_invoice_id) {
            try {
                $transaction = $this->subscriptionService->syncTransactionFromXendit($transaction);
            } catch (\Throwable $e) {
                Log::warning("Gagal sync invoice Xendit #{$transaction->id}: " . $e->getMessage());
            }
        }

        return response()->json([
            'status' => true,
            'message' => 'Detail tagihan berhasil diambil.',
            'data' => $this->formatTransaction($transaction),
        ]);
    }

    /**
     * Generate Xendit checkout URL (WebView) for an existing pending bill.
     */
    public function payInvoice(Request $request, $id)
    {
        $user = $request->user();
        $company = $user->getCompany();

        if (!$company) {
            return response()->json([
                'status' => false,
                'message' => 'Perusahaan tidak ditemukan.',
            ], 404);
        }

        if (!$user->isOwner()) {
            return response()->json([
                'status' => false,
                'message' => 'Hanya Owner perusahaan yang dapat melakukan pembayaran langganan.',
            ], 403);
        }

        $transaction = SubscriptionTransaction::where('company_id', $company->id)->find($id);
        if (!$transaction) {
            return response()->json([
                'status' => false,
                'message' => 'Tagihan tidak ditemukan.',
            ], 404);
        }

        try {
            $transaction = $this->subscriptionService->initiateXenditPayment($transaction);

            return response()->json([
                'status' => true,
                'message' => 'Link pembayaran Xendit berhasil dibuat.',
                'data' => [
                    'checkout_url' => $transaction->checkout_url,
                    'invoice' => $this->formatTransaction($transaction),
                ],
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Throwable $e) {
            Log::error("Error create Xendit invoice #{$transaction->id}: " . $e->getMessage());

            return response()->json([
                'status' => false,
                'message' => 'Gagal menghubungi payment gateway Xendit. Silakan coba lagi.',
            ], 502);
        }
    }

    /**
     * Cancel a pending subscription bill.
     */
    public function cancelInvoice(Request $request, $id)
    {
        $user = $request->user();
        $company = $user->getCompany();

        if (!$company || !$user->isOwner()) {
            return response()->json([
                'status' => false,
                'message' => 'Akses ditolak.',
            ], 403);
        }

        $transaction = SubscriptionTransaction::where('company_id', $company->id)->find($id);
        if (!$transaction) {
            return response()->json([
                'status' => false,
                'message' => 'Tagihan tidak ditemukan.',
            ], 404);
        }

        try {
            $transaction = $this->subscriptionService->cancelTransaction($transaction);

            return response()->json([
                'status' => true,
                'message' => 'Tagihan berhasil dibatalkan.',
                'data' => $this->formatTransaction($transaction),
            ]);
        } catch (RuntimeException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Overview of all current resources vs Free tier limits for the "Kembali ke Akun Free" cleanup screen.
     */
    public function downgradePreview(Request $request)
    {
        $user = $request->user();
        $company = $user->getCompany();

        if (!$company || !$user->isOwner()) {
            return response()->json([
                'status' => false,
                'message' => 'Akses ditolak.',
            ], 403);
        }

        $freePlan = SubscriptionPlan::where('slug', 'free')->first();
        $limits = [
            'employees' => $freePlan?->max_employees ?? SubscriptionService::FREE_DEFAULTS['employees'],
            'branches' => $freePlan?->max_branches ?? SubscriptionService::FREE_DEFAULTS['branches'],
            'divisions' => $freePlan?->max_divisions ?? SubscriptionService::FREE_DEFAULTS['divisions'],
            'positions' => $freePlan?->max_positions ?? SubscriptionService::FREE_DEFAULTS['positions'],
            'shifts' => $freePlan?->max_shifts ?? SubscriptionService::FREE_DEFAULTS['shifts'],
        ];

        $employees = Employee::where('company_id', $company->id)
            ->with('user:id,email,phone')
            ->orderBy('name')
            ->get()
            ->map(fn (Employee $emp) => [
                'id' => $emp->id,
                'name' => $emp->name,
                'email' => $emp->user?->email ?? $emp->email,
                'phone' => $emp->user?->phone,
            ]);

        $branches = Branch::where('company_id', $company->id)
            ->orderBy('name')
            ->get(['id', 'name', 'code', 'address']);

        $divisions = Division::where('company_id', $company->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        $positions = Position::where('company_id', $company->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        $shifts = Shift::where('company_id', $company->id)
            ->orderBy('name')
            ->get(['id', 'name', 'clock_in', 'clock_out'])
            ->map(fn (Shift $shift) => [
                'id' => $shift->id,
                'name' => $shift->name,
                'clock_in' => $shift->clock_in ? substr($shift->clock_in, 0, 5) : null,
                'clock_out' => $shift->clock_out ? substr($shift->clock_out, 0, 5) : null,
            ]);

        $sections = [
            [
                'resource' => 'employees',
                'title' => 'Jumlah Maksimal Karyawan',
                'max_limit' => $limits['employees'],
                'current_count' => $employees->count(),
                'excess_count' => max(0, $employees->count() - $limits['employees']),
                'items' => $employees,
            ],
            [
                'resource' => 'branches',
                'title' => 'Jumlah Maksimal Cabang',
                'max_limit' => $limits['branches'],
                'current_count' => $branches->count(),
                'excess_count' => max(0, $branches->count() - $limits['branches']),
                'items' => $branches,
            ],
            [
                'resource' => 'divisions',
                'title' => 'Jumlah Maksimal Divisi',
                'max_limit' => $limits['divisions'],
                'current_count' => $divisions->count(),
                'excess_count' => max(0, $divisions->count() - $limits['divisions']),
                'items' => $divisions,
            ],
            [
                'resource' => 'positions',
                'title' => 'Jumlah Maksimal Jabatan',
                'max_limit' => $limits['positions'],
                'current_count' => $positions->count(),
                'excess_count' => max(0, $positions->count() - $limits['positions']),
                'items' => $positions,
            ],
            [
                'resource' => 'shifts',
                'title' => 'Jumlah Maksimal Shift',
                'max_limit' => $limits['shifts'],
                'current_count' => $shifts->count(),
                'excess_count' => max(0, $shifts->count() - $limits['shifts']),
                'items' => $shifts,
            ],
        ];

        $canContinueFree = collect($sections)->every(fn ($s) => $s['excess_count'] === 0);

        return response()->json([
            'status' => true,
            'message' => 'Data penyesuaian akun Free berhasil diambil.',
            'data' => [
                'can_continue_free' => $canContinueFree,
                'sections' => $sections,
            ],
        ]);
    }

    /**
     * Delete an excess employee/branch/division/position/shift during downgrade cleanup.
     */
    public function deleteCleanupItem(Request $request, string $type, int $id)
    {
        $user = $request->user();
        $company = $user->getCompany();

        if (!$company || !$user->isOwner()) {
            return response()->json([
                'status' => false,
                'message' => 'Akses ditolak.',
            ], 403);
        }

        try {
            $this->subscriptionService->deleteCleanupItem($company, $type, $id);

            return response()->json([
                'status' => true,
                'message' => 'Data berhasil dihapus.',
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'status' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json([
                'status' => false,
                'message' => 'Data tidak ditemukan.',
            ], 404);
        }
    }

    /**
     * Confirm downgrade to Free tier once all excess resources have been removed.
     */
    public function downgradeFree(Request $request)
    {
        $user = $request->user();
        $company = $user->getCompany();

        if (!$company || !$user->isOwner()) {
            return response()->json([
                'status' => false,
                'message' => 'Hanya Owner perusahaan yang dapat beralih ke akun Free.',
            ], 403);
        }

        $result = $this->subscriptionService->downgradeToFree($company);

        if (!$result['success']) {
            return response()->json([
                'status' => false,
                'code' => 'FREE_QUOTA_EXCEEDED',
                'message' => $result['message'],
                'violations' => $result['violations'],
            ], 422);
        }

        return response()->json([
            'status' => true,
            'message' => $result['message'],
            'data' => [
                'summary' => $result['summary'],
            ],
        ]);
    }

    /**
     * Format SubscriptionTransaction consistently for Mobile UI & detail modal.
     *
     * @param  array<string, mixed>|null  $summary
     * @return array<string, mixed>
     */
    protected function formatTransaction(SubscriptionTransaction $tx, ?array $summary = null): array
    {
        $displayStatus = $tx->status;
        if ($tx->type === 'trial' && $summary && ($summary['is_expired'] ?? false)) {
            $displayStatus = 'expired';
        } elseif ($tx->type === 'trial' && $tx->period_ends_at && $tx->period_ends_at->isPast()) {
            $displayStatus = 'expired';
        }

        $statusLabel = match ($displayStatus) {
            'paid' => 'Lunas',
            'pending' => 'Menunggu Pembayaran',
            'expired' => 'Expired',
            'cancelled' => 'Dibatalkan',
            'failed' => 'Gagal',
            default => ucfirst($displayStatus),
        };

        return [
            'id' => $tx->id,
            'invoice_number' => $tx->invoice_number,
            'external_id' => $tx->external_id,
            'xendit_invoice_id' => $tx->xendit_invoice_id,
            'type' => $tx->type,
            'description' => $tx->description,
            'plan_name' => $tx->plan_name,
            'months' => $tx->months,
            'extra_employees' => $tx->extra_employees,
            'extra_months' => $tx->extra_months,
            'base_amount' => $tx->base_amount,
            'extra_amount' => $tx->extra_amount,
            'subtotal' => $tx->subtotal,
            'discount_amount' => $tx->discount_amount,
            'admin_fee' => $tx->admin_fee,
            'tax_percent' => $tx->tax_percent,
            'tax_amount' => $tx->tax_amount,
            'total_amount' => $tx->total_amount,
            'status' => $displayStatus,
            'status_label' => $statusLabel,
            'payment_method' => $tx->payment_method,
            'payment_channel' => $tx->payment_channel,
            'checkout_url' => $tx->checkout_url,
            'app_version' => $tx->app_version,
            'period_starts_at' => $tx->period_starts_at?->toIso8601String(),
            'period_ends_at' => $tx->period_ends_at?->toIso8601String(),
            'expires_at' => $tx->expires_at?->toIso8601String(),
            'paid_at' => $tx->paid_at?->toIso8601String(),
            'cancelled_at' => $tx->cancelled_at?->toIso8601String(),
            'created_at' => $tx->created_at?->toIso8601String(),
        ];
    }
}
