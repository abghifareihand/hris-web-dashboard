<script setup>
import { computed, ref } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Input from '@/Components/UI/Input.vue';
import Button from '@/Components/UI/Button.vue';

const props = defineProps({
    settings: Object,
    paymentCatalog: {
        type: Array,
        default: () => [],
    },
});

const buildInitialCategories = () => {
    const initial = {};
    const current = props.settings.payment_categories || {};

    for (const cat of props.paymentCatalog) {
        const existing = current[cat.key];
        const defaultChannels = cat.channels.filter((c) => c.default).map((c) => c.code);
        const fallbackChannels = defaultChannels.length > 0
            ? defaultChannels
            : (cat.channels[0] ? [cat.channels[0].code] : []);

        initial[cat.key] = {
            enabled: existing ? Boolean(existing.enabled) : Boolean(cat.default_enabled),
            channels: existing && Array.isArray(existing.channels)
                ? [...existing.channels]
                : [...fallbackChannels],
        };
    }

    return initial;
};

const form = useForm({
    support_email: props.settings.support_email || '',
    support_phone: props.settings.support_phone || '',
    trial_days: props.settings.trial_days ?? 30,
    payment_admin_fee: props.settings.payment_admin_fee ?? 10000,
    payment_tax_percent: props.settings.payment_tax_percent ?? 0,
    payment_categories: buildInitialCategories(),
});

const categoryWarnings = ref({});

const activeCategoryCount = computed(() =>
    Object.values(form.payment_categories).filter((c) => c?.enabled).length
);

const totalActiveChannels = computed(() =>
    Object.values(form.payment_categories).reduce(
        (sum, cat) => (cat?.enabled ? sum + (cat.channels?.length || 0) : sum),
        0
    )
);

const isChannelSelected = (catKey, code) =>
    Boolean(form.payment_categories[catKey]?.channels?.includes(code));

const toggleCategory = (cat) => {
    categoryWarnings.value[cat.key] = '';
    const state = form.payment_categories[cat.key];
    if (!state) return;

    if (state.enabled) {
        if (activeCategoryCount.value <= 1) {
            categoryWarnings.value[cat.key] = 'Minimal 1 kategori pembayaran harus tetap aktif untuk invoice.';
            return;
        }
        state.enabled = false;
        return;
    }

    state.enabled = true;
    if (!Array.isArray(state.channels) || state.channels.length === 0) {
        const defaults = cat.channels.filter((c) => c.default).map((c) => c.code);
        state.channels = defaults.length > 0
            ? defaults
            : (cat.channels[0] ? [cat.channels[0].code] : []);
    }
};

const toggleChannel = (cat, code) => {
    categoryWarnings.value[cat.key] = '';
    const state = form.payment_categories[cat.key];
    if (!state || !state.enabled) return;

    const idx = state.channels.indexOf(code);
    if (idx >= 0) {
        if (state.channels.length <= 1) {
            categoryWarnings.value[cat.key] = `Minimal 1 metode pada kategori ${cat.label} harus aktif. Matikan kategori jika tidak digunakan.`;
            return;
        }
        state.channels.splice(idx, 1);
    } else {
        state.channels.push(code);
    }
};

const selectAllChannels = (cat) => {
    categoryWarnings.value[cat.key] = '';
    const state = form.payment_categories[cat.key];
    if (!state || !state.enabled) return;
    state.channels = cat.channels.map((c) => c.code);
};

const resetDefaultChannels = (cat) => {
    categoryWarnings.value[cat.key] = '';
    const state = form.payment_categories[cat.key];
    if (!state || !state.enabled) return;
    const defaults = cat.channels.filter((c) => c.default).map((c) => c.code);
    state.channels = defaults.length > 0
        ? defaults
        : (cat.channels[0] ? [cat.channels[0].code] : []);
};

const serverCategoryError = (catKey) =>
    form.errors[`payment_categories.${catKey}.channels`] || form.errors[`payment_categories.${catKey}`] || '';

const submit = () => {
    categoryWarnings.value = {};
    form.post(route('admin.settings.update'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Pengaturan Global Platform" />

    <AppLayout>
        <div class="space-y-6 w-full">
            <!-- Header Section -->
            <div>
                <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Pengaturan Platform SaaS</h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">Konfigurasi operasional global sistem {{ settings.app_name }}, kontak support, dan parameter pembayaran Xendit.</p>
            </div>

            <!-- Main Full-Width Form Settings -->
            <form @submit.prevent="submit" class="bg-white rounded-2xl border border-slate-200/80 shadow-xs w-full">
                        <div class="px-6 py-4 border-b border-slate-100 rounded-t-2xl">
                            <h2 class="text-base font-bold text-slate-900">Konfigurasi Dukungan &amp; Layanan</h2>
                        </div>

                        <div class="p-6 space-y-5">
                            <Input
                                label="Nama Aplikasi Platform"
                                :model-value="settings.app_name"
                                disabled
                                help="Dikonfigurasikan melalui environment platform."
                            />

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                <Input
                                    label="Email Layanan Dukungan (Support)"
                                    type="email"
                                    v-model="form.support_email"
                                    placeholder="support@absensigaji.com"
                                    :error="form.errors.support_email"
                                    required
                                />

                                <Input
                                    label="Hotline WhatsApp / Telepon CS"
                                    v-model="form.support_phone"
                                    placeholder="+62 812-3456-7890"
                                    :error="form.errors.support_phone"
                                    required
                                />
                            </div>

                            <Input
                                label="Durasi Masa Percobaan / Free Trial (Hari)"
                                type="number"
                                min="1"
                                max="90"
                                v-model="form.trial_days"
                                suffix="Hari"
                                :error="form.errors.trial_days"
                                required
                            />

                            <div class="pt-3 border-t border-slate-100">
                                <h3 class="text-base font-bold text-slate-900 mb-4">Konfigurasi Payment Gateway</h3>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                                    <Input
                                        label="Biaya Admin Pembayaran"
                                        type="currency"
                                        v-model="form.payment_admin_fee"
                                        help="Biaya tambahan per transaksi di tagihan aplikasi (default Rp 10.000)."
                                        :error="form.errors.payment_admin_fee"
                                        required
                                    />

                                    <Input
                                        label="Pajak Transaksi"
                                        type="number"
                                        min="0"
                                        max="100"
                                        step="0.5"
                                        v-model="form.payment_tax_percent"
                                        suffix="%"
                                        help="Isi 0 jika tidak mengenakan pajak tambahan."
                                        :error="form.errors.payment_tax_percent"
                                        required
                                    />
                                </div>

                                <!-- Payment Categories & Channels Selector -->
                                <div v-if="paymentCatalog.length > 0" class="mt-6 pt-5 border-t border-slate-100 space-y-4">
                                    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
                                        <div>
                                            <div class="flex flex-wrap items-center gap-2.5">
                                                <h4 class="text-base font-bold text-slate-900">Metode Pembayaran Aktif</h4>
                                                <span
                                                    class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium border"
                                                    :class="settings.xendit_configured
                                                        ? 'bg-emerald-50 text-emerald-700 border-emerald-200/80'
                                                        : 'bg-amber-50 text-amber-700 border-amber-200/80'"
                                                >
                                                    <span
                                                        class="w-1.5 h-1.5 rounded-full"
                                                        :class="settings.xendit_configured ? 'bg-emerald-500' : 'bg-amber-500'"
                                                    />
                                                    <span>Payment Gateway :</span>
                                                    <span class="font-bold">
                                                        {{ settings.xendit_configured ? 'Xendit Key Terkonfigurasi' : 'Xendit Key Belum Diatur' }}
                                                    </span>
                                                </span>
                                            </div>
                                            <p class="text-xs text-slate-500 mt-1">
                                                Aktifkan kategori yang diinginkan. Setiap kategori aktif wajib memiliki minimal 1 metode pembayaran.
                                            </p>
                                        </div>
                                        <div class="flex items-center gap-2.5 shrink-0">
                                            <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold bg-orange-50 text-orange-700 border border-orange-200/80">
                                                {{ totalActiveChannels }} Metode Aktif
                                            </span>
                                            <Link
                                                :href="route('admin.payment-tester.index')"
                                                class="text-xs font-semibold text-orange-600 hover:text-orange-700 whitespace-nowrap"
                                            >
                                                Uji Simulasi &rarr;
                                            </Link>
                                        </div>
                                    </div>

                                    <div v-if="form.errors.payment_categories" class="rounded-xl bg-red-50 border border-red-200 px-3.5 py-2.5 text-xs font-medium text-red-700">
                                        {{ form.errors.payment_categories }}
                                    </div>

                                    <div class="space-y-3">
                                        <div
                                            v-for="cat in paymentCatalog"
                                            :key="cat.key"
                                            class="rounded-xl border transition-colors"
                                            :class="form.payment_categories[cat.key]?.enabled
                                                ? 'border-orange-200 bg-orange-50/30'
                                                : 'border-slate-200 bg-slate-50/60'"
                                        >
                                            <div class="flex items-center justify-between gap-3 px-4 py-3">
                                                <div class="min-w-0">
                                                    <div class="flex items-center gap-2 flex-wrap">
                                                        <span class="text-sm font-semibold text-slate-900">{{ cat.label }}</span>
                                                        <span
                                                            v-if="form.payment_categories[cat.key]?.enabled"
                                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-orange-100 text-orange-700"
                                                        >
                                                            {{ form.payment_categories[cat.key].channels.length }} / {{ cat.channels.length }} aktif
                                                        </span>
                                                        <span
                                                            v-else
                                                            class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-slate-200/80 text-slate-600"
                                                        >
                                                            Nonaktif
                                                        </span>
                                                    </div>
                                                    <p class="text-xs text-slate-500 mt-0.5">{{ cat.description }}</p>
                                                </div>

                                                <button
                                                    type="button"
                                                    role="switch"
                                                    :aria-checked="form.payment_categories[cat.key]?.enabled"
                                                    @click="toggleCategory(cat)"
                                                    class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer rounded-full border-2 border-transparent transition-colors duration-200 focus:outline-none focus:ring-2 focus:ring-orange-500 focus:ring-offset-1"
                                                    :class="form.payment_categories[cat.key]?.enabled ? 'bg-orange-600' : 'bg-slate-300'"
                                                >
                                                    <span
                                                        class="pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow-sm ring-0 transition duration-200"
                                                        :class="form.payment_categories[cat.key]?.enabled ? 'translate-x-5' : 'translate-x-0'"
                                                    />
                                                </button>
                                            </div>

                                            <div
                                                v-if="form.payment_categories[cat.key]?.enabled"
                                                class="px-4 pb-3.5 pt-2.5 border-t border-orange-100/80 bg-white/80 rounded-b-xl space-y-2.5"
                                            >
                                                <div class="flex items-center justify-between gap-2 text-xs text-slate-500">
                                                    <span>Pilih channel pembayaran:</span>
                                                    <div v-if="cat.channels.length > 1" class="flex items-center gap-3">
                                                        <button
                                                            type="button"
                                                            @click="selectAllChannels(cat)"
                                                            class="font-semibold text-orange-600 hover:text-orange-700"
                                                        >
                                                            Pilih Semua
                                                        </button>
                                                        <button
                                                            type="button"
                                                            @click="resetDefaultChannels(cat)"
                                                            class="font-medium text-slate-500 hover:text-slate-700"
                                                        >
                                                            Reset Default
                                                        </button>
                                                    </div>
                                                </div>

                                                <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-5 gap-2.5">
                                                    <button
                                                        v-for="ch in cat.channels"
                                                        :key="ch.code"
                                                        type="button"
                                                        @click="toggleChannel(cat, ch.code)"
                                                        class="flex items-center gap-2.5 px-3.5 py-2.5 rounded-xl text-sm font-medium border transition-all text-left"
                                                        :class="isChannelSelected(cat.key, ch.code)
                                                            ? 'border-orange-500 bg-orange-50 text-orange-800 shadow-2xs'
                                                            : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 hover:bg-slate-50'"
                                                    >
                                                        <span
                                                            class="inline-flex items-center justify-center w-4 h-4 rounded shrink-0 border text-[11px] leading-none"
                                                            :class="isChannelSelected(cat.key, ch.code)
                                                                ? 'border-orange-600 bg-orange-600 text-white'
                                                                : 'border-slate-300 bg-white text-transparent'"
                                                        >
                                                            ✓
                                                        </span>
                                                        <span class="truncate">{{ ch.label }}</span>
                                                    </button>
                                                </div>

                                                <p
                                                    v-if="categoryWarnings[cat.key] || serverCategoryError(cat.key)"
                                                    class="text-xs font-medium text-red-600"
                                                >
                                                    {{ categoryWarnings[cat.key] || serverCategoryError(cat.key) }}
                                                </p>
                                            </div>
                                            <p
                                                v-else-if="categoryWarnings[cat.key] || serverCategoryError(cat.key)"
                                                class="px-4 pb-3 text-xs font-medium text-red-600"
                                            >
                                                {{ categoryWarnings[cat.key] || serverCategoryError(cat.key) }}
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="pt-4 border-t border-slate-100 flex justify-end">
                                <Button variant="accent" type="submit" :loading="form.processing">
                                    {{ form.processing ? 'Menyimpan...' : 'Simpan Pengaturan' }}
                                </Button>
                            </div>
                        </div>
                    </form>
        </div>
    </AppLayout>
</template>
