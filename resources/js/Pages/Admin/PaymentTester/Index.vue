<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Input from '@/Components/UI/Input.vue';
import Select from '@/Components/UI/Select.vue';
import Button from '@/Components/UI/Button.vue';
import Badge from '@/Components/UI/Badge.vue';
import Modal from '@/Components/UI/Modal.vue';
import DataTable from '@/Components/Table/DataTable.vue';
import TableEmpty from '@/Components/Table/TableEmpty.vue';

const props = defineProps({
    companies: {
        type: Array,
        default: () => [],
    },
    transactions: {
        type: Array,
        default: () => [],
    },
    pricing: {
        type: Object,
        default: () => ({
            base_price: 30000,
            extra_employee_price: 2000,
            admin_fee: 10000,
            tax_percent: 0,
        }),
    },
    xenditConfigured: {
        type: Boolean,
        default: false,
    },
    webhookUrl: {
        type: String,
        default: '',
    },
    canSimulateWebhook: {
        type: Boolean,
        default: false,
    },
    preview: {
        type: Object,
        default: null,
    },
});

const selectedTx = ref(props.preview?.transaction || null);
const xenditRaw = ref(props.preview?.xendit_raw || null);
const copiedText = ref('');
const txToDelete = ref(null);
const isDeleteModalOpen = ref(false);
const isDeleting = ref(false);

const isCheckoutModalOpen = ref(false);
const checkoutModalTx = ref(null);
const isIframeLoading = ref(true);
const iframeKey = ref(0);
const isSyncingModal = ref(false);

const companyOptions = computed(() =>
    props.companies.map((c) => ({
        value: c.id,
        label: `${c.name} (${c.subscription_label})`,
    }))
);

const form = useForm({
    company_id: props.companies[0]?.id ?? '',
    months: 1,
    extra_employees: 0,
});

const selectedCompany = computed(() =>
    props.companies.find((c) => Number(c.id) === Number(form.company_id)) || null
);

const quotePreview = computed(() => {
    const months = Math.max(0, Number(form.months || 0));
    const extra = Math.max(0, Number(form.extra_employees || 0));
    const extraMonths = months > 0 ? months : 1;

    const baseAmount = months > 0 ? props.pricing.base_price * months : 0;
    const extraAmount = props.pricing.extra_employee_price * extra * extraMonths;
    const subtotal = baseAmount + extraAmount;
    const adminFee = props.pricing.admin_fee || 0;
    const taxAmount = Math.round(subtotal * ((props.pricing.tax_percent || 0) / 100));
    const total = subtotal + adminFee + taxAmount;

    return { baseAmount, extraAmount, subtotal, adminFee, taxAmount, total };
});

const availableChannels = computed(() => {
    const raw = xenditRaw.value;
    if (!raw || typeof raw !== 'object') return [];

    const channels = [];
    if (Array.isArray(raw.available_banks)) {
        raw.available_banks.forEach((b) => {
            if (b?.bank_code) channels.push(`VA ${b.bank_code}`);
        });
    }
    if (Array.isArray(raw.available_qr_codes)) {
        raw.available_qr_codes.forEach((q) => {
            if (q?.qr_code_type) channels.push(q.qr_code_type);
        });
    }
    if (Array.isArray(raw.available_ewallets)) {
        raw.available_ewallets.forEach((e) => {
            if (e?.ewallet_type) channels.push(e.ewallet_type);
        });
    }
    if (Array.isArray(raw.available_retail_outlets)) {
        raw.available_retail_outlets.forEach((r) => {
            if (r?.retail_outlet_name) channels.push(r.retail_outlet_name);
        });
    }

    return [...new Set(channels)];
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
            return { label: status || 'Gagal', variant: 'danger' };
    }
};

const submitCreate = () => {
    form.post(route('admin.payment-tester.invoices.create'), {
        preserveScroll: true,
        onSuccess: (page) => {
            if (page.props.preview) {
                selectedTx.value = page.props.preview.transaction;
                xenditRaw.value = page.props.preview.xendit_raw;
            }
        },
    });
};

const inspectRow = (tx) => {
    selectedTx.value = tx;
    xenditRaw.value = tx.webhook_payload || null;
};

const syncTransaction = (tx) => {
    if (isCheckoutModalOpen.value && checkoutModalTx.value?.id === tx.id) {
        isSyncingModal.value = true;
    }

    router.post(
        route('admin.payment-tester.invoices.sync', tx.id),
        {},
        {
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.props.preview) {
                    selectedTx.value = page.props.preview.transaction;
                    xenditRaw.value = page.props.preview.xendit_raw;
                    if (checkoutModalTx.value?.id === tx.id) {
                        checkoutModalTx.value = page.props.preview.transaction;
                    }
                }
            },
            onFinish: () => {
                isSyncingModal.value = false;
            },
        }
    );
};

const openCheckoutModal = (tx) => {
    if (!tx?.checkout_url) return;
    checkoutModalTx.value = tx;
    isIframeLoading.value = true;
    iframeKey.value += 1;
    isCheckoutModalOpen.value = true;
    document.body.style.overflow = 'hidden';
};

const closeCheckoutModal = () => {
    const closingTx = checkoutModalTx.value;
    const wasSyncing = isSyncingModal.value;
    isCheckoutModalOpen.value = false;
    isIframeLoading.value = false;
    document.body.style.overflow = '';

    if (!wasSyncing && closingTx?.status === 'pending' && closingTx?.xendit_invoice_id) {
        syncTransaction(closingTx);
    }
};

const reloadCheckoutIframe = () => {
    isIframeLoading.value = true;
    iframeKey.value += 1;
};

const handleIframeLoad = () => {
    isIframeLoading.value = false;
};

const isAllowedMessageOrigin = (origin) => {
    if (origin === window.location.origin) return true;
    try {
        const msgUrl = new URL(origin);
        const curUrl = new URL(window.location.origin);
        const loopbackHosts = ['localhost', '127.0.0.1'];
        return (
            loopbackHosts.includes(msgUrl.hostname) &&
            loopbackHosts.includes(curUrl.hostname) &&
            msgUrl.port === curUrl.port
        );
    } catch {
        return false;
    }
};

const handleWindowMessage = (event) => {
    if (!isAllowedMessageOrigin(event.origin)) return;
    if (event.data?.type !== 'xendit-payment-status') return;

    if (checkoutModalTx.value && checkoutModalTx.value.status === 'pending') {
        syncTransaction(checkoutModalTx.value);
    }

    if (event.data?.action === 'close') {
        isCheckoutModalOpen.value = false;
        isIframeLoading.value = false;
        document.body.style.overflow = '';
    }
};

const handleKeydown = (e) => {
    if (e.key === 'Escape' && isCheckoutModalOpen.value) {
        closeCheckoutModal();
    }
};

onMounted(() => {
    document.addEventListener('keydown', handleKeydown);
    window.addEventListener('message', handleWindowMessage);
});
onUnmounted(() => {
    document.removeEventListener('keydown', handleKeydown);
    window.removeEventListener('message', handleWindowMessage);
    document.body.style.overflow = '';
});

const simulatePaid = (tx) => {
    router.post(
        route('admin.payment-tester.invoices.simulate-paid', tx.id),
        {},
        {
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.props.preview) {
                    selectedTx.value = page.props.preview.transaction;
                    xenditRaw.value = page.props.preview.xendit_raw;
                }
            },
        }
    );
};

const expireTransaction = (tx) => {
    router.post(
        route('admin.payment-tester.invoices.expire', tx.id),
        {},
        {
            preserveScroll: true,
            onSuccess: (page) => {
                if (page.props.preview) {
                    selectedTx.value = page.props.preview.transaction;
                    xenditRaw.value = page.props.preview.xendit_raw;
                }
            },
        }
    );
};

const copyValue = async (text, key) => {
    if (!text) return;
    try {
        await navigator.clipboard.writeText(text);
        copiedText.value = key;
        setTimeout(() => {
            copiedText.value = '';
        }, 1800);
    } catch {}
};

const confirmDelete = (tx) => {
    txToDelete.value = tx;
    isDeleteModalOpen.value = true;
};

const closeDeleteModal = () => {
    if (isDeleting.value) return;
    isDeleteModalOpen.value = false;
    txToDelete.value = null;
};

const executeDelete = () => {
    if (!txToDelete.value || isDeleting.value) return;
    const deletedId = txToDelete.value.id;
    isDeleting.value = true;

    router.delete(route('admin.payment-tester.invoices.destroy', deletedId), {
        preserveScroll: true,
        onSuccess: (page) => {
            if (selectedTx.value?.id === deletedId) {
                selectedTx.value = page.props.preview?.transaction || null;
                xenditRaw.value = page.props.preview?.xendit_raw || null;
            }
            isDeleteModalOpen.value = false;
            txToDelete.value = null;
        },
        onFinish: () => {
            isDeleting.value = false;
        },
    });
};
</script>

<template>
    <Head title="Simulasi Xendit Invoice" />

    <AppLayout>
        <div class="space-y-6 w-full">
            <!-- Header -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Simulasi &amp; Testing Xendit Invoice</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">
                        Uji pembuatan invoice asli ke Xendit, buka halaman checkout Xendit, dan pantau aktivasi paket tenant.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <Badge :variant="xenditConfigured ? 'success' : 'warning'" size="sm">
                        {{ xenditConfigured ? 'Xendit Key Terkonfigurasi' : 'Key Xendit Belum Lengkap di .env' }}
                    </Badge>
                </div>
            </div>

            <!-- Webhook URL Info Banner -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold text-slate-700">Endpoint Webhook Callback (Xendit Invoices)</p>
                    <p class="text-xs text-slate-500 font-mono truncate mt-0.5">{{ webhookUrl }}</p>
                </div>
                <Button variant="white" size="sm" @click="copyValue(webhookUrl, 'webhook')">
                    {{ copiedText === 'webhook' ? 'Tersalin ✓' : 'Salin Path' }}
                </Button>
            </div>

            <!-- Top 2-Column Grid -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
                <!-- Left: Create Dummy Invoice Form -->
                <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                    <div class="px-6 py-4 border-b border-slate-100 rounded-t-2xl">
                        <h2 class="text-base font-bold text-slate-900">Buat Dummy Invoice Xendit</h2>
                    </div>

                    <form @submit.prevent="submitCreate" class="p-6 space-y-5">
                        <Select
                            label="Pilih Perusahaan Tenant"
                            v-model="form.company_id"
                            :options="companyOptions"
                            placeholder="Pilih perusahaan"
                            :error="form.errors.company_id"
                            required
                        />

                        <div v-if="selectedCompany" class="px-3.5 py-2.5 rounded-xl bg-orange-50/70 border border-orange-200/70 text-xs flex items-center justify-between gap-2">
                            <span class="text-orange-900 font-medium">Status Saat Ini:</span>
                            <span class="font-bold text-orange-700">
                                {{ selectedCompany.subscription_label }}
                                <span v-if="selectedCompany.ends_at" class="font-normal text-orange-600">(s.d. {{ selectedCompany.ends_at }})</span>
                            </span>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <Input
                                label="Jumlah Bulan"
                                type="number"
                                min="0"
                                max="36"
                                v-model="form.months"
                                suffix="Bulan"
                                :error="form.errors.months"
                                required
                            />
                            <Input
                                label="Extra Karyawan"
                                type="number"
                                min="0"
                                max="5000"
                                v-model="form.extra_employees"
                                suffix="Akun"
                                :error="form.errors.extra_employees"
                                required
                            />
                        </div>

                        <!-- Live Breakdown -->
                        <div class="rounded-xl bg-slate-50 border border-slate-200/70 p-4 space-y-2 text-xs">
                            <div class="flex justify-between text-slate-600">
                                <span>Paket Premium ({{ form.months || 0 }} bln)</span>
                                <span class="font-medium text-slate-900">{{ formatRupiah(quotePreview.baseAmount) }}</span>
                            </div>
                            <div class="flex justify-between text-slate-600">
                                <span>Extra Karyawan ({{ form.extra_employees || 0 }} akun)</span>
                                <span class="font-medium text-slate-900">{{ formatRupiah(quotePreview.extraAmount) }}</span>
                            </div>
                            <div class="flex justify-between text-slate-600">
                                <span>Biaya Admin</span>
                                <span class="font-medium text-slate-900">{{ formatRupiah(quotePreview.adminFee) }}</span>
                            </div>
                            <div class="flex justify-between text-slate-600">
                                <span>Pajak ({{ pricing.tax_percent }}%)</span>
                                <span class="font-medium text-slate-900">{{ formatRupiah(quotePreview.taxAmount) }}</span>
                            </div>
                            <div class="pt-2 border-t border-slate-200 flex justify-between text-sm font-bold text-slate-900">
                                <span>Total Tagihan Xendit</span>
                                <span class="text-orange-600">{{ formatRupiah(quotePreview.total) }}</span>
                            </div>
                        </div>

                        <Button
                            variant="accent"
                            type="submit"
                            class="w-full"
                            :loading="form.processing"
                            :disabled="!form.company_id"
                        >
                            {{ form.processing ? 'Menghubungi Xendit...' : 'Buat &amp; Generate Link Xendit' }}
                        </Button>
                    </form>
                </div>

                <!-- Right: Real Xendit Invoice Result -->
                <div class="lg:col-span-7 bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                    <div class="px-6 py-4 border-b border-slate-100 rounded-t-2xl flex items-center justify-between gap-3">
                        <h2 class="text-base font-bold text-slate-900">Hasil Checkout Asli Xendit</h2>
                        <Badge v-if="selectedTx" :variant="getStatusBadge(selectedTx.status).variant" size="sm">
                            {{ getStatusBadge(selectedTx.status).label }}
                        </Badge>
                    </div>

                    <div v-if="selectedTx" class="p-6 space-y-5">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <p class="text-slate-400 font-semibold uppercase tracking-wider text-[10px]">No. Invoice &amp; External ID</p>
                                <p class="font-bold text-slate-900 mt-1">{{ selectedTx.invoice_number }}</p>
                                <p class="font-mono text-[11px] text-slate-500 mt-0.5 break-all">{{ selectedTx.external_id }}</p>
                            </div>
                            <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/70">
                                <p class="text-slate-400 font-semibold uppercase tracking-wider text-[10px]">Xendit Invoice ID &amp; Total</p>
                                <p class="font-bold text-orange-600 text-sm mt-1">{{ formatRupiah(selectedTx.total_amount) }}</p>
                                <p class="font-mono text-[11px] text-slate-500 mt-0.5 break-all">{{ selectedTx.xendit_invoice_id || '-' }}</p>
                            </div>
                        </div>

                        <!-- Checkout URL Box -->
                        <div class="p-4 rounded-xl bg-orange-50/70 border border-orange-200 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-orange-950">Xendit Hosted Checkout URL (Asli)</span>
                                <span v-if="selectedTx.expires_at" class="text-[11px] text-orange-700">
                                    Berlaku s.d. {{ selectedTx.expires_at }}
                                </span>
                            </div>

                            <div class="flex items-center gap-2">
                                <input
                                    type="text"
                                    readonly
                                    :value="selectedTx.checkout_url || '-'"
                                    class="input !text-xs font-mono"
                                />
                                <Button
                                    v-if="selectedTx.checkout_url"
                                    variant="white"
                                    size="sm"
                                    @click="copyValue(selectedTx.checkout_url, 'url')"
                                    class="shrink-0"
                                >
                                    {{ copiedText === 'url' ? 'Tersalin ✓' : 'Salin' }}
                                </Button>
                            </div>

                            <div class="flex flex-wrap items-center gap-2.5 pt-1">
                                <Button
                                    v-if="selectedTx.checkout_url"
                                    variant="accent"
                                    size="sm"
                                    type="button"
                                    @click="openCheckoutModal(selectedTx)"
                                >
                                    Preview Checkout Mobile
                                </Button>

                                <a
                                    v-if="selectedTx.checkout_url"
                                    :href="selectedTx.checkout_url"
                                    target="_blank"
                                    rel="noopener"
                                    class="btn btn-white btn-sm"
                                >
                                    Tab Baru ↗
                                </a>

                                <Button
                                    v-if="selectedTx.xendit_invoice_id && selectedTx.status === 'pending'"
                                    variant="white"
                                    size="sm"
                                    @click="syncTransaction(selectedTx)"
                                >
                                    Sync Status Xendit
                                </Button>

                                <Button
                                    v-if="canSimulateWebhook && selectedTx.status === 'pending'"
                                    variant="secondary"
                                    size="sm"
                                    @click="simulatePaid(selectedTx)"
                                >
                                    Simulasi PAID (Lokal)
                                </Button>

                                <Button
                                    v-if="selectedTx.status === 'pending'"
                                    variant="danger"
                                    size="sm"
                                    @click="expireTransaction(selectedTx)"
                                >
                                    Batalkan
                                </Button>
                            </div>
                        </div>

                        <!-- Available Payment Channels Returned by Xendit -->
                        <div v-if="availableChannels.length > 0">
                            <p class="text-xs font-semibold text-slate-700 mb-2">Channel Pembayaran Aktif dari Xendit API:</p>
                            <div class="flex flex-wrap gap-1.5">
                                <span
                                    v-for="ch in availableChannels"
                                    :key="ch"
                                    class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-slate-100 text-slate-700 border border-slate-200"
                                >
                                    {{ ch }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div v-else class="p-10 text-center text-sm text-slate-500">
                        Belum ada invoice yang diuji. Silakan pilih perusahaan di sebelah kiri lalu klik <strong>Buat &amp; Generate Link Xendit</strong>.
                    </div>
                </div>
            </div>

            <!-- Recent Invoices History -->
            <DataTable :headers="['No. Invoice', 'Perusahaan', 'Keterangan', 'Total', 'Status', 'Dibuat', { label: 'Aksi', class: 'text-right' }]">
                <template v-if="transactions.length > 0">
                    <tr v-for="tx in transactions" :key="tx.id" class="hover:bg-slate-50/60 transition-colors">
                        <td class="px-5 py-4 whitespace-nowrap font-mono font-bold text-slate-900 text-xs">
                            {{ tx.invoice_number }}
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <p class="font-semibold text-slate-900">{{ tx.company_name }}</p>
                            <p class="text-xs text-slate-400">{{ tx.company_email }}</p>
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap text-xs text-slate-600">
                            {{ tx.description }} ({{ tx.months }} bln, +{{ tx.extra_employees }} akun)
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap font-bold text-slate-900">
                            {{ formatRupiah(tx.total_amount) }}
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap">
                            <Badge :variant="getStatusBadge(tx.status).variant" size="sm">
                                {{ getStatusBadge(tx.status).label }}
                            </Badge>
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap text-xs text-slate-500">
                            {{ tx.created_at }}
                        </td>
                        <td class="px-5 py-4 whitespace-nowrap text-right">
                            <div class="inline-flex items-center gap-3">
                                <button
                                    type="button"
                                    @click="inspectRow(tx)"
                                    class="text-xs font-semibold text-orange-600 hover:text-orange-700 cursor-pointer"
                                >
                                    Lihat
                                </button>
                                <button
                                    v-if="tx.checkout_url && tx.status === 'pending'"
                                    type="button"
                                    @click="openCheckoutModal(tx)"
                                    class="text-xs font-semibold text-slate-700 hover:text-orange-600 cursor-pointer"
                                >
                                    Bayar
                                </button>
                                <button
                                    type="button"
                                    @click="confirmDelete(tx)"
                                    class="text-xs font-semibold text-rose-600 hover:text-rose-700 cursor-pointer"
                                >
                                    Hapus
                                </button>
                            </div>
                        </td>
                    </tr>
                </template>
                <template v-else>
                    <TableEmpty
                        title="Belum ada transaksi pengujian"
                        message="Buat dummy invoice Xendit pertama Anda menggunakan form di atas."
                        :colspan="7"
                    />
                </template>
            </DataTable>
        </div>

        <!-- Delete Confirmation Modal -->
        <Modal :show="isDeleteModalOpen" title="Hapus Invoice Pengujian" @close="closeDeleteModal">
            <div class="space-y-4">
                <p class="text-sm text-slate-600">
                    Apakah Anda yakin ingin menghapus riwayat invoice
                    <strong class="font-mono text-slate-900">{{ txToDelete?.invoice_number }}</strong>
                    milik <strong class="text-slate-900">{{ txToDelete?.company_name }}</strong>?
                </p>
                <p v-if="txToDelete?.status === 'pending'" class="text-xs text-amber-700 bg-amber-50 border border-amber-200 rounded-xl p-3">
                    Invoice ini masih berstatus Menunggu Pembayaran dan akan otomatis dibatalkan di Xendit sebelum dihapus.
                </p>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <Button variant="ghost" type="button" :disabled="isDeleting" @click="closeDeleteModal">
                        Batal
                    </Button>
                    <Button variant="danger" type="button" :loading="isDeleting" @click="executeDelete">
                        {{ isDeleting ? 'Menghapus...' : 'Ya, Hapus Invoice' }}
                    </Button>
                </div>
            </div>
        </Modal>

        <!-- Mobile Phone Checkout Frame Modal -->
        <teleport to="body">
            <transition
                enter-active-class="transition-opacity duration-200 ease-out"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition-opacity duration-150 ease-in"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div
                    v-if="isCheckoutModalOpen && checkoutModalTx"
                    @click.self="closeCheckoutModal"
                    class="fixed inset-0 z-50 bg-slate-950/70 backdrop-blur-xs flex items-center justify-center p-3 sm:p-6 overflow-y-auto"
                >
                    <div class="flex flex-col items-center gap-3 w-full max-w-[400px] my-auto">
                        <!-- Top Bar Controls -->
                        <div class="w-full flex items-center justify-between gap-2 px-1 text-white">
                            <div class="min-w-0">
                                <p class="text-xs font-bold tracking-wide truncate">{{ checkoutModalTx.invoice_number }}</p>
                                <p class="text-[11px] text-slate-300">
                                    {{ formatRupiah(checkoutModalTx.total_amount) }}
                                    <span class="mx-1">&bull;</span>
                                    <span>{{ getStatusBadge(checkoutModalTx.status).label }}</span>
                                </p>
                            </div>
                            <div class="flex items-center gap-1.5 shrink-0">
                                <button
                                    v-if="checkoutModalTx.status === 'pending'"
                                    type="button"
                                    :disabled="isSyncingModal"
                                    @click="syncTransaction(checkoutModalTx)"
                                    class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold bg-white/15 hover:bg-white/25 text-white border border-white/15 transition-colors cursor-pointer disabled:opacity-60"
                                >
                                    {{ isSyncingModal ? 'Sync...' : 'Sync Status' }}
                                </button>
                                <button
                                    type="button"
                                    @click="closeCheckoutModal"
                                    class="w-8 h-8 rounded-lg bg-white/15 hover:bg-white/25 text-white flex items-center justify-center transition-colors cursor-pointer"
                                    title="Tutup Preview"
                                >
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <!-- Smartphone Frame (iPhone Pro Style) -->
                        <div class="w-full rounded-[44px] bg-gradient-to-b from-slate-800 via-slate-900 to-slate-950 p-[11px] shadow-2xl border border-slate-700/80 ring-1 ring-white/15">
                            <div class="w-full h-[76vh] max-h-[720px] min-h-[520px] rounded-[34px] bg-white overflow-hidden flex flex-col">
                                <!-- iOS Status Bar + Dynamic Island -->
                                <div class="px-6 pt-2.5 pb-2 flex items-center justify-between bg-white shrink-0 select-none">
                                    <span class="text-[11px] font-bold text-slate-900 w-10">9:41</span>
                                    <div class="w-24 h-5 bg-slate-950 rounded-full flex items-center justify-end px-2">
                                        <span class="w-2 h-2 rounded-full bg-slate-800 border border-slate-700/80"></span>
                                    </div>
                                    <div class="flex items-center gap-1 w-10 justify-end text-slate-900">
                                        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="currentColor">
                                            <path d="M2 18h2v-4H2v4zm5 0h2v-7H7v7zm5 0h2V8h-2v10zm5 0h2V4h-2v14z" />
                                        </svg>
                                        <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <rect x="2" y="7" width="17" height="10" rx="2" />
                                            <path d="M6 10h9v4H6z" fill="currentColor" stroke="none" />
                                            <path d="M21 10v4" stroke-linecap="round" />
                                        </svg>
                                    </div>
                                </div>

                                <!-- In-App Browser Address Bar -->
                                <div class="px-3 py-1.5 bg-slate-50 border-y border-slate-200/80 flex items-center justify-between gap-2 shrink-0">
                                    <div class="flex items-center gap-1.5 min-w-0 text-[11px] text-slate-500">
                                        <svg class="w-3 h-3 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                        </svg>
                                        <span class="truncate font-mono">{{ checkoutModalTx.checkout_url }}</span>
                                    </div>
                                    <div class="flex items-center gap-1 shrink-0">
                                        <button
                                            type="button"
                                            @click="reloadCheckoutIframe"
                                            class="p-1 rounded hover:bg-slate-200/70 text-slate-500 hover:text-slate-800 cursor-pointer"
                                            title="Muat Ulang"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                            </svg>
                                        </button>
                                        <a
                                            :href="checkoutModalTx.checkout_url"
                                            target="_blank"
                                            rel="noopener"
                                            class="p-1 rounded hover:bg-slate-200/70 text-slate-500 hover:text-slate-800"
                                            title="Buka di Tab Baru"
                                        >
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                                            </svg>
                                        </a>
                                    </div>
                                </div>

                                <!-- Xendit Checkout WebView Container -->
                                <div class="relative flex-1 bg-white overflow-hidden">
                                    <div
                                        v-if="isIframeLoading"
                                        class="absolute inset-0 z-10 bg-white flex flex-col items-center justify-center gap-3 p-6 text-center"
                                    >
                                        <div class="w-8 h-8 rounded-full border-3 border-orange-200 border-t-orange-600 animate-spin"></div>
                                        <p class="text-xs font-medium text-slate-500">Memuat halaman pembayaran Xendit...</p>
                                    </div>

                                    <iframe
                                        :key="iframeKey"
                                        :src="checkoutModalTx.checkout_url"
                                        @load="handleIframeLoad"
                                        sandbox="allow-scripts allow-same-origin allow-forms allow-popups allow-modals allow-popups-to-escape-sandbox"
                                        title="Preview Checkout Xendit Mobile"
                                        class="w-full h-full border-0 bg-white"
                                        allow="payment; clipboard-write"
                                    />
                                </div>

                                <!-- Home Indicator Bar -->
                                <div class="bg-white py-2 flex justify-center border-t border-slate-100 shrink-0">
                                    <span class="w-28 h-1 rounded-full bg-slate-900/20"></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </transition>
        </teleport>
    </AppLayout>
</template>
