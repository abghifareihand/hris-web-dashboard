<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionTransaction;
use App\Services\SubscriptionService;
use App\Services\XenditService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use InvalidArgumentException;

class PaymentTesterController extends Controller
{
    public function __construct(
        protected SubscriptionService $subscriptionService,
        protected XenditService $xenditService
    ) {}

    public function index(Request $request)
    {
        $companies = Company::with('owner:id,name,email')
            ->orderBy('name_company')
            ->get()
            ->map(function (Company $company) {
                $summary = $this->subscriptionService->getSummary($company);

                return [
                    'id' => $company->id,
                    'name' => $company->name,
                    'email' => $company->email,
                    'owner_name' => $company->owner?->name ?? '-',
                    'subscription_status' => $summary['status'],
                    'subscription_label' => $summary['plan_name'],
                    'ends_at' => $summary['ends_at_formatted'],
                    'extra_employees' => $summary['extra_employees'],
                ];
            });

        $premiumPlan = SubscriptionPlan::where('slug', 'premium')->first();

        $transactions = SubscriptionTransaction::with('company:id,name_company,email')
            ->where('type', '!=', 'trial')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(25)
            ->get()
            ->map(fn (SubscriptionTransaction $tx) => $this->formatTransaction($tx));

        $preview = $request->session()->get('xendit_preview');
        if (!$preview && $transactions->isNotEmpty()) {
            $latest = $transactions->first();
            $preview = [
                'transaction' => $latest,
                'xendit_raw' => $latest['webhook_payload'] ?? null,
            ];
        }

        return Inertia::render('Admin/PaymentTester/Index', [
            'companies' => $companies,
            'transactions' => $transactions,
            'pricing' => [
                'base_price' => (int) ($premiumPlan?->price ?? 30000),
                'extra_employee_price' => (int) ($premiumPlan?->extra_employee_price ?? 2000),
                'admin_fee' => PlatformSetting::getInt('payment_admin_fee', 10000),
                'tax_percent' => (float) PlatformSetting::getValue('payment_tax_percent', '0'),
            ],
            'xenditConfigured' => !empty(config('services.xendit.secret_key')) && !empty(config('services.xendit.callback_token')),
            'webhookUrl' => url('/api/webhooks/xendit/invoice'),
            'canSimulateWebhook' => !app()->isProduction(),
            'preview' => $preview,
        ]);
    }

    public function createInvoice(Request $request)
    {
        $validated = $request->validate([
            'company_id' => 'required|exists:companies,id',
            'months' => 'required|integer|min:0|max:36',
            'extra_employees' => 'required|integer|min:0|max:5000',
        ]);

        $company = Company::with('owner')->findOrFail($validated['company_id']);
        $user = $company->owner ?? $request->user();

        try {
            $transaction = $this->subscriptionService->createDraftTransaction(
                $company,
                $user,
                (int) $validated['months'],
                (int) $validated['extra_employees'],
                'admin-tester'
            );

            $transaction = $this->subscriptionService->initiateXenditPayment($transaction);

            $xenditRaw = null;
            if ($transaction->xendit_invoice_id) {
                try {
                    $xenditRaw = $this->xenditService->getInvoice($transaction->xendit_invoice_id);
                } catch (\Throwable) {
                    $xenditRaw = null;
                }
            }

            return redirect()
                ->route('admin.payment-tester.index')
                ->with('success', "Invoice Xendit {$transaction->invoice_number} berhasil dibuat.")
                ->with('xendit_preview', [
                    'transaction' => $this->formatTransaction($transaction->fresh('company')),
                    'xendit_raw' => $xenditRaw,
                ]);
        } catch (InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal membuat invoice Xendit: ' . $e->getMessage());
        }
    }

    public function syncInvoice(SubscriptionTransaction $transaction)
    {
        if (!$transaction->xendit_invoice_id) {
            return back()->with('error', 'Invoice ini belum memiliki ID Xendit.');
        }

        try {
            $xenditRaw = $this->xenditService->getInvoice($transaction->xendit_invoice_id);
            $updated = $this->subscriptionService->processXenditStatusPayload($xenditRaw);

            return redirect()
                ->route('admin.payment-tester.index')
                ->with('success', "Status invoice {$updated->invoice_number} tersinkron: " . strtoupper($updated->status))
                ->with('xendit_preview', [
                    'transaction' => $this->formatTransaction($updated->fresh('company')),
                    'xendit_raw' => $xenditRaw,
                ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal sync dari Xendit: ' . $e->getMessage());
        }
    }

    public function simulatePaid(SubscriptionTransaction $transaction)
    {
        abort_if(app()->isProduction(), 403, 'Simulasi webhook lokal hanya tersedia di mode non-production.');

        if ($transaction->status === SubscriptionTransaction::STATUS_PAID) {
            return back()->with('info', 'Invoice ini sudah berstatus Lunas.');
        }

        if ($transaction->status !== SubscriptionTransaction::STATUS_PENDING) {
            return back()->with('error', 'Hanya invoice berstatus Menunggu Pembayaran yang dapat disimulasikan lunas.');
        }

        $updated = $this->subscriptionService->processXenditStatusPayload([
            'id' => $transaction->xendit_invoice_id ?? 'SIM-' . $transaction->id,
            'external_id' => $transaction->external_id,
            'status' => 'PAID',
            'amount' => $transaction->total_amount,
            'paid_amount' => $transaction->total_amount,
            'payment_method' => 'SIMULATION',
            'payment_channel' => 'QRIS',
            'paid_at' => now()->toIso8601String(),
        ]);

        return redirect()
            ->route('admin.payment-tester.index')
            ->with('success', "Simulasi PAID berhasil! Paket perusahaan kini aktif sampai {$updated->period_ends_at?->format('d M Y')}.")
            ->with('xendit_preview', [
                'transaction' => $this->formatTransaction($updated->fresh('company')),
                'xendit_raw' => $updated->webhook_payload,
            ]);
    }

    public function expireInvoice(SubscriptionTransaction $transaction)
    {
        try {
            $updated = $this->subscriptionService->cancelTransaction($transaction);

            return redirect()
                ->route('admin.payment-tester.index')
                ->with('success', "Invoice {$updated->invoice_number} berhasil dibatalkan.")
                ->with('xendit_preview', [
                    'transaction' => $this->formatTransaction($updated->fresh('company')),
                    'xendit_raw' => null,
                ]);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroyInvoice(SubscriptionTransaction $transaction)
    {
        if ($transaction->type === 'trial') {
            return back()->with('error', 'Riwayat Trial bawaan perusahaan tidak dapat dihapus.');
        }

        if ($transaction->status === SubscriptionTransaction::STATUS_PENDING && $transaction->xendit_invoice_id) {
            try {
                $this->xenditService->expireInvoice($transaction->xendit_invoice_id);
            } catch (\Throwable) {
                // Non-fatal if invoice already expired on Xendit
            }
        }

        $invoiceNumber = $transaction->invoice_number;
        $transaction->delete();

        return redirect()
            ->route('admin.payment-tester.index')
            ->with('success', "Invoice {$invoiceNumber} berhasil dihapus.");
    }

    /**
     * @return array<string, mixed>
     */
    protected function formatTransaction(SubscriptionTransaction $tx): array
    {
        return [
            'id' => $tx->id,
            'invoice_number' => $tx->invoice_number,
            'external_id' => $tx->external_id,
            'xendit_invoice_id' => $tx->xendit_invoice_id,
            'company_name' => $tx->company?->name ?? '-',
            'company_email' => $tx->company?->email ?? '-',
            'description' => $tx->description,
            'months' => $tx->months,
            'extra_employees' => $tx->extra_employees,
            'subtotal' => $tx->subtotal,
            'admin_fee' => $tx->admin_fee,
            'tax_amount' => $tx->tax_amount,
            'total_amount' => $tx->total_amount,
            'status' => $tx->status,
            'payment_method' => $tx->payment_method,
            'payment_channel' => $tx->payment_channel,
            'checkout_url' => $tx->checkout_url,
            'expires_at' => $tx->expires_at?->format('Y-m-d H:i'),
            'paid_at' => $tx->paid_at?->format('Y-m-d H:i'),
            'created_at' => $tx->created_at?->format('Y-m-d H:i'),
            'webhook_payload' => $tx->webhook_payload,
        ];
    }
}
