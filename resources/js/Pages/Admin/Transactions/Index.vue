<script setup>
import { ref } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Badge from '@/Components/UI/Badge.vue';
import DataTable from '@/Components/Table/DataTable.vue';
import TableEmpty from '@/Components/Table/TableEmpty.vue';
import { getTransactionPlanBadge } from '@/Utils/subscriptionBadges';

defineProps({
    transactions: {
        type: Array,
        default: () => [],
    },
});

const formatRupiah = (val) =>
    new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(val || 0);

const syncingTxId = ref(null);

const syncTransaction = (item) => {
    if (syncingTxId.value || !item?.xendit_invoice_id) return;
    syncingTxId.value = item.transaction_id;
    router.post(
        route('admin.transactions.sync', item.transaction_id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                syncingTxId.value = null;
            },
        }
    );
};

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
</script>

<template>
    <Head title="Transaksi & Tagihan SaaS" />

    <AppLayout>
        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Transaksi &amp; Tagihan Klien</h1>
                    <p class="text-sm text-slate-500 mt-1">Pantau seluruh invoice langganan, metode pembayaran gateway, dan status penerimaan dana.</p>
                </div>
            </div>

            <!-- Stats Overview -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-5">
                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Invoice Lunas</p>
                        <p class="text-2xl font-bold text-slate-900 mt-0.5">
                            {{ transactions.filter(t => t.status === 'paid').length }}
                        </p>
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Menunggu Pembayaran</p>
                        <p class="text-2xl font-bold text-slate-900 mt-0.5">
                            {{ transactions.filter(t => t.status === 'pending').length }}
                        </p>
                    </div>
                </div>

                <div class="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-xs flex items-center gap-4">
                    <div class="w-12 h-12 rounded-xl bg-orange-50 text-orange-600 flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-semibold text-slate-400 uppercase tracking-wider">Total Volume</p>
                        <p class="text-xl font-black text-slate-900 mt-0.5">
                            {{ formatRupiah(transactions.reduce((acc, curr) => acc + curr.amount, 0)) }}
                        </p>
                    </div>
                </div>
            </div>

            <!-- Table Card Header -->
            <div class="bg-white p-4 rounded-2xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900">Riwayat Tagihan &amp; Pembayaran</h2>
                    <p class="text-xs text-slate-500">Daftar transaksi langganan bulanan / tahunan perusahaan klien</p>
                </div>
            </div>

            <!-- Data Table -->
            <DataTable :headers="['No. Invoice', 'Perusahaan Klien', 'Paket Langganan', 'Nominal', 'Metode Bayar', 'Status', 'Tanggal', { label: 'Aksi', class: '!text-right' }]">
                <template v-if="transactions && transactions.length > 0">
                    <tr v-for="item in transactions" :key="item.id" class="hover:bg-slate-50/60 transition-colors">
                        <td class="px-5 py-4 whitespace-nowrap font-mono font-bold text-slate-900 text-xs">
                            #{{ item.id }}
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <p class="font-bold text-slate-900">{{ item.company_name }}</p>
                            <p class="text-xs text-slate-400">{{ item.company_email }}</p>
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap text-slate-700">
                            <Badge :variant="getTransactionPlanBadge(item).variant" pill>
                                {{ getTransactionPlanBadge(item).label }}
                            </Badge>
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap font-extrabold text-slate-900">
                            {{ formatRupiah(item.amount) }}
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap text-xs text-slate-600">
                            {{ item.payment_method }}
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <Badge :variant="getStatusBadge(item.status).variant" size="sm">
                                {{ getStatusBadge(item.status).label }}
                            </Badge>
                        </td>
                        <td class="px-5 py-4 text-xs text-slate-600 whitespace-nowrap font-medium">
                            {{ item.display_date || item.paid_at || item.created_at }}
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap text-right">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                <button
                                    v-if="item.status === 'pending' && item.xendit_invoice_id"
                                    type="button"
                                    :disabled="syncingTxId === item.transaction_id"
                                    @click="syncTransaction(item)"
                                    class="p-1.5 text-slate-500 hover:text-orange-600 hover:bg-orange-50 rounded-lg transition cursor-pointer disabled:opacity-50"
                                    title="Sync Status dari Xendit"
                                >
                                    <svg
                                        class="w-4 h-4"
                                        :class="{ 'animate-spin': syncingTxId === item.transaction_id }"
                                        fill="none"
                                        viewBox="0 0 24 24"
                                        stroke="currentColor"
                                    >
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                    </svg>
                                </button>
                                <Link
                                    :href="route('admin.transactions.show', item.transaction_id)"
                                    class="p-1.5 text-slate-500 hover:text-orange-600 hover:bg-orange-50 rounded-lg transition"
                                    title="Detail Transaksi"
                                >
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                </Link>
                            </div>
                        </td>
                    </tr>
                </template>
                <template v-else>
                    <TableEmpty
                        title="Belum ada transaksi"
                        message="Belum ada transaksi invoice tagihan yang diterbitkan."
                        :colspan="8"
                    />
                </template>
            </DataTable>
        </div>
    </AppLayout>
</template>
