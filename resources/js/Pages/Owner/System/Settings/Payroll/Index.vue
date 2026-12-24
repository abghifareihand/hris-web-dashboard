<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Button from '@/Components/UI/Button.vue';
import Input from '@/Components/UI/Input.vue';

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    setting: Object,
});

const form = useForm({
    default_payroll_cycle: props.setting?.default_payroll_cycle || 'monthly',
    monthly_working_days: props.setting?.monthly_working_days ?? 25,
    weekly_working_days: props.setting?.weekly_working_days ?? 6,
    is_late_penalty_active: props.setting?.is_late_penalty_active ?? true,
    late_penalty_target: props.setting?.late_penalty_target || 'salary_deduction',
    is_half_day_enabled: props.setting?.is_half_day_enabled ?? false,
    half_day_threshold_percent: props.setting?.half_day_threshold_percent ?? 50,
    half_day_allowance_mode: props.setting?.half_day_allowance_mode || 'half',
    notes: props.setting?.notes || '',
});

const halfDayAllowanceOptions = [
    {
        value: 'half',
        title: 'Dibayar 50% (Proporsional)',
        badge: 'Standar HRIS',
        desc: 'Tunjangan harian (uang makan/transport) pada hari kerja 1/2 hari dibayarkan setengahnya.',
    },
    {
        value: 'zero',
        title: 'Hangus (0%)',
        badge: 'Ketat',
        desc: 'Karyawan tidak menerima tunjangan harian apabila hanya bekerja 1/2 hari.',
    },
    {
        value: 'full',
        title: 'Tetap Utuh (100%)',
        badge: 'Fleksibel',
        desc: 'Tunjangan harian tetap diberikan penuh walaupun hanya masuk 1/2 hari.',
    },
];

const lateTargetOptions = [
    {
        value: 'salary_deduction',
        title: 'Potong Total Slip Gaji (Mengikuti Tarif Karyawan)',
        badge: 'Standar Data Karyawan',
        desc: 'Telat masuk maupun pulang lebih cepat dihitung menggunakan Nominal Flat atau Proporsional per jam di Data Karyawan, lalu memotong total slip gaji (maks. hak upah hari tsb).',
    },
    {
        value: 'daily_allowance',
        title: 'Potong Tunjangan Harian (Uang Makan / Transport)',
        badge: 'Alternatif',
        desc: 'Telat masuk maupun pulang lebih cepat tetap dihitung menggunakan Nominal Flat atau Proporsional per jam di Data Karyawan, tetapi pemotongannya dibatasi maksimal sebesar Tunjangan Harian pada hari pelanggaran (gaji pokok tetap aman).',
    },
];

const cycleOptions = [
    {
        value: 'monthly',
        title: 'Bulanan',
        desc: 'Gaji tetap per bulan. Pemotongan absen dihitung proporsional berbasis hari kerja efektif.',
    },
    {
        value: 'weekly',
        title: 'Mingguan',
        desc: 'Upah mingguan (standar 6 hari kerja). Pembayaran dilakukan rutin setiap pekan.',
    },
    {
        value: 'daily',
        title: 'Harian',
        desc: 'Murni upah harian (Hari Masuk × Upah/Hari). Tanpa gaji pokok bulanan, tidak masuk tidak dibayar.',
    },
];

const submit = () => {
    form.post(route('owner.finance.payrolls.settings.store'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Pengaturan Kebijakan Penggajian" />

    <div class="w-full space-y-6">
        <!-- Page Header -->
        <div>
            <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Pengaturan Penggajian</h1>
            <p class="text-xs sm:text-sm text-slate-500 mt-1">
                Kelola kebijakan siklus penggajian perusahaan (Bulanan, Mingguan, Harian) dan pembagi hari kerja untuk pemotongan ketidakhadiran.
            </p>
        </div>

        <!-- Read-only Banner for View-Only Users -->
        <div
            v-if="!$can('company_settings', 'edit')"
            class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 flex items-start gap-3 shadow-xs"
        >
            <svg class="w-5 h-5 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
            </svg>
            <div>
                <p class="text-sm font-semibold text-amber-900">Mode Pratinjau (Hanya Lihat)</p>
                <p class="text-xs text-amber-700 mt-0.5">
                    Anda hanya memiliki hak akses untuk melihat konfigurasi penggajian ini. Hubungi pemilik akun (owner) atau administrator untuk melakukan perubahan data.
                </p>
            </div>
        </div>

        <form @submit.prevent="submit" class="space-y-6">
            <!-- 1. Pilihan Periode Penggajian Default -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-6 space-y-5">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Siklus Periode Penggajian Default</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Pilih standar periode pembayaran upah yang umum diterapkan di perusahaan. Anda tetap dapat mengatur periode per karyawan di data pegawai.
                    </p>
                </div>

                <!-- 3 Card Radio Options (Sama persis dengan gaya Mode Kamera Presensi) -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div
                        v-for="opt in cycleOptions"
                        :key="opt.value"
                        @click="$can('company_settings', 'edit') && (form.default_payroll_cycle = opt.value)"
                        class="relative p-4 rounded-xl border text-left transition-all duration-150 flex flex-col justify-between select-none"
                        :class="[
                            form.default_payroll_cycle === opt.value
                                ? 'border-emerald-500 bg-emerald-50/40 ring-2 ring-emerald-500/20 shadow-xs'
                                : 'border-slate-200 bg-white',
                            $can('company_settings', 'edit') ? 'cursor-pointer hover:border-slate-300 hover:bg-slate-50/50' : 'cursor-default opacity-85'
                        ]"
                    >
                        <div class="space-y-2">
                            <div class="flex items-center justify-between">
                                <div
                                    class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0"
                                    :class="form.default_payroll_cycle === opt.value ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-500'"
                                >
                                    <!-- Monthly Icon (Calendar) -->
                                    <svg v-if="opt.value === 'monthly'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                                    </svg>
                                    <!-- Weekly Icon (Clock) -->
                                    <svg v-else-if="opt.value === 'weekly'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
                                    </svg>
                                    <!-- Daily Icon (Sun) -->
                                    <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z" />
                                    </svg>
                                </div>
                                <span
                                    class="w-4 h-4 rounded-full border flex items-center justify-center shrink-0"
                                    :class="form.default_payroll_cycle === opt.value ? 'border-emerald-600 bg-emerald-600' : 'border-slate-300'"
                                >
                                    <span v-if="form.default_payroll_cycle === opt.value" class="w-1.5 h-1.5 rounded-full bg-white"></span>
                                </span>
                            </div>
                            <div class="text-sm font-bold text-slate-800 leading-snug">{{ opt.title }}</div>
                            <div class="text-xs text-slate-500 leading-normal">{{ opt.desc }}</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 2. Parameter Hari Kerja & Perhitungan Ketidakhadiran -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-6 space-y-6">
                <div>
                    <h2 class="text-base font-bold text-slate-900">Dasar Pembagi Hari Kerja</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Menentukan rumus pembagi nominal upah harian saat karyawan tidak hadir (Alpha) tanpa surat cuti resmi.
                    </p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <!-- Hari Kerja Bulanan -->
                    <div class="space-y-1.5">
                        <label class="block text-sm font-semibold text-slate-700">
                            Standar Hari Kerja Periode Bulanan
                        </label>
                        <Input
                            v-model="form.monthly_working_days"
                            type="number"
                            min="1"
                            max="31"
                            suffix="Hari Kerja"
                            placeholder="Contoh: 25"
                            :disabled="!$can('company_settings', 'edit')"
                            :error="form.errors.monthly_working_days"
                        />
                        <p class="text-xs text-slate-500">
                            Dasar pembagi gaji bulanan untuk potongan absen 1 hari: <span class="font-mono font-medium text-slate-700">Gaji Pokok / {{ form.monthly_working_days || 25 }} hari</span>.
                        </p>
                    </div>

                    <!-- Hari Kerja Mingguan -->
                    <div class="space-y-1.5">
                        <label class="block text-sm font-semibold text-slate-700">
                            Standar Hari Kerja Periode Mingguan
                        </label>
                        <Input
                            v-model="form.weekly_working_days"
                            type="number"
                            min="1"
                            max="7"
                            suffix="Hari Kerja"
                            placeholder="Contoh: 6"
                            :disabled="!$can('company_settings', 'edit')"
                            :error="form.errors.weekly_working_days"
                        />
                        <p class="text-xs text-slate-500">
                            Standar hari kerja mingguan (umumnya 6 hari kerja, Senin &ndash; Sabtu).
                        </p>
                    </div>
                </div>

                <!-- Info Box: Logika Perhitungan -->
                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-3">
                    <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-700">
                        <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                        <span>Ketentuan Penggajian Sesuai Kehadiran</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs text-slate-600">
                        <div class="p-3 bg-white rounded-lg border border-slate-200/70 space-y-1">
                            <div class="font-bold text-slate-900">1. Karyawan Bulanan</div>
                            <p>Gaji pokok bulanan tetap utuh. Jika tidak hadir 1 hari, dipotong otomatis sebesar: <br><span class="font-mono text-emerald-700 font-medium">1 &times; (Gaji Pokok / {{ form.monthly_working_days || 25 }})</span>.</p>
                        </div>
                        <div class="p-3 bg-white rounded-lg border border-slate-200/70 space-y-1">
                            <div class="font-bold text-slate-900">2. Karyawan Mingguan</div>
                            <p>Upah per minggu dihitung dari <span class="font-mono text-emerald-700 font-medium">Upah/Hari &times; {{ form.weekly_working_days || 6 }} Hari</span>. Jika absen, dipotong proporsional per hari absen.</p>
                        </div>
                        <div class="p-3 bg-white rounded-lg border border-slate-200/70 space-y-1">
                            <div class="font-bold text-slate-900">3. Karyawan Harian</div>
                            <p>Murni dibayarkan sesuai kehadiran: <span class="font-mono text-emerald-700 font-medium">Hari Masuk &times; Upah Harian</span>. Tanpa gaji pokok bulanan.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. Kebijakan Denda Keterlambatan (Denda Telat Masuk / Denda Pulang Cepat) -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-6 space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2.5 flex-wrap">
                            <h2 class="text-base font-bold text-slate-900">Kebijakan Denda Keterlambatan (Denda Telat Masuk / Denda Pulang Cepat)</h2>
                            <span
                                class="text-[11px] font-semibold px-2 py-0.5 rounded-full inline-flex items-center gap-1"
                                :class="form.is_late_penalty_active ? 'bg-emerald-50 text-emerald-700 border border-emerald-200/60' : 'bg-slate-100 text-slate-600 border border-slate-200'"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :class="form.is_late_penalty_active ? 'bg-emerald-600' : 'bg-slate-400'"></span>
                                {{ form.is_late_penalty_active ? 'Denda Aktif' : 'Denda Nonaktif' }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 mt-1">
                            Atur kebijakan sanksi presensi yang berlaku bagi karyawan yang <strong>telat masuk</strong> maupun <strong>pulang lebih cepat</strong> dari jadwal shift (bukan salah satu saja). Anda dapat menonaktifkan denda atau mengalihkan potongan ke tunjangan kehadiran harian.
                        </p>
                    </div>

                    <!-- Toggle Switch On / Off -->
                    <div class="flex items-center gap-3 shrink-0 bg-slate-50 border border-slate-200/80 px-3 py-1.5 rounded-xl">
                        <span class="text-xs font-semibold text-slate-700 select-none">
                            {{ form.is_late_penalty_active ? 'Denda Diterapkan' : 'Denda Dimatikan' }}
                        </span>
                        <button
                            type="button"
                            :disabled="!$can('company_settings', 'edit')"
                            @click="$can('company_settings', 'edit') && (form.is_late_penalty_active = !form.is_late_penalty_active)"
                            :class="[
                                'relative inline-flex h-6 w-11 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-emerald-500/20',
                                $can('company_settings', 'edit') ? 'cursor-pointer' : 'cursor-default opacity-80',
                                form.is_late_penalty_active ? 'bg-emerald-600' : 'bg-slate-300'
                            ]"
                        >
                            <span
                                :class="[
                                    'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow-sm ring-0 transition duration-200 ease-in-out',
                                    form.is_late_penalty_active ? 'translate-x-5' : 'translate-x-0'
                                ]"
                            />
                        </button>
                    </div>
                </div>

                <!-- Banner Informasi Saat Denda Dinonaktifkan -->
                <div v-if="!form.is_late_penalty_active" class="p-4 rounded-xl bg-amber-50/70 border border-amber-200/80 flex items-start gap-3">
                    <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 mt-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <div class="text-xs font-bold text-amber-900">Pemotongan Denda Telat Masuk / Pulang Cepat Sedang Dinonaktifkan</div>
                        <p class="text-xs text-amber-700 leading-relaxed mt-0.5">
                            Karyawan yang telat masuk maupun pulang lebih cepat tidak akan dikenakan denda atau pemotongan uang apa pun. Tunjangan harian dan gaji pokok tetap dicairkan 100%, sedangkan menit telat/pulang cepat tetap tercatat untuk evaluasi kedisiplinan.
                        </p>
                    </div>
                </div>

                <!-- Opsi Target Pemotongan Saat Denda Aktif -->
                <div v-else class="space-y-4">
                    <div class="text-xs font-bold text-slate-700 uppercase tracking-wider">
                        Komponen Upah yang Dipotong Saat Telat Masuk / Pulang Cepat:
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div
                            v-for="opt in lateTargetOptions"
                            :key="opt.value"
                            @click="$can('company_settings', 'edit') && (form.late_penalty_target = opt.value)"
                            class="relative p-4 rounded-xl border text-left transition-all duration-150 flex flex-col justify-between select-none"
                            :class="[
                                form.late_penalty_target === opt.value
                                    ? 'border-emerald-500 bg-emerald-50/40 ring-2 ring-emerald-500/20 shadow-xs'
                                    : 'border-slate-200 bg-white',
                                $can('company_settings', 'edit') ? 'cursor-pointer hover:border-slate-300 hover:bg-slate-50/50' : 'cursor-default opacity-85'
                            ]"
                        >
                            <div class="space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <div
                                        class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0"
                                        :class="form.late_penalty_target === opt.value ? 'bg-emerald-600 text-white' : 'bg-slate-100 text-slate-500'"
                                    >
                                        <!-- Daily Allowance Icon (Coins / Pocket) -->
                                        <svg v-if="opt.value === 'daily_allowance'" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                        </svg>
                                        <!-- Salary Deduction Icon (Cut / Receipt) -->
                                        <svg v-else class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z" />
                                        </svg>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span
                                            v-if="opt.badge"
                                            class="text-[10px] font-semibold px-2 py-0.5 rounded-full"
                                            :class="form.late_penalty_target === opt.value ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'"
                                        >
                                            {{ opt.badge }}
                                        </span>
                                        <span
                                            class="w-4 h-4 rounded-full border flex items-center justify-center shrink-0"
                                            :class="form.late_penalty_target === opt.value ? 'border-emerald-600 bg-emerald-600' : 'border-slate-300'"
                                        >
                                            <span v-if="form.late_penalty_target === opt.value" class="w-1.5 h-1.5 rounded-full bg-white"></span>
                                        </span>
                                    </div>
                                </div>
                                <div class="text-sm font-bold text-slate-800 leading-snug">{{ opt.title }}</div>
                                <div class="text-xs text-slate-500 leading-normal">{{ opt.desc }}</div>
                            </div>
                        </div>
                    </div>

                    <!-- Keterangan Alur Sesuai Masa Kerja -->
                    <div v-if="form.late_penalty_target === 'daily_allowance'" class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80">
                        <p class="text-xs text-slate-600 leading-relaxed">
                            <span class="font-bold text-slate-800">Prinsip Pemotongan Tunjangan Harian:</span> Denda <strong>telat masuk maupun pulang cepat</strong> tetap dihitung sesuai tarif di Data Karyawan (Flat atau Proporsional per jam), namun nilai potongannya per hari <strong>dibatasi maksimal sebesar Tunjangan Harian hari itu saja</strong> — sehingga sisa tunjangan tetap cair jika denda lebih kecil, dan gaji pokok serta tunjangan lainnya selalu aman 100%.
                        </p>
                    </div>

                    <!-- Keterangan Alur Potong Total Slip Gaji -->
                    <div v-else-if="form.late_penalty_target === 'salary_deduction'" class="p-3.5 rounded-xl bg-slate-50 border border-slate-200/80">
                        <p class="text-xs text-slate-600 leading-relaxed">
                            <span class="font-bold text-slate-800">Prinsip Pemotongan Slip Gaji:</span> Denda <strong>telat masuk maupun pulang cepat</strong> dihitung berdasarkan tarif sanksi (Flat per kejadian atau Proporsional per jam) yang diatur pada data masing-masing pegawai, lalu dipotongkan langsung dari total slip gaji (dibatasi anti-minus harian maksimal sebesar hak hari tersebut).
                        </p>
                    </div>
                </div>
            </div>

            <!-- 4. Kebijakan Kerja Setengah Hari (1/2 Hari) -->
            <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-6 space-y-6">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div class="flex items-center gap-2.5">
                            <h2 class="text-base font-bold text-slate-900">Kebijakan Kerja Setengah Hari (1/2 Hari)</h2>
                            <span
                                class="text-[11px] font-semibold px-2 py-0.5 rounded-full inline-flex items-center gap-1"
                                :class="form.is_half_day_enabled ? 'bg-emerald-50 text-emerald-700 border border-emerald-200/60' : 'bg-slate-100 text-slate-600 border border-slate-200'"
                            >
                                <span class="w-1.5 h-1.5 rounded-full" :class="form.is_half_day_enabled ? 'bg-emerald-600' : 'bg-slate-400'"></span>
                                {{ form.is_half_day_enabled ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-500 mt-1">
                            Mengatur perhitungan gaji pokok dan tunjangan harian secara otomatis apabila karyawan bekerja maksimal separuh dari jam kerja shift harian.
                        </p>
                    </div>

                    <!-- Toggle Switch On / Off -->
                    <div class="flex items-center gap-3 shrink-0 bg-slate-50 border border-slate-200/80 px-3 py-1.5 rounded-xl">
                        <span class="text-xs font-semibold text-slate-700 select-none">
                            {{ form.is_half_day_enabled ? 'Aturan Diterapkan' : 'Aturan Dimatikan' }}
                        </span>
                        <button
                            type="button"
                            :disabled="!$can('company_settings', 'edit')"
                            @click="$can('company_settings', 'edit') && (form.is_half_day_enabled = !form.is_half_day_enabled)"
                            :class="[
                                'relative inline-flex h-6 w-11 shrink-0 rounded-full border-2 border-transparent transition-colors duration-200 ease-in-out focus:outline-none focus:ring-2 focus:ring-emerald-500/20',
                                $can('company_settings', 'edit') ? 'cursor-pointer' : 'cursor-default opacity-80',
                                form.is_half_day_enabled ? 'bg-emerald-600' : 'bg-slate-300'
                            ]"
                        >
                            <span
                                :class="[
                                    'pointer-events-none inline-block h-5 w-5 transform rounded-full bg-white shadow-sm ring-0 transition duration-200 ease-in-out',
                                    form.is_half_day_enabled ? 'translate-x-5' : 'translate-x-0'
                                ]"
                            />
                        </button>
                    </div>
                </div>

                <!-- Banner Saat Dinonaktifkan -->
                <div v-if="!form.is_half_day_enabled" class="p-4 rounded-xl bg-amber-50/70 border border-amber-200/80 flex items-start gap-3">
                    <div class="w-8 h-8 rounded-lg bg-amber-100 text-amber-700 flex items-center justify-center shrink-0 mt-0.5">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                    <div>
                        <div class="text-xs font-bold text-amber-900">Perhitungan Kerja 1/2 Hari Sedang Dinonaktifkan</div>
                        <p class="text-xs text-amber-700 leading-relaxed mt-0.5">
                            Selama aturan ini dimatikan, setiap kehadiran karyawan (meskipun hanya bekerja beberapa jam) tetap dihitung <strong>1 hari kerja penuh</strong> di sistem penggajian. Aktifkan toggle di atas jika perusahaan menerapkan pemotongan / pembayaran 50% untuk kerja setengah hari.
                        </p>
                    </div>
                </div>

                <!-- Konfigurasi Saat Aktif -->
                <div v-else class="space-y-5">
                    <!-- Threshold Persentase Jam Kerja -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-5 items-start">
                        <div class="space-y-1.5">
                            <label class="block text-sm font-semibold text-slate-700">
                                Batas Maksimal Jam Kerja Kategori 1/2 Hari
                            </label>
                            <Input
                                v-model="form.half_day_threshold_percent"
                                type="number"
                                min="10"
                                max="80"
                                suffix="% dari Durasi Shift"
                                placeholder="50"
                                :disabled="!$can('company_settings', 'edit')"
                                :error="form.errors.half_day_threshold_percent"
                            />
                            <p class="text-xs text-slate-500 leading-relaxed">
                                Standar HRIS adalah <span class="font-semibold text-slate-700">50%</span> (contoh shift 8 jam = <span class="font-semibold text-slate-700">4 jam</span>). Bekerja pas <span class="font-mono font-medium text-emerald-700">&le; {{ (8 * (Number(form.half_day_threshold_percent) || 50) / 100).toFixed(1).replace(/\.0$/, '') }} jam</span> (&ge; &frac12; shift) masuk kategori <strong>1/2 hari</strong>. Jika bekerja <strong>di bawah &frac12; shift</strong> (&lt; 4 jam), upah harian dan tunjangan hariannya langsung dihitung proporsional (prorata) sesuai jam kerja aktualnya.
                            </p>
                        </div>

                        <div class="p-4 rounded-xl bg-sky-50/70 border border-sky-200/80 text-xs text-sky-900 space-y-1.5">
                            <div class="font-bold flex items-center gap-1.5">
                                <svg class="w-4 h-4 text-sky-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                                </svg>
                                <span>Pengaman Otomatis (Anti Salah Potong)</span>
                            </div>
                            <p class="text-sky-800 leading-relaxed">
                                Sistem hanya menghitung status 1/2 hari apabila absen memiliki <strong>jadwal shift</strong> dan karyawan sudah melakukan <strong>absen masuk &amp; absen pulang</strong>. Karyawan yang lupa/belum absen pulang tidak akan otomatis dipotong.
                            </p>
                        </div>
                    </div>

                    <!-- Opsi Perlakuan Tunjangan Harian -->
                    <div class="space-y-3">
                        <div class="text-xs font-bold text-slate-700 uppercase tracking-wider">
                            Perlakuan Tunjangan Harian (Uang Makan / Transport) Saat Kerja 1/2 Hari:
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                            <div
                                v-for="opt in halfDayAllowanceOptions"
                                :key="opt.value"
                                @click="$can('company_settings', 'edit') && (form.half_day_allowance_mode = opt.value)"
                                class="relative p-4 rounded-xl border text-left transition-all duration-150 flex flex-col justify-between select-none"
                                :class="[
                                    form.half_day_allowance_mode === opt.value
                                        ? 'border-emerald-500 bg-emerald-50/40 ring-2 ring-emerald-500/20 shadow-xs'
                                        : 'border-slate-200 bg-white',
                                    $can('company_settings', 'edit') ? 'cursor-pointer hover:border-slate-300 hover:bg-slate-50/50' : 'cursor-default opacity-85'
                                ]"
                            >
                                <div class="space-y-2">
                                    <div class="flex items-center justify-between">
                                        <span
                                            class="text-[10px] font-semibold px-2 py-0.5 rounded-full"
                                            :class="form.half_day_allowance_mode === opt.value ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'"
                                        >
                                            {{ opt.badge }}
                                        </span>
                                        <span
                                            class="w-4 h-4 rounded-full border flex items-center justify-center shrink-0"
                                            :class="form.half_day_allowance_mode === opt.value ? 'border-emerald-600 bg-emerald-600' : 'border-slate-300'"
                                        >
                                            <span v-if="form.half_day_allowance_mode === opt.value" class="w-1.5 h-1.5 rounded-full bg-white"></span>
                                        </span>
                                    </div>
                                    <div class="text-sm font-bold text-slate-800 leading-snug">{{ opt.title }}</div>
                                    <div class="text-xs text-slate-500 leading-normal">{{ opt.desc }}</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Info Box Simulasi Perhitungan -->
                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-3">
                        <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-700">
                            <svg class="w-4 h-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Simulasi Perhitungan Gaji Ketika Karyawan Bekerja 1/2 Hari</span>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs text-slate-600">
                            <div class="p-3 bg-white rounded-lg border border-slate-200/70 space-y-1">
                                <div class="font-bold text-slate-900">Karyawan Bulanan &amp; Mingguan</div>
                                <p class="leading-relaxed">
                                    Gaji pokok tetap tercatat penuh, lalu muncul baris <strong>Potongan 1/2 Hari</strong> sebesar <span class="font-mono text-emerald-700 font-medium">0,5 &times; (Gaji Pokok / Hari Kerja)</span> dan Tunjangan Harian mengikuti pilihan di atas. Jika bekerja <strong>di bawah &frac12; durasi shift</strong>, upah harian dan tunjangan harian langsung dihitung proporsional sesuai jam kerja aktual, dan sisa upah pokoknya masuk ke baris <strong>Potongan 1/2 Hari</strong> (tanpa Denda Keterlambatan tambahan).
                                    <br><span class="text-slate-500">Contoh: Shift 8 jam, gaji Rp 80.000/hr + tunj. Rp 40.000/hr, kerja hanya 1 jam &rarr; dibayar 1/8 = <strong>Rp 15.000</strong> (pokok Rp 10.000 + tunj. Rp 5.000; Potongan 1/2 Hari = Rp 70.000).</span>
                                </p>
                            </div>
                            <div class="p-3 bg-white rounded-lg border border-slate-200/70 space-y-1">
                                <div class="font-bold text-slate-900">Karyawan Harian</div>
                                <p class="leading-relaxed">
                                    Hari kerja 1/2 hari dibayar <strong>0,5 hari</strong> (<span class="font-mono text-emerald-700 font-medium">50% &times; Upah Harian</span>) dan Tunjangan Harian mengikuti pilihan di atas. Jika bekerja <strong>di bawah &frac12; durasi shift</strong>, gaji harian dan tunjangan harian langsung dibayar proporsional sesuai rasio jam kerja aktual terhadap durasi shift (tanpa Denda Keterlambatan tambahan).
                                    <br><span class="text-slate-500">Contoh: Shift 8 jam, upah Rp 80.000/hr + tunj. Rp 40.000/hr, kerja 1 jam &rarr; dibayar 1/8 = <strong>Rp 15.000</strong> (pokok Rp 10.000 + tunj. Rp 5.000).</span>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bottom Save Bar -->
            <div v-if="$can('company_settings', 'edit')" class="flex items-center justify-end gap-3 pt-2">
                <Button
                    variant="primary"
                    type="submit"
                    :loading="form.processing"
                    class="shadow-sm shadow-emerald-600/20"
                >
                    <svg class="w-4 h-4 mr-1.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                    </svg>
                    Simpan Pengaturan Penggajian
                </Button>
            </div>
        </form>
    </div>
</template>
