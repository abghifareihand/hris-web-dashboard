<script setup>
import { onMounted, ref, computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Chart from 'chart.js/auto';

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    hasAnyWebPermission: { type: Boolean, default: true },
    isOwner: { type: Boolean, default: false },
    permissions: { type: Object, default: () => ({}) },
    totalEmployees: { type: Number, default: 0 },
    newEmployeesThisMonth: { type: Number, default: 0 },
    todayPresentCount: { type: Number, default: 0 },
    attendanceRate: { type: Number, default: 0 },
    pendingLeavesCount: { type: Number, default: 0 },
    formattedPayroll: { type: String, default: null },
    chartData: { type: Object, default: () => ({}) },
    stats30Days: { type: Object, default: () => ({}) },
    todayAttendanceBreakdown: { type: Object, default: () => ({}) },
    recentClockIns: { type: Array, default: () => [] },
    recentEmployees: { type: Array, default: () => [] },
    birthdaysToday: { type: Array, default: () => [] },
    leavesToday: { type: Array, default: () => [] },
    pendingApprovals: { type: Object, default: () => ({}) },
    totalPendingApprovals: { type: Number, default: 0 },
    activeAnnouncements: { type: Array, default: () => [] },
    recentFeedbacks: { type: Array, default: () => [] },
    totalFeedbacksCount: { type: Number, default: 0 },
    upcomingHolidays: { type: Array, default: () => [] },
    quickLinks: { type: Array, default: () => [] },
});

const attendanceCanvas = ref(null);
const departmentCanvas = ref(null);
const payrollCanvas = ref(null);
const leaveCanvas = ref(null);
const lateCanvas = ref(null);

const todayFormatted = computed(() => {
    return new Intl.DateTimeFormat('id-ID', {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(new Date());
});

const hasAnyStatCard = computed(() => {
    return Boolean(
        props.permissions?.employees ||
        props.permissions?.attendances ||
        props.permissions?.leaves ||
        (props.permissions?.payrolls && props.formattedPayroll)
    );
});

const hasAny30DayStat = computed(() => {
    return Boolean(props.permissions?.attendances || props.permissions?.overtimes);
});

const hasChartsRow1 = computed(() => {
    return Boolean(
        (props.permissions?.attendances && props.chartData?.attendance?.labels?.length) ||
        (props.permissions?.employees && props.chartData?.department?.labels?.length)
    );
});

const hasChartsRow2 = computed(() => {
    return Boolean(
        (props.permissions?.payrolls && props.chartData?.payroll?.labels?.length) ||
        (props.permissions?.leaves && props.chartData?.leave?.labels?.length)
    );
});

onMounted(() => {
    // 1. Attendance Chart (Line)
    if (attendanceCanvas.value && props.chartData?.attendance?.labels?.length) {
        new Chart(attendanceCanvas.value, {
            type: 'line',
            data: {
                labels: props.chartData.attendance.labels || [],
                datasets: [
                    {
                        label: 'Hadir',
                        data: props.chartData.attendance.data_hadir || [],
                        borderColor: '#10b981',
                        backgroundColor: 'rgba(16, 185, 129, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.3,
                    },
                    {
                        label: 'Terlambat',
                        data: props.chartData.attendance.data_terlambat || [],
                        borderColor: '#f59e0b',
                        backgroundColor: 'rgba(245, 158, 11, 0.1)',
                        borderWidth: 2,
                        fill: true,
                        tension: 0.3,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: { boxWidth: 12, padding: 8 },
                    },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: { stepSize: 1 },
                    },
                },
            },
        });
    }

    // 2. Department Chart (Doughnut)
    if (departmentCanvas.value && props.chartData?.department?.labels?.length) {
        new Chart(departmentCanvas.value, {
            type: 'doughnut',
            data: {
                labels: props.chartData.department.labels || [],
                datasets: [
                    {
                        data: props.chartData.department.data || [],
                        backgroundColor: props.chartData.department.colors || ['#10b981'],
                        borderWidth: 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: { boxWidth: 10, padding: 6, font: { size: 11 } },
                    },
                },
                cutout: '70%',
            },
        });
    }

    // 3. Payroll Chart (Bar)
    if (payrollCanvas.value && props.chartData?.payroll?.labels?.length) {
        new Chart(payrollCanvas.value, {
            type: 'bar',
            data: {
                labels: props.chartData.payroll.labels || [],
                datasets: [
                    {
                        label: 'Gaji (Juta Rp)',
                        data: props.chartData.payroll.data || [],
                        backgroundColor: '#059669',
                        borderRadius: 6,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            callback: (v) => 'Rp ' + v + 'M',
                        },
                    },
                },
            },
        });
    }

    // 4. Leave Chart (Doughnut)
    if (leaveCanvas.value && props.chartData?.leave?.labels?.length) {
        new Chart(leaveCanvas.value, {
            type: 'doughnut',
            data: {
                labels: props.chartData.leave.labels || [],
                datasets: [
                    {
                        data: props.chartData.leave.data || [],
                        backgroundColor: props.chartData.leave.colors || ['#10b981', '#f59e0b'],
                        borderWidth: 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: { boxWidth: 10, padding: 6, font: { size: 11 } },
                    },
                },
                cutout: '70%',
            },
        });
    }

    // 5. Late Chart (Doughnut)
    if (lateCanvas.value && props.chartData?.late?.labels?.length) {
        new Chart(lateCanvas.value, {
            type: 'doughnut',
            data: {
                labels: props.chartData.late.labels || [],
                datasets: [
                    {
                        data: props.chartData.late.data || [],
                        backgroundColor: props.chartData.late.colors || ['#10b981', '#f59e0b', '#ef4444'],
                        borderWidth: 0,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: true,
                        position: 'bottom',
                        labels: { boxWidth: 10, padding: 6, font: { size: 11 } },
                    },
                },
                cutout: '65%',
            },
        });
    }
});
</script>

<template>
    <Head title="Dashboard" />

    <div class="space-y-6">
        <!-- 1. Header Sambutan Personal & Tanggal -->
        <div class="p-5 sm:p-6 bg-white rounded-2xl border border-slate-200/80 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-12 h-12 rounded-2xl bg-gradient-to-tr from-emerald-600 to-teal-500 text-white flex items-center justify-center font-bold text-lg shadow-sm shrink-0">
                    {{ ($page.props.auth?.user?.name || 'U').charAt(0).toUpperCase() }}
                </div>
                <div>
                    <div class="flex items-center gap-2 flex-wrap">
                        <h1 class="text-lg sm:text-xl font-bold text-slate-900">
                            Selamat Datang, {{ $page.props.auth?.user?.name }}! 👋
                        </h1>
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            {{ isOwner ? 'Owner' : ($page.props.auth?.user?.employee?.position || 'Karyawan') }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-1">
                        {{ $page.props.auth?.user?.company?.name || 'ADR HRIS' }} • {{ todayFormatted }}
                    </p>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <Link
                    :href="route('owner.profile.index')"
                    class="inline-flex items-center gap-1.5 px-3.5 py-2 text-xs font-semibold text-slate-700 bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-xl transition-colors shadow-2xs"
                >
                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
                    </svg>
                    <span>Profil Saya</span>
                </Link>
            </div>
        </div>

        <!-- 2. Action Required Banner (Menunggu Persetujuan) -->
        <!-- Hanya muncul jika user memiliki hak approval pada pengajuan yang berstatus pending -->
        <div
            v-if="totalPendingApprovals > 0"
            class="p-4 rounded-xl bg-gradient-to-r from-amber-50 to-orange-50 border border-amber-200/80 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4"
        >
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-amber-500 text-white flex items-center justify-center shrink-0 shadow-sm animate-pulse">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-amber-950">Menunggu Persetujuan Anda</h3>
                    <p class="text-xs text-amber-700 mt-0.5">
                        Terdapat <span class="font-bold">{{ totalPendingApprovals }} pengajuan</span> yang memerlukan tinjauan dan konfirmasi Anda segera.
                    </p>
                </div>
            </div>
            <div class="flex items-center gap-2 flex-wrap">
                <Link
                    v-if="pendingApprovals.employees > 0"
                    :href="route('owner.management.employees.pending.index')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-amber-100/50 text-amber-900 border border-amber-300 rounded-lg text-xs font-semibold transition-colors shadow-2xs"
                >
                    <span>Pendaftar Karyawan</span>
                    <span class="px-1.5 py-0.2 bg-amber-500 text-white rounded-full text-[10px]">{{ pendingApprovals.employees }}</span>
                </Link>
                <Link
                    v-if="pendingApprovals.leaves > 0"
                    :href="route('owner.management.leaves.pending.index')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-amber-100/50 text-amber-900 border border-amber-300 rounded-lg text-xs font-semibold transition-colors shadow-2xs"
                >
                    <span>Cuti</span>
                    <span class="px-1.5 py-0.2 bg-amber-500 text-white rounded-full text-[10px]">{{ pendingApprovals.leaves }}</span>
                </Link>
                <Link
                    v-if="pendingApprovals.overtimes > 0"
                    :href="route('owner.management.overtimes.pending.index')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-amber-100/50 text-amber-900 border border-amber-300 rounded-lg text-xs font-semibold transition-colors shadow-2xs"
                >
                    <span>Lembur</span>
                    <span class="px-1.5 py-0.2 bg-amber-500 text-white rounded-full text-[10px]">{{ pendingApprovals.overtimes }}</span>
                </Link>
                <Link
                    v-if="pendingApprovals.reimbursements > 0"
                    :href="route('owner.finance.reimbursements.pending.index')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-amber-100/50 text-amber-900 border border-amber-300 rounded-lg text-xs font-semibold transition-colors shadow-2xs"
                >
                    <span>Klaim Biaya</span>
                    <span class="px-1.5 py-0.2 bg-amber-500 text-white rounded-full text-[10px]">{{ pendingApprovals.reimbursements }}</span>
                </Link>
                <Link
                    v-if="pendingApprovals.loans > 0"
                    :href="route('owner.finance.loans.pending.index')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-amber-100/50 text-amber-900 border border-amber-300 rounded-lg text-xs font-semibold transition-colors shadow-2xs"
                >
                    <span>Pinjaman</span>
                    <span class="px-1.5 py-0.2 bg-amber-500 text-white rounded-full text-[10px]">{{ pendingApprovals.loans }}</span>
                </Link>
                <Link
                    v-if="pendingApprovals.swaps > 0"
                    :href="route('owner.management.schedules.swap-personal.index')"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-white hover:bg-amber-100/50 text-amber-900 border border-amber-300 rounded-lg text-xs font-semibold transition-colors shadow-2xs"
                >
                    <span>Tukar Shift</span>
                    <span class="px-1.5 py-0.2 bg-amber-500 text-white rounded-full text-[10px]">{{ pendingApprovals.swaps }}</span>
                </Link>
            </div>
        </div>

        <!-- 3. Stats Grid (4 Kartu Utama) - Muncul Bersyarat Sesuai Hak Akses Modul -->
        <div
            v-if="hasAnyStatCard"
            class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6"
        >
            <!-- Total Karyawan (Hanya jika memiliki akses modul Karyawan) -->
            <div
                v-if="permissions?.employees"
                class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm hover:border-slate-300 transition-colors"
            >
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Total Karyawan</p>
                        <p class="text-2xl font-bold text-slate-900">{{ totalEmployees }} <span class="text-sm font-normal text-slate-400">Orang</span></p>
                    </div>
                    <div class="w-12 h-12 bg-primary-100 text-primary-600 rounded-xl flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-4 flex items-center gap-1.5 text-xs text-emerald-600 font-medium">
                    <svg class="w-4 h-4 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 10l7-7m0 0l7 7m-7-7v18"/>
                    </svg>
                    <span>+{{ newEmployeesThisMonth }} bergabung bulan ini</span>
                </div>
            </div>

            <!-- Hadir Hari Ini (Hanya jika memiliki akses modul Absensi) -->
            <div
                v-if="permissions?.attendances"
                class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm hover:border-slate-300 transition-colors"
            >
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Hadir Hari Ini</p>
                        <p class="text-2xl font-bold text-slate-900">{{ todayPresentCount }} <span class="text-sm font-normal text-slate-400">/ {{ totalEmployees }}</span></p>
                    </div>
                    <div class="w-12 h-12 bg-emerald-50 text-emerald-600 rounded-xl flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-4 flex items-center gap-2">
                    <div class="flex-1 bg-slate-100 rounded-full h-1.5 overflow-hidden">
                        <div class="bg-emerald-500 h-1.5 rounded-full" :style="{ width: Math.min(100, attendanceRate) + '%' }"></div>
                    </div>
                    <span class="text-xs font-semibold text-slate-600">{{ attendanceRate }}%</span>
                </div>
            </div>

            <!-- Cuti Pending (Hanya jika memiliki akses modul Cuti) -->
            <div
                v-if="permissions?.leaves"
                class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm hover:border-slate-300 transition-colors"
            >
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Pengajuan Cuti</p>
                        <p class="text-2xl font-bold text-slate-900">{{ pendingLeavesCount }} <span class="text-sm font-normal text-slate-400">Permintaan</span></p>
                    </div>
                    <div class="w-12 h-12 bg-amber-50 text-amber-600 rounded-xl flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-4 text-xs font-medium">
                    <Link v-if="pendingLeavesCount > 0" :href="route('owner.management.leaves.index')" class="text-amber-600 hover:text-amber-700 flex items-center gap-1 font-semibold">
                        <span>Tinjau pengajuan cuti</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                    </Link>
                    <span v-else class="text-slate-400">Semua pengajuan telah diproses</span>
                </div>
            </div>

            <!-- Estimasi Payroll (SANGAT SENSITIF: Hanya jika memiliki akses modul Penggajian) -->
            <div
                v-if="permissions?.payrolls && formattedPayroll"
                class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm hover:border-slate-300 transition-colors"
            >
                <div class="flex items-start justify-between">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-1">Estimasi Payroll</p>
                        <p class="text-2xl font-bold text-slate-900">{{ formattedPayroll }}</p>
                    </div>
                    <div class="w-12 h-12 bg-blue-50 text-blue-600 rounded-xl flex items-center justify-center shrink-0">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                </div>
                <div class="mt-4 text-xs text-slate-500 flex items-center justify-between">
                    <span>Periode Berjalan</span>
                    <Link :href="route('owner.finance.payrolls.index')" class="text-primary-600 hover:text-primary-700 font-semibold">Detail &rarr;</Link>
                </div>
            </div>
        </div>

        <!-- 4. Pintasan Menu Kerja Cepat (Quick Access Links) -->
        <div v-if="quickLinks && quickLinks.length > 0" class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs">
            <div class="flex items-center justify-between mb-4">
                <div class="flex items-center gap-2">
                    <div class="w-2 h-2 rounded-full bg-emerald-500"></div>
                    <h2 class="text-sm font-bold text-slate-900">Pintasan Menu Kerja</h2>
                </div>
                <span class="text-xs text-slate-400">Akses langsung fitur yang Anda miliki</span>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-3">
                <Link
                    v-for="link in quickLinks"
                    :key="link.key"
                    :href="route(link.route)"
                    class="p-3.5 rounded-xl border border-slate-200/80 hover:border-emerald-300 hover:bg-emerald-50/40 hover:shadow-2xs transition-all group flex flex-col justify-between"
                >
                    <div class="w-9 h-9 rounded-xl bg-slate-100 group-hover:bg-emerald-100 text-slate-600 group-hover:text-emerald-700 flex items-center justify-center transition-colors mb-2.5">
                        <svg v-if="link.icon === 'users'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                        <svg v-else-if="link.icon === 'clock'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <svg v-else-if="link.icon === 'calendar' || link.icon === 'calendar-days'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                        <svg v-else-if="link.icon === 'switch'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/>
                        </svg>
                        <svg v-else-if="link.icon === 'document'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <svg v-else-if="link.icon === 'fire'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M13 10V3L4 14h7v7l9-11h-7z"/>
                        </svg>
                        <svg v-else-if="link.icon === 'receipt'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
                        </svg>
                        <svg v-else-if="link.icon === 'cash'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                        </svg>
                        <svg v-else-if="link.icon === 'calculator'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                        </svg>
                        <svg v-else-if="link.icon === 'chart'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
                        </svg>
                        <svg v-else-if="link.icon === 'megaphone'" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M11 5.882V19.24a1.76 1.76 0 01-3.417.592l-2.147-6.15M18 13a3 3 0 100-6M5.436 13.683A4.001 4.001 0 017 6h1.832c4.1 0 7.625-1.234 9.168-3v14c-1.543-1.766-5.067-3-9.168-3H7a3.988 3.988 0 01-1.564-.317z"/>
                        </svg>
                        <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/>
                        </svg>
                    </div>
                    <div>
                        <p class="text-xs font-bold text-slate-900 group-hover:text-emerald-700 transition-colors line-clamp-1">
                            {{ link.title }}
                        </p>
                        <p class="text-[11px] text-slate-400 mt-0.5 line-clamp-1">
                            {{ link.desc }}
                        </p>
                    </div>
                </Link>
            </div>
        </div>

        <!-- 5. Statistik 30 Hari Terakhir Grid -->
        <div
            v-if="hasAny30DayStat"
            class="grid grid-cols-1 md:grid-cols-3 gap-6"
        >
            <div
                v-if="permissions?.attendances"
                class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm flex items-center gap-4"
            >
                <div class="w-12 h-12 bg-indigo-50 rounded-xl flex items-center justify-center text-indigo-600 shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-0.5">Rata-rata Jam Kerja/Hari</p>
                    <p class="text-xl font-bold text-slate-900">{{ stats30Days.avg_work_hours || '8.0' }} <span class="text-sm font-normal text-slate-500">Jam / Hari</span></p>
                </div>
            </div>

            <div
                v-if="permissions?.overtimes"
                class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm flex items-center gap-4"
            >
                <div class="w-12 h-12 bg-orange-50 rounded-xl flex items-center justify-center text-orange-600 shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-0.5">Total Overtime (30 Hari)</p>
                    <p class="text-xl font-bold text-slate-900">{{ stats30Days.total_overtime || 0 }} <span class="text-sm font-normal text-slate-500">Jam Disetujui</span></p>
                </div>
            </div>

            <div
                v-if="permissions?.attendances"
                class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm flex items-center gap-4"
            >
                <div class="w-12 h-12 bg-rose-50 rounded-xl flex items-center justify-center text-rose-600 shrink-0">
                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                <div>
                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500 mb-0.5">Keterlambatan (30 Hari)</p>
                    <p class="text-xl font-bold text-slate-900">{{ stats30Days.total_lateness || 0 }} <span class="text-sm font-normal text-slate-500">Kejadian</span></p>
                </div>
            </div>
        </div>

        <!-- 6. Charts Row 1: Attendance & Department -->
        <div
            v-if="hasChartsRow1"
            class="grid grid-cols-1 lg:grid-cols-3 gap-6"
        >
            <div
                v-if="permissions?.attendances && chartData?.attendance?.labels?.length"
                :class="permissions?.employees && chartData?.department?.labels?.length ? 'lg:col-span-2' : 'lg:col-span-3'"
                class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm"
            >
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-bold text-slate-900">Trend Kehadiran (14 Hari Terakhir)</h3>
                    <span class="text-xs font-medium text-slate-400">Absensi Riil Harian</span>
                </div>
                <div style="height: 280px;">
                    <canvas ref="attendanceCanvas"></canvas>
                </div>
            </div>

            <div
                v-if="permissions?.employees && chartData?.department?.labels?.length"
                :class="permissions?.attendances && chartData?.attendance?.labels?.length ? 'lg:col-span-1' : 'lg:col-span-3'"
                class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm"
            >
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-bold text-slate-900">Karyawan per Divisi</h3>
                    <span class="text-xs font-medium text-slate-400">{{ chartData?.department?.labels?.length || 0 }} Divisi</span>
                </div>
                <div style="height: 280px; position: relative;">
                    <canvas ref="departmentCanvas"></canvas>
                </div>
            </div>
        </div>

        <!-- 7. Charts Row 2: Payroll & Leave -->
        <div
            v-if="hasChartsRow2"
            class="grid grid-cols-1 lg:grid-cols-3 gap-6"
        >
            <div
                v-if="permissions?.payrolls && chartData?.payroll?.labels?.length"
                :class="permissions?.leaves && chartData?.leave?.labels?.length ? 'lg:col-span-2' : 'lg:col-span-3'"
                class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm"
            >
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-bold text-slate-900">Trend Pengeluaran Gaji (6 Bulan Terakhir)</h3>
                    <span class="text-xs font-medium text-slate-400">Dalam Juta Rupiah</span>
                </div>
                <div style="height: 280px;">
                    <canvas ref="payrollCanvas"></canvas>
                </div>
            </div>

            <div
                v-if="permissions?.leaves && chartData?.leave?.labels?.length"
                :class="permissions?.payrolls && chartData?.payroll?.labels?.length ? 'lg:col-span-1' : 'lg:col-span-3'"
                class="bg-white rounded-xl border border-slate-200 p-5 shadow-sm"
            >
                <div class="flex items-center justify-between mb-4">
                    <h3 class="font-bold text-slate-900">Statistik Cuti Tahun Ini</h3>
                    <span class="text-xs font-medium text-slate-400">Berdasarkan Kategori</span>
                </div>
                <div style="height: 280px; position: relative;">
                    <canvas ref="leaveCanvas"></canvas>
                </div>
            </div>
        </div>

        <!-- 8. Main Content 2-Column Grid -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Left Column (2/3) -->
            <div class="lg:col-span-2 space-y-6">
                <!-- Attendance Overview & Clock-ins (Hanya jika berhak atas absensi) -->
                <div v-if="permissions?.attendances" class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                        <div>
                            <h3 class="font-bold text-slate-900">Kehadiran Hari Ini</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Ringkasan status absensi tim</p>
                        </div>
                        <Link :href="route('owner.reports.attendances.index')" class="text-xs font-semibold text-primary-600 hover:text-primary-700">Laporan Rekap &rarr;</Link>
                    </div>
                    <div class="p-6">
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 mb-6">
                            <div class="text-center p-4 bg-emerald-50 border border-emerald-100 rounded-xl">
                                <p class="text-2xl font-bold text-emerald-700">{{ todayAttendanceBreakdown?.present || 0 }}</p>
                                <p class="text-xs font-medium text-emerald-800 mt-1">Tepat Waktu</p>
                            </div>
                            <div class="text-center p-4 bg-amber-50 border border-amber-100 rounded-xl">
                                <p class="text-2xl font-bold text-amber-700">{{ todayAttendanceBreakdown?.late || 0 }}</p>
                                <p class="text-xs font-medium text-amber-800 mt-1">Terlambat</p>
                            </div>
                            <div class="text-center p-4 bg-blue-50 border border-blue-100 rounded-xl">
                                <p class="text-2xl font-bold text-blue-700">{{ todayAttendanceBreakdown?.leave || 0 }}</p>
                                <p class="text-xs font-medium text-blue-800 mt-1">Izin / Cuti</p>
                            </div>
                            <div class="text-center p-4 bg-rose-50 border border-rose-100 rounded-xl">
                                <p class="text-2xl font-bold text-rose-700">{{ todayAttendanceBreakdown?.alpha || 0 }}</p>
                                <p class="text-xs font-medium text-rose-800 mt-1">Tanpa Keterangan</p>
                            </div>
                        </div>

                        <!-- Recent Clock-ins -->
                        <div class="flex items-center justify-between mb-3">
                            <h4 class="font-semibold text-slate-900 text-sm">Clock-in Terbaru Hari Ini</h4>
                            <span class="text-xs text-slate-400">5 Terakhir</span>
                        </div>
                        <div class="space-y-3">
                            <div
                                v-for="(att, idx) in recentClockIns"
                                :key="idx"
                                class="flex items-center justify-between p-3 bg-slate-50 rounded-xl hover:bg-slate-100/80 transition-colors"
                            >
                                <div class="flex items-center gap-3">
                                    <div class="w-10 h-10 bg-primary-100 text-primary-700 rounded-xl flex items-center justify-center font-bold text-sm shrink-0">
                                        {{ (att.employee?.name || 'K').charAt(0).toUpperCase() }}
                                    </div>
                                    <div>
                                        <p class="font-semibold text-slate-900 text-sm">{{ att.employee?.name || 'Karyawan' }}</p>
                                        <p class="text-xs text-slate-500">{{ att.employee?.division?.name || 'Umum' }}</p>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="font-bold text-slate-900 text-sm">{{ att.clock_in_time ? att.clock_in_time.substring(0, 5) : '-' }} WIB</p>
                                    <span
                                        v-if="att.late_minutes > 0"
                                        class="inline-flex items-center px-2 py-0.5 bg-amber-100 text-amber-800 text-[10px] font-semibold rounded-full"
                                    >
                                        Terlambat {{ att.late_minutes }}m
                                    </span>
                                    <span
                                        v-else
                                        class="inline-flex items-center px-2 py-0.5 bg-emerald-100 text-emerald-800 text-[10px] font-semibold rounded-full"
                                    >
                                        Tepat Waktu
                                    </span>
                                </div>
                            </div>
                            <p v-if="recentClockIns.length === 0" class="text-xs text-slate-400 text-center py-4">
                                Belum ada aktivitas clock-in tercatat hari ini.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Recent Employees (Hanya jika berhak atas data karyawan) -->
                <div v-if="permissions?.employees" class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                        <div>
                            <h3 class="font-bold text-slate-900">Karyawan Terbaru Bergabung</h3>
                            <p class="text-xs text-slate-500 mt-0.5">Anggota tim yang baru ditambahkan ke sistem</p>
                        </div>
                        <Link :href="route('owner.management.employees.index')" class="text-xs font-semibold text-primary-600 hover:text-primary-700">Lihat Semua Karyawan &rarr;</Link>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Nama</th>
                                    <th>Divisi</th>
                                    <th>Tanggal Bergabung</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="(emp, idx) in recentEmployees" :key="idx">
                                    <td class="font-bold text-slate-900">
                                        <div class="flex items-center gap-2">
                                            <div class="w-7 h-7 rounded-full bg-slate-100 flex items-center justify-center text-slate-600 text-[10px] font-bold">
                                                {{ (emp.name || 'K').charAt(0).toUpperCase() }}
                                            </div>
                                            <span>{{ emp.name }}</span>
                                        </div>
                                    </td>
                                    <td class="text-slate-600">{{ emp.division?.name || 'Umum' }}</td>
                                    <td>
                                        <span class="badge badge-info">
                                            {{ emp.joined_at ? new Date(emp.joined_at).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) : 'Baru' }}
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="recentEmployees.length === 0">
                                    <td colspan="3" class="text-center text-slate-400 py-4">Belum ada karyawan.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Kritik & Saran Terbaru Widget (Hanya jika berhak atas feedbacks) -->
                <div v-if="permissions?.feedbacks" class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-purple-50 text-purple-600 border border-purple-100 flex items-center justify-center shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                </svg>
                            </div>
                            <div>
                                <div class="flex items-center gap-2">
                                    <h3 class="font-bold text-slate-900">Kritik & Saran Terbaru</h3>
                                    <span v-if="totalFeedbacksCount > 0" class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-purple-50 text-purple-700 border border-purple-200">
                                        {{ totalFeedbacksCount }} Masukan
                                    </span>
                                </div>
                                <p class="text-xs text-slate-500 mt-0.5">Aspirasi dan feedback langsung dari tim karyawan</p>
                            </div>
                        </div>
                        <Link :href="route('owner.feedbacks.index')" class="text-xs font-semibold text-primary-600 hover:text-primary-700 flex items-center gap-1 group">
                            <span>Lihat Semua</span>
                            <span class="group-hover:translate-x-0.5 transition-transform">&rarr;</span>
                        </Link>
                    </div>

                    <div class="p-6">
                        <div v-if="recentFeedbacks && recentFeedbacks.length > 0" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <Link
                                v-for="item in recentFeedbacks"
                                :key="item.id"
                                :href="route('owner.feedbacks.show', item.id)"
                                class="p-4 rounded-xl border border-slate-200 hover:border-purple-300 hover:shadow-xs transition-all bg-slate-50/50 hover:bg-white flex flex-col justify-between group"
                            >
                                <div class="space-y-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2.5 min-w-0">
                                            <div
                                                v-if="item.is_anonymous"
                                                class="w-7 h-7 rounded-lg bg-slate-200 text-slate-600 flex items-center justify-center text-xs shrink-0 font-bold"
                                                title="Identitas Dirahasiakan"
                                            >
                                                <svg class="w-4 h-4 text-slate-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                                </svg>
                                            </div>
                                            <div
                                                v-else
                                                class="w-7 h-7 rounded-lg bg-primary-100 text-primary-700 flex items-center justify-center text-xs shrink-0 font-bold"
                                            >
                                                {{ (item.sender_name || 'K').charAt(0).toUpperCase() }}
                                            </div>

                                            <div class="min-w-0">
                                                <p class="text-xs font-bold text-slate-900 group-hover:text-primary-600 transition-colors truncate">
                                                    {{ item.sender_name }}
                                                </p>
                                                <p class="text-[10px] text-slate-400 truncate">
                                                    {{ item.sender_division }}
                                                </p>
                                            </div>
                                        </div>

                                        <span class="text-[10px] text-slate-400 font-medium shrink-0 whitespace-nowrap">
                                            {{ item.created_at_human }}
                                        </span>
                                    </div>

                                    <div class="flex items-center gap-1.5 flex-wrap">
                                        <span class="text-[10px] font-semibold text-slate-400 uppercase tracking-wider">Sasaran:</span>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-blue-50 text-blue-700 border border-blue-100">
                                            {{ item.target || 'Umum' }}
                                        </span>
                                        <span v-if="item.is_anonymous" class="inline-flex items-center px-1.5 py-0.5 rounded-md text-[9px] font-medium bg-slate-100 text-slate-600">
                                            Anonim
                                        </span>
                                    </div>

                                    <div class="text-xs text-slate-700 line-clamp-2 italic">
                                        &ldquo;{{ item.criticism || item.suggestion || '-' }}&rdquo;
                                    </div>
                                </div>

                                <div class="mt-3 pt-2.5 border-t border-slate-100 flex items-center justify-between text-[11px] text-slate-400 group-hover:text-primary-600 transition-colors">
                                    <span>Buka detail masukan</span>
                                    <svg class="w-3.5 h-3.5 transform group-hover:translate-x-0.5 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                                    </svg>
                                </div>
                            </Link>
                        </div>

                        <div v-else class="text-center py-8">
                            <div class="w-12 h-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-3">
                                <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                                </svg>
                            </div>
                            <p class="text-xs font-semibold text-slate-700">Belum Ada Kritik & Saran</p>
                            <p class="text-[11px] text-slate-400 mt-1 max-w-sm mx-auto">
                                Masukan dan keluhan yang dikirim tim melalui aplikasi akan muncul di sini.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Info Banner Mobile App (Sangat ramah bagi staf operasional/karyawan) -->
                <div class="p-5 rounded-2xl bg-gradient-to-r from-emerald-50 via-teal-50 to-white border border-emerald-200/80 shadow-xs flex items-center justify-between gap-4">
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl bg-emerald-500 text-white flex items-center justify-center shrink-0 shadow-sm">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.75" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-xs font-bold text-slate-900">Aplikasi Mobile ADR HRIS</h4>
                            <p class="text-[11px] text-slate-600 mt-0.5">
                                Gunakan smartphone Anda untuk presensi GPS, cek riwayat absensi, dan ajukan izin/cuti harian secara mandiri.
                            </p>
                        </div>
                    </div>
                    <div class="hidden sm:flex items-center gap-1.5 px-3 py-1 rounded-full bg-emerald-100/70 text-emerald-800 text-[10px] font-semibold shrink-0">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-ping"></span>
                        <span>Tersedia di Play Store & App Store</span>
                    </div>
                </div>
            </div>

            <!-- Right Column (1/3) -->
            <div class="space-y-6">
                <!-- Statistik Keterlambatan (Hanya jika berhak atas absensi) -->
                <div v-if="permissions?.attendances && chartData?.late?.labels?.length" class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-200">
                        <h3 class="font-bold text-slate-900">Distribusi Keterlambatan (30 Hari)</h3>
                    </div>
                    <div class="p-6">
                        <div style="height: 220px; position: relative;">
                            <canvas ref="lateCanvas"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Pengumuman Aktif Perusahaan (Dapat dilihat oleh semua karyawan & owner) -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <div class="w-2 h-2 rounded-full bg-emerald-500 animate-pulse"></div>
                            <h3 class="font-bold text-slate-900 text-sm">Pengumuman Sedang Tayang</h3>
                        </div>
                        <Link v-if="permissions?.announcements" :href="route('owner.announcements.index')" class="text-xs font-semibold text-primary-600 hover:text-primary-700">Semua &rarr;</Link>
                    </div>
                    <div class="p-4 space-y-3">
                        <Link
                            v-for="(ann, idx) in activeAnnouncements"
                            :key="idx"
                            :href="route('owner.announcements.show', ann.id)"
                            class="flex items-start gap-3 p-3 rounded-xl hover:bg-slate-50 transition-all border border-slate-100 group"
                        >
                            <div v-if="ann.image_url" class="w-12 h-12 rounded-lg overflow-hidden border border-slate-200 shrink-0 bg-slate-100 shadow-2xs">
                                <img :src="ann.image_url" :alt="ann.title" class="w-full h-full object-cover">
                            </div>
                            <div v-else class="w-12 h-12 rounded-lg border border-dashed border-slate-200 bg-slate-50 flex items-center justify-center text-slate-400 shrink-0 shadow-2xs">
                                <svg class="w-6 h-6 text-slate-300 group-hover:text-primary-500 transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                                </svg>
                            </div>
                            <div class="flex-1 min-w-0">
                                <h4 class="text-xs font-bold text-slate-900 group-hover:text-primary-600 transition-colors line-clamp-1">{{ ann.title }}</h4>
                                <p class="text-[11px] text-slate-500 mt-0.5 line-clamp-1">{{ ann.content?.replace(/<[^>]*>?/gm, '') }}</p>
                                <div class="mt-1 flex items-center gap-1.5 text-[10px] text-slate-400">
                                    <span v-if="ann.branch" class="text-blue-600 font-semibold">{{ ann.branch.name }}</span>
                                </div>
                            </div>
                        </Link>
                        <p v-if="activeAnnouncements.length === 0" class="text-xs text-slate-400 text-center py-3">
                            Tidak ada pengumuman aktif hari ini.
                        </p>
                    </div>
                </div>

                <!-- Hari Libur Mendatang Widget (Sangat bermanfaat bagi seluruh staf & manajemen) -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <span class="text-base">📅</span>
                            <h3 class="font-bold text-slate-900 text-sm">Hari Libur Mendatang</h3>
                        </div>
                        <Link v-if="permissions?.holidays" :href="route('owner.management.schedules.holidays.index')" class="text-xs font-semibold text-primary-600 hover:text-primary-700">Kelola &rarr;</Link>
                    </div>
                    <div class="p-4 space-y-2.5">
                        <div
                            v-for="holiday in upcomingHolidays"
                            :key="holiday.id"
                            class="p-3 rounded-xl bg-slate-50 border border-slate-200/70 flex items-center justify-between gap-3"
                        >
                            <div class="min-w-0">
                                <p class="text-xs font-bold text-slate-900 truncate">{{ holiday.name }}</p>
                                <p class="text-[11px] text-slate-500 mt-0.5">
                                    {{ holiday.start_date }}
                                    <span v-if="holiday.end_date && holiday.end_date !== holiday.start_date">
                                        s/d {{ holiday.end_date }}
                                    </span>
                                </p>
                            </div>
                            <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200 shrink-0">
                                {{ holiday.days_count }} Hari
                            </span>
                        </div>
                        <p v-if="!upcomingHolidays || upcomingHolidays.length === 0" class="text-xs text-slate-400 text-center py-3">
                            Belum ada jadwal hari libur terdekat.
                        </p>
                    </div>
                </div>

                <!-- Birthday Today -->
                <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                        <h3 class="font-bold text-slate-900 text-sm">Ulang Tahun Hari Ini</h3>
                        <span class="text-xs font-semibold px-2 py-0.5 bg-amber-100 text-amber-800 rounded-full">{{ birthdaysToday.length }}</span>
                    </div>
                    <div class="p-4 space-y-3">
                        <div
                            v-for="(b, idx) in birthdaysToday"
                            :key="idx"
                            class="flex items-center gap-3 p-2.5 rounded-xl bg-amber-50/50 border border-amber-100/70"
                        >
                            <div class="w-10 h-10 bg-amber-100 text-amber-800 rounded-xl flex items-center justify-center font-bold text-sm shrink-0">
                                {{ (b.name || 'K').charAt(0).toUpperCase() }}
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="font-bold text-slate-900 text-xs truncate">{{ b.name }}</p>
                                <p class="text-[11px] text-slate-500">{{ b.division?.name || 'Karyawan' }}</p>
                            </div>
                            <span class="text-xl" title="Selamat Ulang Tahun!">🎂</span>
                        </div>
                        <p v-if="birthdaysToday.length === 0" class="text-xs text-slate-400 text-center py-3">
                            Tidak ada karyawan yang berulang tahun hari ini.
                        </p>
                    </div>
                </div>

                <!-- Employees on Leave Today (Hanya jika berhak atas modul cuti) -->
                <div v-if="permissions?.leaves" class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
                    <div class="px-6 py-4 border-b border-slate-200 flex items-center justify-between">
                        <h3 class="font-bold text-slate-900 text-sm">Karyawan Cuti Hari Ini</h3>
                        <span class="text-xs font-semibold px-2 py-0.5 bg-indigo-100 text-indigo-800 rounded-full">{{ leavesToday.length }}</span>
                    </div>
                    <div class="p-4 space-y-3">
                        <div
                            v-for="(leave, idx) in leavesToday"
                            :key="idx"
                            class="flex items-center gap-3 p-2.5 rounded-xl bg-indigo-50/50 border border-indigo-100/70"
                        >
                            <div class="w-10 h-10 bg-indigo-100 text-indigo-800 rounded-xl flex items-center justify-center font-bold text-sm shrink-0">
                                {{ (leave.employee?.name || 'K').charAt(0).toUpperCase() }}
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="font-bold text-slate-900 text-xs truncate">{{ leave.employee?.name || 'Karyawan' }}</p>
                                <p class="text-[11px] text-slate-500">{{ leave.employee?.division?.name || 'Divisi' }}</p>
                            </div>
                            <span class="badge badge-info text-[10px]">
                                {{ leave.leave_category?.name || 'Cuti' }}
                            </span>
                        </div>
                        <p v-if="leavesToday.length === 0" class="text-xs text-slate-400 text-center py-3">
                            Tidak ada karyawan yang cuti hari ini.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
