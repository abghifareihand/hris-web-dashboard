<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Badge from '@/Components/UI/Badge.vue';
import Button from '@/Components/UI/Button.vue';
import { getSubscriptionPlanBadge, getTransactionPlanBadge } from '@/Utils/subscriptionBadges';

const props = defineProps({
    transaction: {
        type: Object,
        required: true,
    },
    companySummary: {
        type: Object,
        default: null,
    },
});

const formatRupiah = (val) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(val || 0);

const getStatusBadge = (status) => {
    switch (status) {
        case 'paid':
            return { label: 'Lunas', variant: 'success' };
        case 'pending':
            return { label: 'Menunggu Pembayaran', variant: 'warning' };
        case 'expired':
            return { label: 'Kedaluwarsa', variant: 'danger' };
        case 'cancelled':
            return { label: 'Dibatalkan', variant: 'secondary' };
        default:
            return { label: 'Gagal', variant: 'danger' };
    }
};
const isSyncing = ref(false);

const syncFromXendit = () => {
    if (isSyncing.value || !props.transaction.xendit_invoice_id) return;
    isSyncing.value = true;
    router.post(
        route('admin.transactions.sync', props.transaction.transaction_id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                isSyncing.value = false;
            },
        }
    );
};

const getEffectiveStatusText = (status) => {
    switch (status) {
        case 'active':
            return 'Aktif (Premium)';
        case 'trial':
            return 'Aktif (Trial)';
        case 'free':
            return 'Aktif (Free)';
        case 'expired':
            return 'Kadaluwarsa';
        default:
            return status || '-';
    }
};

const formatOrganizationLimits = (summary) => {
    if (!summary) return '-';
    if (summary.is_expired || summary.status === 'expired') {
        return 'Diblokir (Kadaluwarsa)';
    }
    if (summary.is_paid_or_trial) {
        return 'Unlimited';
    }
    const l = summary.limits || {};
    if (l.branches == null && l.divisions == null && l.positions == null && l.shifts == null) {
        return 'Unlimited';
    }
    return `${l.branches ?? 0} / ${l.divisions ?? 0} / ${l.positions ?? 0} / ${l.shifts ?? 0}`;
};
</script>

<template>
    <Head :title="`Detail Transaksi #${transaction.id}`" />

    <AppLayout>
        <div class="w-full space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div class="flex items-start gap-3.5 sm:gap-4">
                    <Link
                        :href="route('admin.transactions.index')"
                        class="group inline-flex items-center justify-center w-10 h-10 rounded-xl bg-white border border-slate-200/80 text-slate-600 hover:text-slate-900 hover:border-slate-300 hover:bg-slate-50 shadow-xs transition-all shrink-0 mt-0.5"
                        title="Kembali ke Transaksi & Tagihan"
                    >
                        <svg class="w-5 h-5 transition-transform duration-200 group-hover:-translate-x-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                    </Link>
                    <div>
                        <div class="flex flex-wrap items-center gap-2.5">
                            <h1 class="text-2xl font-bold text-slate-900 tracking-tight font-mono">#{{ transaction.id }}</h1>
                            <Badge :variant="getStatusBadge(transaction.status).variant" size="sm">
                                {{ getStatusBadge(transaction.status).label }}
                            </Badge>
                        </div>
                        <p class="text-xs sm:text-sm text-slate-500 mt-1">
                            Detail invoice, rincian biaya, dan status langganan perusahaan klien.
                        </p>
                    </div>
                </div>

                <div v-if="transaction.status === 'pending' && transaction.xendit_invoice_id" class="flex items-center gap-2.5">
                    <Button
                        type="button"
                        variant="secondary"
                        :loading="isSyncing"
                        @click="syncFromXendit"
                    >
                        <svg class="w-4 h-4 mr-1.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                        </svg>
                        Sync Status Xendit
                    </Button>
                </div>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <!-- Left: Invoice & Billing Breakdown -->
                <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                    <div class="px-6 py-4 border-b border-slate-100 rounded-t-2xl">
                        <h2 class="text-base font-bold text-slate-900">Rincian Invoice &amp; Pembayaran</h2>
                    </div>

                    <div class="p-6 space-y-5 text-sm">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/70">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Perusahaan Klien</p>
                                <p class="font-bold text-slate-900 mt-1">{{ transaction.company_name }}</p>
                                <p class="text-xs text-slate-500 mt-0.5">{{ transaction.company_email }}</p>
                            </div>
                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/70">
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">Paket &amp; Durasi</p>
                                <p class="font-bold text-slate-900 mt-1">{{ getTransactionPlanBadge(transaction).label }}</p>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    {{ transaction.months }} bulan &bull; +{{ transaction.extra_employees }} extra karyawan
                                </p>
                            </div>
                        </div>

                        <div class="space-y-2.5 text-xs sm:text-sm border-t border-slate-100 pt-4">
                            <div class="flex justify-between gap-4 py-1">
                                <span class="text-slate-500">Keterangan</span>
                                <span class="font-medium text-slate-900 text-right">{{ transaction.description }}</span>
                            </div>
                            <div v-if="transaction.external_id" class="flex justify-between gap-4 py-1">
                                <span class="text-slate-500">External ID</span>
                                <span class="font-mono text-xs text-slate-800">{{ transaction.external_id }}</span>
                            </div>
                            <div v-if="transaction.xendit_invoice_id" class="flex justify-between gap-4 py-1">
                                <span class="text-slate-500">Xendit Invoice ID</span>
                                <span class="font-mono text-xs text-slate-800">{{ transaction.xendit_invoice_id }}</span>
                            </div>
                            <div class="flex justify-between gap-4 py-1">
                                <span class="text-slate-500">Metode Pembayaran</span>
                                <span class="font-medium text-slate-900">{{ transaction.payment_method }}</span>
                            </div>
                            <div class="flex justify-between gap-4 py-1">
                                <span class="text-slate-500">Tanggal Dibuat</span>
                                <span class="font-medium text-slate-900">{{ transaction.created_at || '-' }}</span>
                            </div>
                            <div class="flex justify-between gap-4 py-1">
                                <span class="text-slate-500">Tanggal Dibayar / Aktif</span>
                                <span class="font-medium text-slate-900">{{ transaction.paid_at || '-' }}</span>
                            </div>
                            <div class="flex justify-between gap-4 py-1">
                                <span class="text-slate-500">Periode Berlaku</span>
                                <span class="font-medium text-slate-900">
                                    <template v-if="transaction.period_starts_at || transaction.period_ends_at">
                                        {{ transaction.period_starts_at || '-' }} s.d. {{ transaction.period_ends_at || '-' }}
                                    </template>
                                    <template v-else>-</template>
                                </span>
                            </div>
                        </div>

                        <div class="rounded-xl bg-orange-50/60 border border-orange-200/80 p-4 space-y-2 text-xs sm:text-sm">
                            <div class="flex justify-between text-slate-600">
                                <span>Subtotal Paket</span>
                                <span class="font-medium text-slate-900">{{ formatRupiah(transaction.subtotal) }}</span>
                            </div>
                            <div class="flex justify-between text-slate-600">
                                <span>Biaya Admin</span>
                                <span class="font-medium text-slate-900">{{ formatRupiah(transaction.admin_fee) }}</span>
                            </div>
                            <div class="flex justify-between text-slate-600">
                                <span>Pajak ({{ transaction.tax_percent || 0 }}%)</span>
                                <span class="font-medium text-slate-900">{{ formatRupiah(transaction.tax_amount) }}</span>
                            </div>
                            <div class="pt-2 border-t border-orange-200/70 flex justify-between text-base font-bold text-slate-900">
                                <span>Total Tagihan</span>
                                <span class="text-orange-600">{{ formatRupiah(transaction.amount) }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right: Current Company Subscription State -->
                <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                    <div class="px-6 py-4 border-b border-slate-100 rounded-t-2xl flex items-center justify-between gap-2">
                        <h2 class="text-base font-bold text-slate-900">Status Langganan Perusahaan Saat Ini</h2>
                        <Badge v-if="companySummary" :variant="getSubscriptionPlanBadge(companySummary).variant" pill>
                            {{ getSubscriptionPlanBadge(companySummary).label }}
                        </Badge>
                    </div>

                    <div v-if="companySummary" class="p-6 space-y-4 text-xs sm:text-sm">
                        <div class="space-y-2.5">
                            <div class="flex justify-between py-1 border-b border-slate-100">
                                <span class="text-slate-500">Status Saat Ini</span>
                                <span class="font-bold" :class="companySummary.status === 'expired' ? 'text-rose-600' : 'text-slate-900'">
                                    {{ getEffectiveStatusText(companySummary.status) }}
                                </span>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-100">
                                <span class="text-slate-500">Paket Aktif</span>
                                <span class="font-semibold text-slate-900">{{ getSubscriptionPlanBadge(companySummary).label }}</span>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-100">
                                <span class="text-slate-500">Berlaku Hingga</span>
                                <span class="font-semibold text-slate-900">
                                    {{ companySummary.ends_at_formatted || 'Tanpa batas waktu' }}
                                    <span v-if="companySummary.days_remaining > 0" class="text-orange-600">({{ companySummary.days_remaining }} hari lagi)</span>
                                </span>
                            </div>
                            <div class="flex justify-between py-1 border-b border-slate-100">
                                <span class="text-slate-500">Kuota Karyawan</span>
                                <span class="font-semibold text-slate-900">
                                    {{ companySummary.usage?.employees ?? 0 }} / {{ companySummary.limits?.employees ?? '-' }} Akun
                                </span>
                            </div>
                            <div class="flex justify-between py-1">
                                <span class="text-slate-500">Cabang / Divisi / Jabatan / Shift</span>
                                <span class="font-semibold" :class="companySummary.status === 'expired' ? 'text-rose-600' : 'text-slate-900'">
                                    {{ formatOrganizationLimits(companySummary) }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </AppLayout>
</template>
