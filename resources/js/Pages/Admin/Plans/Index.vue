<script setup>
import { ref } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Modal from '@/Components/UI/Modal.vue';
import Input from '@/Components/UI/Input.vue';
import Button from '@/Components/UI/Button.vue';

const props = defineProps({
    plans: Array,
});

const editingPlan = ref(null);
const isEditModalOpen = ref(false);

const quotaFields = [
    { key: 'max_employees', label: 'Maks. Karyawan', defaultLimit: 30, unit: 'Akun' },
    { key: 'max_branches', label: 'Maks. Cabang', defaultLimit: 1, unit: 'Cabang' },
    { key: 'max_divisions', label: 'Maks. Divisi', defaultLimit: 2, unit: 'Divisi' },
    { key: 'max_positions', label: 'Maks. Jabatan', defaultLimit: 2, unit: 'Jabatan' },
    { key: 'max_shifts', label: 'Maks. Shift', defaultLimit: 1, unit: 'Shift' },
];

const unlimitedFlags = ref({
    max_employees: false,
    max_branches: false,
    max_divisions: false,
    max_positions: false,
    max_shifts: false,
});

const editForm = useForm({
    name: '',
    badge: '',
    description: '',
    price: 0,
    extra_employee_price: 0,
    max_employees: 30,
    max_branches: 1,
    max_divisions: 2,
    max_positions: 2,
    max_shifts: 1,
    is_active: true,
});

const openEditModal = (plan) => {
    editingPlan.value = plan;
    editForm.name = plan.name || '';
    editForm.badge = plan.badge || '';
    editForm.description = plan.description || '';
    editForm.price = plan.price ?? 0;
    editForm.extra_employee_price = plan.extra_employee_price ?? 0;
    quotaFields.forEach(({ key, defaultLimit }) => {
        const isUnlimited = plan[key] === null || plan[key] === undefined;
        unlimitedFlags.value[key] = isUnlimited;
        editForm[key] = isUnlimited ? defaultLimit : plan[key];
    });
    editForm.is_active = Boolean(plan.is_active);
    editForm.clearErrors();
    isEditModalOpen.value = true;
};

const handleUnlimitedToggle = (field) => {
    if (!unlimitedFlags.value[field.key]) {
        const parsed = Number(editForm[field.key]);
        if (!Number.isFinite(parsed) || parsed < 1) {
            editForm[field.key] = field.defaultLimit;
        }
    }
};

const closeEditModal = () => {
    isEditModalOpen.value = false;
    editingPlan.value = null;
};

const submitEdit = () => {
    if (!editingPlan.value) return;
    editForm.transform((data) => {
        const payload = { ...data };
        quotaFields.forEach(({ key, defaultLimit }) => {
            payload[key] = unlimitedFlags.value[key]
                ? null
                : Math.max(1, Number(data[key] || defaultLimit));
        });
        return payload;
    }).put(route('admin.plans.update', editingPlan.value.id), {
        preserveScroll: true,
        onSuccess: () => closeEditModal(),
    });
};

const formatRupiah = (val) => {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(val || 0);
};
</script>

<template>
    <Head title="Paket Langganan SaaS" />

    <AppLayout>
        <div class="space-y-6">
            <!-- Header Section -->
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Paket &amp; Tier Langganan SaaS</h1>
                    <p class="text-sm text-slate-500 mt-1">Konfigurasi batasan kuota karyawan, fitur platform, dan skema tarif berlangganan.</p>
                </div>
            </div>

            <!-- Plans Card Grid -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 max-w-5xl">
                <div
                    v-for="plan in plans"
                    :key="plan.id"
                    :class="[
                        plan.is_popular
                            ? 'border-orange-500 ring-2 ring-orange-500/20 shadow-md'
                            : 'border-slate-200/80 shadow-xs',
                        'bg-white rounded-2xl border p-6 flex flex-col justify-between relative transition-all duration-200'
                    ]"
                >
                    <div
                        v-if="plan.is_popular && plan.badge"
                        class="absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-0.5 bg-orange-600 text-white text-[11px] font-bold rounded-full uppercase tracking-wider shadow-sm"
                    >
                        {{ plan.badge }}
                    </div>

                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-400 uppercase tracking-wider">{{ plan.badge || plan.slug }}</span>
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">
                                Kuota: {{ plan.max_employees ?? 'Unlimited' }} Karyawan
                            </span>
                        </div>

                        <div class="flex items-center justify-between mt-2">
                            <h3 class="text-xl font-bold text-slate-900">{{ plan.name }}</h3>
                            <span class="text-xs text-slate-500">{{ plan.subscribers_count || 0 }} perusahaan</span>
                        </div>

                        <div class="mt-4 flex items-baseline gap-1">
                            <span class="text-3xl font-black text-slate-900">{{ formatRupiah(plan.price) }}</span>
                            <span class="text-xs text-slate-400">/ {{ plan.period }}</span>
                        </div>

                        <p v-if="plan.extra_employee_price > 0" class="text-xs text-slate-500 mt-1">
                            Extra karyawan: {{ formatRupiah(plan.extra_employee_price) }} / akun / bulan
                        </p>

                        <!-- Feature Checklist -->
                        <div class="mt-6 space-y-3 pt-6 border-t border-slate-100">
                            <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Fitur &amp; Kuota Termasuk:</p>
                            <ul class="space-y-2.5">
                                <li
                                    v-for="(feat, idx) in plan.features"
                                    :key="idx"
                                    class="flex items-start gap-2.5 text-xs text-slate-600"
                                >
                                    <svg class="w-4 h-4 text-emerald-500 shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7" />
                                    </svg>
                                    <span>{{ feat }}</span>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <div class="mt-8 pt-4 border-t border-slate-100">
                        <button
                            type="button"
                            @click="openEditModal(plan)"
                            class="w-full py-2.5 px-4 rounded-xl text-xs font-bold transition-all text-center"
                            :class="[
                                plan.is_popular
                                    ? 'bg-orange-600 hover:bg-orange-700 text-white shadow-sm'
                                    : 'bg-slate-100 hover:bg-slate-200 text-slate-800'
                            ]"
                        >
                            Konfigurasi Tarif &amp; Kuota
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Edit Plan Modal -->
        <Modal :show="isEditModalOpen" title="Konfigurasi Paket Langganan" @close="closeEditModal">
            <form @submit.prevent="submitEdit" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <Input label="Nama Paket" v-model="editForm.name" :error="editForm.errors.name" required />
                    <Input label="Badge Label" v-model="editForm.badge" :error="editForm.errors.badge" />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <Input label="Harga Dasar / Bulan" type="currency" v-model="editForm.price" :error="editForm.errors.price" required />
                    <Input label="Harga Extra Karyawan" type="currency" v-model="editForm.extra_employee_price" :error="editForm.errors.extra_employee_price" required />
                </div>

                <div class="space-y-2.5 pt-1">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-bold text-slate-700 uppercase tracking-wider">Batasan Kuota Fitur</label>
                        <span class="text-[11px] text-slate-400">Aktifkan Unlimited jika tanpa batas</span>
                    </div>

                    <div class="divide-y divide-slate-100 rounded-xl border border-slate-200/90 bg-slate-50/50">
                        <div
                            v-for="field in quotaFields"
                            :key="field.key"
                            class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2.5 px-3.5 py-2.5"
                        >
                            <span class="text-xs font-semibold text-slate-700">{{ field.label }}</span>

                            <div class="flex items-center justify-between sm:justify-end gap-3">
                                <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-medium text-slate-600 select-none">
                                    <input
                                        type="checkbox"
                                        v-model="unlimitedFlags[field.key]"
                                        @change="handleUnlimitedToggle(field)"
                                    />
                                    <span>Unlimited</span>
                                </label>

                                <div
                                    v-if="unlimitedFlags[field.key]"
                                    class="w-40 h-10 px-3 rounded-lg bg-orange-50 border border-orange-200/80 text-orange-700 text-xs font-semibold flex items-center justify-center"
                                >
                                    &infin; Unlimited
                                </div>
                                <div v-else class="w-40">
                                    <Input
                                        type="number"
                                        min="1"
                                        :suffix="field.unit"
                                        v-model="editForm[field.key]"
                                        :error="editForm.errors[field.key]"
                                        required
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
                    <Button variant="ghost" type="button" @click="closeEditModal">Batal</Button>
                    <Button variant="accent" type="submit" :loading="editForm.processing">
                        {{ editForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                    </Button>
                </div>
            </form>
        </Modal>
    </AppLayout>
</template>
