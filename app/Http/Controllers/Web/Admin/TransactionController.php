<?php

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionTransaction;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class TransactionController extends Controller
{
    public function __construct(protected SubscriptionService $subscriptionService) {}

    public function index(Request $request)
    {
        $transactions = SubscriptionTransaction::with('company:id,name_company,email')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (SubscriptionTransaction $tx) => $this->serializeTransaction($tx));

        return Inertia::render('Admin/Transactions/Index', [
            'transactions' => $transactions,
        ]);
    }

    public function show(SubscriptionTransaction $transaction)
    {
        $transaction->load('company:id,name_company,email');
        $companySummary = $transaction->company
            ? $this->subscriptionService->getSummary($transaction->company)
            : null;

        return Inertia::render('Admin/Transactions/Show', [
            'transaction' => $this->serializeTransaction($transaction),
            'companySummary' => $companySummary,
        ]);
    }

    public function sync(SubscriptionTransaction $transaction)
    {
        if (!$transaction->xendit_invoice_id) {
            return back()->with('error', 'Transaksi ini tidak terhubung dengan invoice Xendit.');
        }

        try {
            $updated = $this->subscriptionService->syncTransactionFromXendit($transaction);

            return back()->with('success', "Status transaksi {$updated->invoice_number} tersinkron dari Xendit: " . strtoupper($updated->status) . '.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal menyinkronkan status dari Xendit: ' . $e->getMessage());
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function serializeTransaction(SubscriptionTransaction $tx): array
    {
        return [
            'id' => $tx->invoice_number,
            'transaction_id' => $tx->id,
            'company_id' => $tx->company_id,
            'external_id' => $tx->external_id,
            'xendit_invoice_id' => $tx->xendit_invoice_id,
            'company_name' => $tx->company?->name ?? '-',
            'company_email' => $tx->company?->email ?? '-',
            'type' => $tx->type,
            'plan_name' => $tx->plan_name,
            'description' => $tx->description,
            'months' => $tx->months,
            'extra_employees' => $tx->extra_employees,
            'base_amount' => $tx->base_amount,
            'extra_amount' => $tx->extra_amount,
            'subtotal' => $tx->subtotal,
            'admin_fee' => $tx->admin_fee,
            'tax_percent' => $tx->tax_percent,
            'tax_amount' => $tx->tax_amount,
            'amount' => $tx->total_amount,
            'payment_method_raw' => $tx->payment_method,
            'payment_channel_raw' => $tx->payment_channel,
            'payment_method' => $tx->payment_channel
                ? trim(($tx->payment_method ? $tx->payment_method . ' - ' : '') . $tx->payment_channel)
                : ($tx->payment_method ?: ($tx->type === 'trial' ? 'Trial Otomatis' : 'Xendit Invoice')),
            'status' => $tx->status,
            'display_date' => ($tx->paid_at ?? $tx->created_at)?->format('d/m/Y H.i'),
            'paid_at' => $tx->paid_at?->translatedFormat('d M Y H.i'),
            'created_at' => $tx->created_at?->translatedFormat('d M Y H.i'),
            'expires_at' => $tx->expires_at?->translatedFormat('d M Y H.i'),
            'period_starts_at' => $tx->period_starts_at?->translatedFormat('d M Y'),
            'period_ends_at' => $tx->period_ends_at?->translatedFormat('d M Y'),
            'period_ends_input' => $tx->period_ends_at?->format('Y-m-d') ?? '',
            'checkout_url' => $tx->checkout_url,
        ];
    }
}
