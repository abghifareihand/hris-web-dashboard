<script setup>
import { ref, onMounted, onUnmounted, computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const appName = computed(() => page.props.appName || 'Absensi Gaji');
const authUser = computed(() => page.props.auth?.user);

const loginUrl = computed(() => {
    if (!authUser.value) {
        return route('login');
    }
    if (authUser.value.role === 'admin') {
        return route('admin.dashboard');
    }
    return route('owner.dashboard');
});

const scrolled = ref(false);
const mobileMenuOpen = ref(false);
const activeFaq = ref(null);
const activeSection = ref('beranda');
let scrollSpyLockTimeout = null;
const isProgrammaticScroll = ref(false);

const navItems = [
    { id: 'beranda', label: 'Beranda' },
    { id: 'fitur', label: 'Fitur' },
    { id: 'tentang', label: 'Tentang' },
    { id: 'harga', label: 'Harga' },
    { id: 'kontak', label: 'Kontak' },
];

const updateActiveSection = () => {
    if (isProgrammaticScroll.value) {
        return;
    }

    const nearBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 80;
    if (nearBottom) {
        activeSection.value = 'kontak';
        return;
    }

    const offset = 140;
    for (let i = navItems.length - 1; i >= 0; i--) {
        const el = document.getElementById(navItems[i].id);
        if (el && el.getBoundingClientRect().top <= offset) {
            activeSection.value = navItems[i].id;
            return;
        }
    }

    activeSection.value = 'beranda';
};

const scrollToSection = (id) => {
    mobileMenuOpen.value = false;
    activeSection.value = id;

    const el = document.getElementById(id);
    if (!el) {
        return;
    }

    isProgrammaticScroll.value = true;
    clearTimeout(scrollSpyLockTimeout);
    scrollSpyLockTimeout = setTimeout(() => {
        isProgrammaticScroll.value = false;
    }, 700);

    const navbarHeight = 76;
    const top = el.getBoundingClientRect().top + window.scrollY - navbarHeight;
    window.scrollTo({
        top: Math.max(0, top),
        behavior: 'smooth',
    });
};

const handleScroll = () => {
    scrolled.value = window.scrollY > 20;
    updateActiveSection();
};

onMounted(() => {
    const hashId = window.location.hash?.replace('#', '');
    if (hashId && navItems.some((item) => item.id === hashId)) {
        activeSection.value = hashId;
    }
    handleScroll();
    window.addEventListener('scroll', handleScroll, { passive: true });
});

onUnmounted(() => {
    clearTimeout(scrollSpyLockTimeout);
    window.removeEventListener('scroll', handleScroll);
});

const toggleFaq = (index) => {
    activeFaq.value = activeFaq.value === index ? null : index;
};

const plans = [
    {
        name: 'Starter',
        slug: 'starter',
        description: 'Gratis 1 bulan pertama untuk UMKM & tim awal. Setelah habis, berlaku batas kuota dasar.',
        price: 'Gratis',
        period: '/1 bulan pertama',
        features: [
            'Maksimal 5 karyawan',
            'Maksimal 1 cabang & 1 shift',
            'Maksimal 2 divisi & 2 jabatan',
            'Absensi GPS & foto selfie',
            'Akses aplikasi mobile karyawan',
        ],
        popular: false,
    },
    {
        name: 'Professional',
        slug: 'professional',
        description: 'Cukup 1 langganan untuk satu perusahaan (akun Owner), sudah termasuk hingga 30 karyawan.',
        price: 'Rp 30.000',
        period: '/bulan',
        features: [
            'Cabang, divisi, jabatan & shift tanpa batas',
            'Sudah termasuk hingga 30 akun karyawan',
            'Tambah karyawan ekstra Rp 2.000/akun',
            'Payroll otomatis, PPh 21 TER, BPJS & slip F4',
            'Export laporan HR & Finance lengkap',
        ],
        popular: true,
    },
    {
        name: 'Enterprise',
        slug: 'enterprise',
        badge: 'Segera Hadir',
        description: 'Untuk perusahaan skala besar atau yang membutuhkan penyesuaian khusus.',
        price: 'Custom',
        period: '',
        features: [
            'Semua fitur paket Professional',
            'Penawaran harga khusus untuk 100+ karyawan',
            'Bantuan setup & migrasi data karyawan',
            'Opsi penyesuaian laporan & fitur kustom',
            'Dukungan prioritas via Email & WhatsApp',
        ],
        popular: false,
    },
];

const faqs = [
    {
        q: 'Apakah data saya aman di Absensi Gaji?',
        a: 'Ya, keamanan data adalah prioritas utama kami. Semua data dienkripsi dengan standar industri (AES-256) dan kami menggunakan server dengan sertifikasi ISO 27001. Kami juga melakukan backup harian dan memiliki disaster recovery plan.',
    },
    {
        q: 'Bagaimana cara migrasi dari sistem payroll lama?',
        a: 'Kami menyediakan fitur import data via Excel/CSV untuk data karyawan. Tim kami juga siap membantu proses migrasi untuk paket Professional dan Enterprise. Proses migrasi biasanya selesai dalam 1-3 hari kerja.',
    },
    {
        q: 'Apakah sistem sudah sesuai regulasi pajak Indonesia?',
        a: 'Ya, sistem sudah terintegrasi dengan perhitungan PPh 21 menggunakan metode Tarif Efektif Rata-rata (TER) sesuai PMK terbaru, BPJS Kesehatan & Ketenagakerjaan, serta regulasi ketenagakerjaan Indonesia lainnya. Kami update sistem secara berkala mengikuti perubahan regulasi.',
    },
    {
        q: 'Apakah ada mobile app untuk karyawan?',
        a: 'Ya, kami menyediakan aplikasi mobile untuk karyawan (Android & iOS). Karyawan bisa melakukan clock in/out dengan GPS dan selfie, ajukan cuti, lihat slip gaji, dan ajukan reimbursement langsung dari HP mereka.',
    },
    {
        q: 'Bagaimana dukungan pelanggan di Absensi Gaji?',
        a: 'Semua paket mendapat dukungan email melalui support@absensigaji.com. Paket Professional mendapat prioritas response time, dan Enterprise mendapat dedicated account manager. Tim support kami 100% berbahasa Indonesia.',
    },
];
</script>

<template>
    <Head title="Beranda" />

    <div class="font-sans antialiased bg-white text-secondary-900 selection:bg-primary-500 selection:text-white">
        <!-- Navbar -->
        <nav
            :class="scrolled ? 'bg-white/90 backdrop-blur-md shadow-xs border-b border-slate-200/80' : 'bg-white/60 backdrop-blur-xs border-b border-slate-200/40'"
            class="fixed top-0 left-0 right-0 z-50 transition-all duration-300"
        >
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between h-20">
                    <!-- Logo -->
                    <Link href="/" class="flex items-center gap-2.5 group">
                        <img src="/images/logo/logo.png" alt="HRIS Logo" class="w-10 h-10 object-contain rounded-xl shadow-xs transition-transform duration-200 group-hover:scale-105" />
                        <span class="text-xl font-bold text-slate-900 tracking-tight transition-colors">
                            {{ appName }}
                        </span>
                    </Link>

                    <!-- Desktop Menu -->
                    <div class="hidden lg:flex items-center gap-8">
                        <a
                            v-for="item in navItems"
                            :key="item.id"
                            :href="`#${item.id}`"
                            @click.prevent="scrollToSection(item.id)"
                            :class="[
                                activeSection === item.id
                                    ? 'text-emerald-600 font-semibold'
                                    : 'text-slate-600 hover:text-emerald-600 font-medium'
                            ]"
                            class="relative py-1.5 transition-colors duration-200 text-[15px]"
                        >
                            {{ item.label }}
                            <span
                                :class="activeSection === item.id ? 'scale-x-100 opacity-100' : 'scale-x-0 opacity-0'"
                                class="absolute bottom-0 left-0 right-0 h-0.5 bg-emerald-600 rounded-full origin-center transition-all duration-200"
                            ></span>
                        </a>
                    </div>

                    <!-- Desktop CTA -->
                    <div class="hidden lg:flex items-center">
                        <Link
                            :href="loginUrl"
                            class="inline-flex items-center justify-center font-semibold text-sm py-2.5 px-7 min-w-[110px] rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm shadow-emerald-600/30 transition-all duration-200 hover:-translate-y-0.5 active:translate-y-0 text-center"
                        >
                            {{ authUser ? 'Dashboard' : 'Login' }}
                        </Link>
                    </div>

                    <!-- Mobile Menu Button -->
                    <button
                        type="button"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                        class="lg:hidden p-2 text-slate-700 hover:text-slate-900 focus:outline-none"
                    >
                        <svg v-if="!mobileMenuOpen" class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
                        </svg>
                        <svg v-else class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <!-- Mobile Menu Dropdown -->
                <div
                    v-if="mobileMenuOpen"
                    class="lg:hidden bg-white/95 backdrop-blur-md rounded-2xl shadow-xl border border-slate-200/80 p-5 mb-4 transition-all"
                >
                    <div class="flex flex-col gap-2">
                        <a
                            v-for="item in navItems"
                            :key="item.id"
                            :href="`#${item.id}`"
                            @click.prevent="scrollToSection(item.id)"
                            :class="[
                                activeSection === item.id
                                    ? 'text-emerald-600 font-semibold border-emerald-600'
                                    : 'text-slate-700 hover:text-emerald-600 font-medium border-transparent'
                            ]"
                            class="w-fit py-1.5 border-b-2 transition-colors text-[15px]"
                        >
                            {{ item.label }}
                        </a>
                        <hr class="border-slate-200 my-1.5">
                        <Link
                            :href="loginUrl"
                            class="w-full flex items-center justify-center font-semibold text-sm py-2.5 px-4 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm shadow-emerald-600/30 transition-colors"
                        >
                            {{ authUser ? 'Dashboard' : 'Login' }}
                        </Link>
                    </div>
                </div>
            </div>
        </nav>

        <!-- Hero Section -->
        <section id="beranda" class="bg-gradient-to-b from-white via-slate-50/70 to-white min-h-[90vh] lg:min-h-screen flex items-center pt-28 pb-16 lg:pt-32 lg:pb-20 relative overflow-hidden">
            <!-- Modern Ambient Glow Decorations (Soft, Clean, No Stars) -->
            <div class="absolute inset-0 overflow-hidden pointer-events-none">
                <div class="absolute -top-32 left-1/2 -translate-x-1/2 w-[700px] h-[350px] bg-gradient-to-b from-emerald-100/50 via-teal-50/30 to-transparent rounded-full blur-3xl"></div>
                <div class="absolute top-1/4 -left-20 w-80 h-80 bg-emerald-100/30 rounded-full blur-3xl"></div>
                <div class="absolute top-1/3 -right-20 w-96 h-96 bg-teal-100/30 rounded-full blur-3xl"></div>
            </div>

            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-12 lg:py-16 relative z-10 w-full">
                <div class="grid lg:grid-cols-2 gap-12 lg:gap-14 items-center">
                    <!-- Left Content -->
                    <div>
                        <!-- Pill Badge -->
                        <div class="inline-flex items-center gap-2.5 bg-emerald-50/90 border border-emerald-200/80 rounded-full px-4 py-1.5 mb-6 shadow-2xs backdrop-blur-xs">
                            <span class="relative flex h-2 w-2">
                                <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
                                <span class="relative inline-flex rounded-full h-2 w-2 bg-emerald-500"></span>
                            </span>
                            <span class="text-xs font-semibold text-emerald-800 tracking-wide uppercase">Platform HRIS &amp; Payroll Terpadu</span>
                        </div>

                        <!-- Headline -->
                        <h1 class="text-4xl sm:text-5xl lg:text-6xl font-black text-slate-900 tracking-tight leading-[1.12] mb-6">
                            Kelola Gaji & HR<br class="hidden sm:inline" />
                            <span class="bg-gradient-to-r from-emerald-600 via-teal-600 to-emerald-500 bg-clip-text text-transparent">Jadi Lebih Mudah</span>
                        </h1>

                        <!-- Subtitle -->
                        <p class="text-base sm:text-lg text-slate-600 mb-8 max-w-xl leading-relaxed">
                            Solusi lengkap penggajian otomatis, kalkulasi PPh 21 TER, BPJS, absensi GPS selfie, dan manajemen cuti online. Digunakan oleh <strong class="text-slate-900 font-bold">500+ perusahaan</strong> di Indonesia.
                        </p>

                        <!-- Mobile App Download Badges -->
                        <div class="flex flex-wrap items-center gap-3.5 mb-8">
                            <!-- Google Play -->
                            <a
                                href="https://www.adrprogramming.com/"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-3 min-w-[144px] bg-slate-900 hover:bg-slate-800 text-white py-2.5 px-4 rounded-xl transition-all duration-200 shadow-md shadow-slate-900/10 hover:shadow-lg hover:-translate-y-0.5 border border-slate-800 group"
                            >
                                <div class="w-6 h-6 flex items-center justify-center flex-shrink-0">
                                    <svg class="w-5 h-5 flex-shrink-0" viewBox="0 0 24 24" fill="currentColor">
                                        <path d="M3.609 1.814L13.792 12 3.61 22.186a.996.996 0 0 1-.61-.92V2.734a1 1 0 0 1 .609-.92z" fill="#4285F4"/>
                                        <path d="M14.499 12.707l2.302 2.302-10.937 6.333 8.635-8.635z" fill="#FBBC04"/>
                                        <path d="M5.864 2.658L16.8 9.99l-2.302 2.302-8.634-8.634z" fill="#EA4335"/>
                                        <path d="M17.698 10.509l2.807 1.626a1 1 0 0 1 0 1.73l-2.808 1.626L15.206 12l2.492-2.491z" fill="#34A853"/>
                                    </svg>
                                </div>
                                <div class="text-left">
                                    <div class="text-[10px] text-slate-400 font-medium leading-tight tracking-wider">DOWNLOAD DI</div>
                                    <div class="text-xs font-bold text-white tracking-wide">Google Play</div>
                                </div>
                            </a>

                            <!-- App Store -->
                            <a
                                href="https://www.adrprogramming.com/"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-3 min-w-[144px] bg-slate-900 hover:bg-slate-800 text-white py-2.5 px-4 rounded-xl transition-all duration-200 shadow-md shadow-slate-900/10 hover:shadow-lg hover:-translate-y-0.5 border border-slate-800 group"
                            >
                                <div class="w-6 h-6 flex items-center justify-center flex-shrink-0">
                                    <svg class="w-5 h-5 flex-shrink-0 fill-current text-white" viewBox="0 0 24 24">
                                        <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 6.37c.63-.78 1.06-1.86.94-2.95-1 .04-2.19.67-2.88 1.48-.56.64-1.05 1.74-.92 2.81 1.11.09 2.24-.58 2.86-1.34z"/>
                                    </svg>
                                </div>
                                <div class="text-left">
                                    <div class="text-[10px] text-slate-400 font-medium leading-tight tracking-wider">DOWNLOAD DI</div>
                                    <div class="text-xs font-bold text-white tracking-wide">App Store</div>
                                </div>
                            </a>
                        </div>

                        <!-- Trust Checkmarks -->
                        <div class="flex flex-wrap items-center gap-6 text-xs sm:text-sm font-medium text-slate-600">
                            <div class="flex items-center gap-2">
                                <div class="w-5 h-5 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600 flex-shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </div>
                                Tanpa kartu kredit
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-5 h-5 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600 flex-shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </div>
                                Setup 5 menit
                            </div>
                            <div class="flex items-center gap-2">
                                <div class="w-5 h-5 rounded-full bg-emerald-100 flex items-center justify-center text-emerald-600 flex-shrink-0">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                </div>
                                Support Indonesia
                            </div>
                        </div>
                    </div>

                    <!-- Right - Custom Tailored Native Dashboard Showcase -->
                    <div class="relative lg:pl-2">
                        <!-- Soft Ambient Glow behind card -->
                        <div class="absolute -inset-3 bg-gradient-to-tr from-emerald-500/20 via-teal-400/20 to-sky-400/20 rounded-3xl blur-2xl opacity-70"></div>

                        <!-- Top Floating Pill -->
                        <div class="hidden sm:inline-flex absolute -top-3.5 right-4 z-20 bg-white/95 backdrop-blur-md rounded-full px-3 py-1 border border-emerald-200/80 shadow-md items-center gap-2 text-[11px] font-semibold text-emerald-800">
                            <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                            PPh 21 TER Otomatis (PMK Terbaru)
                        </div>

                        <!-- Main Showcase Card Frame -->
                        <div class="relative bg-white rounded-2xl shadow-2xl shadow-slate-900/10 border border-slate-200/90 overflow-hidden ring-1 ring-slate-900/5 group transition-all duration-300 hover:shadow-slate-900/20">
                            <!-- Minimalist Slim Window Header -->
                            <div class="bg-slate-50/90 backdrop-blur-xs px-4 py-2.5 flex items-center justify-between border-b border-slate-200/70">
                                <div class="flex items-center gap-2">
                                    <div class="w-2.5 h-2.5 rounded-full bg-rose-400"></div>
                                    <div class="w-2.5 h-2.5 rounded-full bg-amber-400"></div>
                                    <div class="w-2.5 h-2.5 rounded-full bg-emerald-400"></div>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <span class="inline-flex items-center gap-1 text-[10px] font-semibold text-emerald-700 bg-emerald-50 px-2.5 py-0.5 rounded-full border border-emerald-200/80">
                                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                                        Live
                                    </span>
                                </div>
                            </div>

                            <!-- Dashboard Body Content -->
                            <div class="p-4 sm:p-5 bg-slate-50/50 space-y-3.5">
                                <!-- Approval Alert Notification Banner -->
                                <div class="bg-amber-50/80 border border-amber-200/80 rounded-xl p-3 flex items-center justify-between shadow-2xs">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-7 h-7 rounded-lg bg-amber-500 text-white flex items-center justify-center shrink-0 shadow-2xs">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-xs font-bold text-amber-950 leading-tight">3 Pengajuan Menunggu Persetujuan</div>
                                            <div class="text-[10px] text-amber-700 font-medium truncate mt-0.5">Cuti (1) • Lembur (1) • Klaim Biaya (1)</div>
                                        </div>
                                    </div>
                                    <span class="text-[10px] font-bold text-amber-900 bg-amber-100 px-2.5 py-1 rounded-md shrink-0">Tinjau →</span>
                                </div>

                                <!-- 3 Metric Cards Grid -->
                                <div class="grid grid-cols-3 gap-2.5 sm:gap-3">
                                    <!-- Total Karyawan -->
                                    <div class="bg-white p-3 sm:p-3.5 rounded-xl border border-slate-200/80 shadow-2xs">
                                        <div class="flex items-center justify-between mb-1">
                                            <span class="text-[11px] font-medium text-slate-500">Total Karyawan</span>
                                            <div class="w-6 h-6 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                            </div>
                                        </div>
                                        <div class="text-lg sm:text-xl font-black text-slate-900 tracking-tight">26 <span class="text-xs font-normal text-slate-500">Org</span></div>
                                        <div class="text-[10px] font-semibold text-emerald-600 mt-0.5">↑ +1 bulan ini</div>
                                    </div>

                                    <!-- Hadir Hari Ini -->
                                    <div class="bg-white p-3 sm:p-3.5 rounded-xl border border-slate-200/80 shadow-2xs">
                                        <div class="flex items-center justify-between mb-1">
                                            <span class="text-[11px] font-medium text-slate-500">Kehadiran Hari Ini</span>
                                            <div class="w-6 h-6 rounded-lg bg-teal-50 text-teal-600 flex items-center justify-center">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            </div>
                                        </div>
                                        <div class="text-lg sm:text-xl font-black text-teal-600 tracking-tight">96.2%</div>
                                        <div class="text-[10px] font-medium text-slate-500 mt-0.5">25 Hadir • 1 Cuti</div>
                                    </div>

                                    <!-- Estimasi Payroll -->
                                    <div class="bg-white p-3 sm:p-3.5 rounded-xl border border-slate-200/80 shadow-2xs">
                                        <div class="flex items-center justify-between mb-1">
                                            <span class="text-[11px] font-medium text-slate-500">Estimasi Payroll</span>
                                            <div class="w-6 h-6 rounded-lg bg-sky-50 text-sky-600 flex items-center justify-center">
                                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                            </div>
                                        </div>
                                        <div class="text-lg sm:text-xl font-black text-slate-900 tracking-tight">Rp 240,2Jt</div>
                                        <div class="text-[10px] font-semibold text-emerald-600 mt-0.5">✓ PPh 21 & BPJS Siap</div>
                                    </div>
                                </div>

                                <!-- Attendance Chart + Live Feeds Split Row -->
                                <div class="grid grid-cols-1 sm:grid-cols-5 gap-3">
                                    <!-- Left (3 cols): Weekly Attendance Chart -->
                                    <div class="sm:col-span-3 bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-2xs">
                                        <div class="flex items-center justify-between mb-2">
                                            <div>
                                                <div class="text-xs font-bold text-slate-800">Trend Kehadiran GPS</div>
                                                <div class="text-[10px] text-slate-400">Akurasi selfie & radius kantor</div>
                                            </div>
                                            <span class="text-[10px] font-semibold text-slate-500 bg-slate-100 px-2 py-0.5 rounded">7 Hari</span>
                                        </div>
                                        <div class="h-24 bg-gradient-to-b from-slate-50 to-slate-100/50 rounded-lg p-2.5 flex items-end justify-between gap-2.5 border border-slate-100">
                                            <div class="flex-1 flex flex-col items-center gap-1 h-full justify-end">
                                                <span class="text-[9px] font-semibold text-slate-500">96%</span>
                                                <div class="w-full max-w-[28px] bg-emerald-400/80 rounded-t-sm h-[72%]"></div>
                                                <span class="text-[9px] font-medium text-slate-400">Sen</span>
                                            </div>
                                            <div class="flex-1 flex flex-col items-center gap-1 h-full justify-end">
                                                <span class="text-[9px] font-semibold text-slate-500">98%</span>
                                                <div class="w-full max-w-[28px] bg-emerald-500 rounded-t-sm h-[88%]"></div>
                                                <span class="text-[9px] font-medium text-slate-400">Sel</span>
                                            </div>
                                            <div class="flex-1 flex flex-col items-center gap-1 h-full justify-end">
                                                <span class="text-[9px] font-semibold text-slate-500">97%</span>
                                                <div class="w-full max-w-[28px] bg-emerald-500 rounded-t-sm h-[82%]"></div>
                                                <span class="text-[9px] font-medium text-slate-400">Rab</span>
                                            </div>
                                            <div class="flex-1 flex flex-col items-center gap-1 h-full justify-end">
                                                <span class="text-[9px] font-semibold text-slate-500">95%</span>
                                                <div class="w-full max-w-[28px] bg-emerald-400/80 rounded-t-sm h-[68%]"></div>
                                                <span class="text-[9px] font-medium text-slate-400">Kam</span>
                                            </div>
                                            <div class="flex-1 flex flex-col items-center gap-1 h-full justify-end">
                                                <span class="text-[9px] font-bold text-emerald-700">100%</span>
                                                <div class="w-full max-w-[28px] bg-gradient-to-t from-emerald-600 to-teal-500 rounded-t-sm h-[96%] shadow-xs"></div>
                                                <span class="text-[9px] font-bold text-emerald-700">Jum</span>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Right (2 cols): Live Clock-In Activity -->
                                    <div class="sm:col-span-2 bg-white p-3 rounded-xl border border-slate-200/80 shadow-2xs flex flex-col justify-between">
                                        <div class="flex items-center justify-between mb-1.5">
                                            <span class="text-xs font-bold text-slate-800">Absensi Terkini</span>
                                            <span class="text-[9px] font-bold text-emerald-600 bg-emerald-50 px-1.5 py-0.5 rounded">Real-Time</span>
                                        </div>
                                        <div class="space-y-2">
                                            <div class="flex items-center gap-2 p-1.5 rounded-lg bg-slate-50/70 border border-slate-100">
                                                <div class="w-6 h-6 rounded-full bg-emerald-100 text-emerald-700 flex items-center justify-center font-bold text-[10px] shrink-0">
                                                    AF
                                                </div>
                                                <div class="min-w-0 flex-1">
                                                    <div class="text-[11px] font-semibold text-slate-800 truncate">Abghi Fareihan</div>
                                                    <div class="text-[9px] text-emerald-600 font-medium">Clock In 08:58 • Selfie ✓</div>
                                                </div>
                                            </div>
                                            <div class="flex items-center gap-2 p-1.5 rounded-lg bg-slate-50/70 border border-slate-100">
                                                <div class="w-6 h-6 rounded-full bg-teal-100 text-teal-700 flex items-center justify-center font-bold text-[10px] shrink-0">
                                                    BS
                                                </div>
                                                <div class="min-w-0 flex-1">
                                                    <div class="text-[11px] font-semibold text-slate-800 truncate">Budi Santoso</div>
                                                    <div class="text-[9px] text-teal-600 font-medium">Clock In 08:55 • Kantor ✓</div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Floating Live Toast Badge -->
                        <div class="hidden sm:flex absolute -bottom-5 -left-5 z-20 bg-white/95 backdrop-blur-md rounded-xl p-3 border border-slate-200/80 shadow-xl items-center gap-3 ring-1 ring-slate-900/5 animate-float">
                            <div class="w-9 h-9 rounded-lg bg-emerald-500 text-white flex items-center justify-center shadow-xs flex-shrink-0">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <div>
                                <div class="text-xs font-bold text-slate-900">Payroll Otomatis Siap</div>
                                <div class="text-[11px] text-slate-500">Slip gaji PDF otomatis tersedia di Web &amp; Mobile App</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Stats Section -->
        <section class="py-12 bg-white border-y border-slate-200/70">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="grid grid-cols-2 md:grid-cols-4 gap-8">
                    <div class="text-center">
                        <div class="text-3xl md:text-4xl font-extrabold text-slate-900 mb-1 tracking-tight">500+</div>
                        <div class="text-slate-500 text-xs sm:text-sm font-medium uppercase tracking-wider">Perusahaan Aktif</div>
                    </div>
                    <div class="text-center">
                        <div class="text-3xl md:text-4xl font-extrabold text-slate-900 mb-1 tracking-tight">50.000+</div>
                        <div class="text-slate-500 text-xs sm:text-sm font-medium uppercase tracking-wider">Karyawan Dikelola</div>
                    </div>
                    <div class="text-center">
                        <div class="text-3xl md:text-4xl font-extrabold text-emerald-600 mb-1 tracking-tight">99.9%</div>
                        <div class="text-slate-500 text-xs sm:text-sm font-medium uppercase tracking-wider">Uptime Server</div>
                    </div>
                    <div class="text-center">
                        <div class="text-3xl md:text-4xl font-extrabold text-slate-900 mb-1 tracking-tight">4.8/5</div>
                        <div class="text-slate-500 text-xs sm:text-sm font-medium uppercase tracking-wider">Rating Pengguna</div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Video Demo Section -->
        <section class="py-16 lg:py-24 bg-white">
            <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center mb-10">
                    <span class="inline-flex items-center gap-2 bg-danger-100 text-danger-700 text-sm font-semibold px-4 py-2 rounded-full mb-4">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M23.498 6.186a3.016 3.016 0 0 0-2.122-2.136C19.505 3.545 12 3.545 12 3.545s-7.505 0-9.377.505A3.017 3.017 0 0 0 .502 6.186C0 8.07 0 12 0 12s0 3.93.502 5.814a3.016 3.016 0 0 0 2.122 2.136c1.871.505 9.376.505 9.376.505s7.505 0 9.377-.505a3.015 3.015 0 0 0 2.122-2.136C24 15.93 24 12 24 12s0-3.93-.502-5.814zM9.545 15.568V8.432L15.818 12l-6.273 3.568z"/>
                        </svg>
                        Video Demo
                    </span>
                    <h2 class="text-3xl md:text-4xl font-bold text-secondary-900 mb-4">
                        Demo Aplikasi
                    </h2>
                    <p class="text-lg text-secondary-600 max-w-2xl mx-auto">
                        Tonton demo lengkap fitur-fitur Absensi Gaji dan cara penggunaannya
                    </p>
                </div>

                <div class="relative rounded-2xl overflow-hidden shadow-2xl bg-secondary-900">
                    <div class="aspect-video">
                        <iframe
                            src="https://www.youtube.com/embed/fOK4I0fk8Wg"
                            title="Absensi Gaji Demo - Event dan Cara Pakainya"
                            frameborder="0"
                            allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                            referrerpolicy="strict-origin-when-cross-origin"
                            allowfullscreen
                            class="w-full h-full"
                        ></iframe>
                    </div>
                </div>
            </div>
        </section>

        <!-- Features Section -->
        <section id="fitur" class="py-20 lg:py-32 bg-slate-50/50 border-t border-slate-100">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-3xl mx-auto mb-16">
                    <span class="inline-block bg-primary-100 text-primary-700 text-sm font-semibold px-4 py-1.5 rounded-full mb-4">Fitur Lengkap</span>
                    <h2 class="text-3xl md:text-4xl font-bold text-secondary-900 mb-4">
                        Semua yang Anda Butuhkan<br>dalam Satu Platform
                    </h2>
                    <p class="text-lg text-secondary-600">
                        Fitur lengkap untuk mengelola HR dan payroll perusahaan Anda dengan efisien. Hemat waktu hingga 80%.
                    </p>
                </div>

                <div class="grid md:grid-cols-2 lg:grid-cols-4 gap-6">
                    <!-- Feature 1: Payroll -->
                    <div class="bg-white rounded-2xl p-6 border border-secondary-100 hover:border-primary-200 hover:shadow-lg transition-all group">
                        <div class="w-14 h-14 bg-accent-50 rounded-2xl flex items-center justify-center mb-5 group-hover:bg-accent-500 transition-colors">
                            <svg class="w-7 h-7 text-accent-600 group-hover:text-white transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                        </div>
                        <h3 class="text-lg font-semibold text-secondary-900 mb-2">Payroll Otomatis</h3>
                        <p class="text-secondary-600 text-sm">Hitung gaji, PPh 21 TER, BPJS TK & Kesehatan, THR, lembur dalam hitungan menit.</p>
                    </div>

                    <!-- Feature 2: Kehadiran GPS -->
                    <div class="bg-white rounded-2xl p-6 border border-secondary-100 hover:border-primary-200 hover:shadow-lg transition-all group">
                        <div class="w-14 h-14 bg-success-50 rounded-2xl flex items-center justify-center mb-5 group-hover:bg-success-500 transition-colors">
                            <svg class="w-7 h-7 text-success-600 group-hover:text-white transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </div>
                        <h3 class="text-lg font-semibold text-secondary-900 mb-2">Kehadiran GPS</h3>
                        <p class="text-secondary-600 text-sm">Clock in/out dengan GPS, selfie, validasi radius kantor. Support multiple lokasi.</p>
                    </div>

                    <!-- Feature 3: Absensi Foto Selfie -->
                    <div class="bg-white rounded-2xl p-6 border border-secondary-100 hover:border-primary-200 hover:shadow-lg transition-all group">
                        <div class="w-14 h-14 bg-info-50 rounded-2xl flex items-center justify-center mb-5 group-hover:bg-info-500 transition-colors">
                            <svg class="w-7 h-7 text-info-600 group-hover:text-white transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/>
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/>
                            </svg>
                        </div>
                        <h3 class="text-lg font-semibold text-secondary-900 mb-2">Absensi Foto Selfie</h3>
                        <p class="text-secondary-600 text-sm">Bukti kehadiran autentik dengan pengambilan foto kamera langsung saat clock in dan clock out.</p>
                    </div>

                    <!-- Feature 4: Manajemen Cuti -->
                    <div class="bg-white rounded-2xl p-6 border border-secondary-100 hover:border-primary-200 hover:shadow-lg transition-all group">
                        <div class="w-14 h-14 bg-warning-50 rounded-2xl flex items-center justify-center mb-5 group-hover:bg-warning-500 transition-colors">
                            <svg class="w-7 h-7 text-warning-600 group-hover:text-white transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <h3 class="text-lg font-semibold text-secondary-900 mb-2">Manajemen Cuti</h3>
                        <p class="text-secondary-600 text-sm">Pengajuan online, approval workflow, tracking saldo cuti real-time.</p>
                    </div>

                    <!-- Feature 5: Employee Database -->
                    <div class="bg-white rounded-2xl p-6 border border-secondary-100 hover:border-primary-200 hover:shadow-lg transition-all group">
                        <div class="w-14 h-14 bg-primary-100 rounded-2xl flex items-center justify-center mb-5 group-hover:bg-primary-500 transition-colors">
                            <svg class="w-7 h-7 text-primary-600 group-hover:text-white transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                        </div>
                        <h3 class="text-lg font-semibold text-secondary-900 mb-2">Employee Database</h3>
                        <p class="text-secondary-600 text-sm">Data karyawan lengkap, dokumen, kontrak, riwayat karir dalam satu tempat.</p>
                    </div>

                    <!-- Feature 6: Slip Gaji Digital -->
                    <div class="bg-white rounded-2xl p-6 border border-secondary-100 hover:border-primary-200 hover:shadow-lg transition-all group">
                        <div class="w-14 h-14 bg-danger-50 rounded-2xl flex items-center justify-center mb-5 group-hover:bg-danger-500 transition-colors">
                            <svg class="w-7 h-7 text-danger-600 group-hover:text-white transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                            </svg>
                        </div>
                        <h3 class="text-lg font-semibold text-secondary-900 mb-2">Slip Gaji Digital</h3>
                        <p class="text-secondary-600 text-sm">Generate slip gaji PDF otomatis. Karyawan akses via mobile app.</p>
                    </div>

                    <!-- Feature 7: Mobile App -->
                    <div class="bg-gradient-to-br from-emerald-50/80 via-teal-50/50 to-white rounded-2xl p-6 border-2 border-emerald-200 hover:border-emerald-300 hover:shadow-lg transition-all group relative overflow-hidden">
                        <div class="absolute top-2 right-2">
                            <span class="bg-emerald-600 text-white text-[10px] font-bold px-2 py-1 rounded-full uppercase tracking-wider">LIVE DI STORES</span>
                        </div>
                        <div class="w-14 h-14 bg-emerald-100 rounded-2xl flex items-center justify-center mb-5 group-hover:bg-emerald-600 transition-colors">
                            <svg class="w-7 h-7 text-emerald-600 group-hover:text-white transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/>
                            </svg>
                        </div>
                        <h3 class="text-lg font-semibold text-slate-900 mb-2">Mobile App</h3>
                        <p class="text-slate-600 text-sm mb-4">Aplikasi karyawan untuk Android & iOS. Absensi GPS, foto selfie, cuti, dan payslip langsung dari smartphone.</p>
                        <div class="flex flex-wrap gap-2">
                            <a
                                href="https://www.adrprogramming.com/"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-2 bg-slate-900 hover:bg-black text-white text-xs font-semibold py-2 px-3.5 rounded-lg transition-colors"
                            >
                                <svg class="w-4 h-4" viewBox="0 0 24 24" fill="currentColor">
                                    <path d="M3.609 1.814L13.792 12 3.61 22.186a.996.996 0 0 1-.61-.92V2.734a1 1 0 0 1 .609-.92z" fill="#4285F4"/>
                                    <path d="M14.499 12.707l2.302 2.302-10.937 6.333 8.635-8.635z" fill="#FBBC04"/>
                                    <path d="M5.864 2.658L16.8 9.99l-2.302 2.302-8.634-8.634z" fill="#EA4335"/>
                                    <path d="M17.698 10.509l2.807 1.626a1 1 0 0 1 0 1.73l-2.808 1.626L15.206 12l2.492-2.491z" fill="#34A853"/>
                                </svg>
                                Google Play
                            </a>
                            <a
                                href="https://www.adrprogramming.com/"
                                target="_blank"
                                rel="noopener"
                                class="inline-flex items-center gap-2 bg-slate-900 hover:bg-black text-white text-xs font-semibold py-2 px-3.5 rounded-lg transition-colors"
                            >
                                <svg class="w-4 h-4 fill-current text-white" viewBox="0 0 24 24">
                                    <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 6.37c.63-.78 1.06-1.86.94-2.95-1 .04-2.19.67-2.88 1.48-.56.64-1.05 1.74-.92 2.81 1.11.09 2.24-.58 2.86-1.34z"/>
                                </svg>
                                App Store
                            </a>
                        </div>
                    </div>

                    <!-- Feature 8: Kasbon & Reimbursement -->
                    <div class="bg-white rounded-2xl p-6 border border-secondary-100 hover:border-primary-200 hover:shadow-lg transition-all group">
                        <div class="w-14 h-14 bg-primary-100 rounded-2xl flex items-center justify-center mb-5 group-hover:bg-primary-500 transition-colors">
                            <svg class="w-7 h-7 text-primary-600 group-hover:text-white transition-colors" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 14l6-6m-5.5.5h.01m4.99 5h.01M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16l3.5-2 3.5 2 3.5-2 3.5 2z"/>
                            </svg>
                        </div>
                        <h3 class="text-lg font-semibold text-secondary-900 mb-2">Kasbon &amp; Reimbursement</h3>
                        <p class="text-secondary-600 text-sm">Pengajuan pinjaman karyawan, cicilan terpantau, dan klaim biaya operasional dalam satu alur approval.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Why Choose Us Section -->
        <section id="tentang" class="py-20 lg:py-32 bg-secondary-50">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="grid lg:grid-cols-2 gap-16 items-center">
                    <div>
                        <span class="inline-block bg-primary-100 text-primary-700 text-sm font-semibold px-4 py-1.5 rounded-full mb-4">Mengapa Absensi Gaji?</span>
                        <h2 class="text-3xl md:text-4xl font-bold text-secondary-900 mb-6">
                            Software Payroll yang Dibuat Khusus untuk Indonesia
                        </h2>
                        <p class="text-lg text-secondary-600 mb-8">
                            Berbeda dengan software payroll asing, Absensi Gaji dirancang khusus untuk regulasi Indonesia termasuk PPh 21 TER, BPJS Kesehatan & Ketenagakerjaan, THR, dan kepatuhan pajak.
                        </p>

                        <div class="space-y-6">
                            <div class="flex gap-4">
                                <div class="flex-shrink-0 w-12 h-12 bg-success-100 rounded-xl flex items-center justify-center">
                                    <svg class="w-6 h-6 text-success-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="font-semibold text-secondary-900 mb-1">PPh 21 Tarif Efektif Rata-rata (TER)</h4>
                                    <p class="text-secondary-600 text-sm">Otomatis menghitung pajak sesuai regulasi PMK terbaru. Update berkala.</p>
                                </div>
                            </div>

                            <div class="flex gap-4">
                                <div class="flex-shrink-0 w-12 h-12 bg-success-100 rounded-xl flex items-center justify-center">
                                    <svg class="w-6 h-6 text-success-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="font-semibold text-secondary-900 mb-1">BPJS Terintegrasi</h4>
                                    <p class="text-secondary-600 text-sm">Hitung iuran BPJS TK (JHT, JKK, JKM, JP) & Kesehatan otomatis.</p>
                                </div>
                            </div>

                            <div class="flex gap-4">
                                <div class="flex-shrink-0 w-12 h-12 bg-success-100 rounded-xl flex items-center justify-center">
                                    <svg class="w-6 h-6 text-success-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="font-semibold text-secondary-900 mb-1">Support Bahasa Indonesia</h4>
                                    <p class="text-secondary-600 text-sm">Tim support lokal yang siap membantu via chat, email, dan telepon.</p>
                                </div>
                            </div>

                            <div class="flex gap-4">
                                <div class="flex-shrink-0 w-12 h-12 bg-success-100 rounded-xl flex items-center justify-center">
                                    <svg class="w-6 h-6 text-success-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>
                                <div>
                                    <h4 class="font-semibold text-secondary-900 mb-1">Server di Indonesia</h4>
                                    <p class="text-secondary-600 text-sm">Data tersimpan di data center Indonesia untuk kecepatan dan kepatuhan.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="relative">
                        <div class="bg-white rounded-2xl shadow-xl p-8 border border-secondary-100">
                            <div class="flex items-center justify-between mb-6">
                                <h4 class="font-semibold text-secondary-900">Perbandingan Waktu Proses</h4>
                            </div>
                            <div class="space-y-6">
                                <div>
                                    <div class="flex justify-between text-sm mb-2">
                                        <span class="text-secondary-600">Manual (Excel)</span>
                                        <span class="font-semibold text-secondary-900">2-3 hari</span>
                                    </div>
                                    <div class="h-3 bg-secondary-200 rounded-full">
                                        <div class="h-3 bg-danger-500 rounded-full" style="width: 100%"></div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-sm mb-2">
                                        <span class="text-secondary-600">Software Lain</span>
                                        <span class="font-semibold text-secondary-900">4-8 jam</span>
                                    </div>
                                    <div class="h-3 bg-secondary-200 rounded-full">
                                        <div class="h-3 bg-warning-500 rounded-full" style="width: 50%"></div>
                                    </div>
                                </div>
                                <div>
                                    <div class="flex justify-between text-sm mb-2">
                                        <span class="text-primary-600 font-semibold">Absensi Gaji</span>
                                        <span class="font-bold text-primary-600">15 menit</span>
                                    </div>
                                    <div class="h-3 bg-primary-100 rounded-full">
                                        <div class="h-3 bg-primary-500 rounded-full" style="width: 10%"></div>
                                    </div>
                                </div>
                            </div>
                            <p class="text-sm text-secondary-500 mt-6 text-center">*Untuk 100 karyawan</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- How It Works -->
        <section class="py-20 lg:py-32 bg-white">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-3xl mx-auto mb-16">
                    <span class="inline-block bg-primary-100 text-primary-700 text-sm font-semibold px-4 py-1.5 rounded-full mb-4">Mudah Dimulai</span>
                    <h2 class="text-3xl md:text-4xl font-bold text-secondary-900 mb-4">
                        Mulai dalam 3 Langkah Mudah
                    </h2>
                    <p class="text-lg text-secondary-600">
                        Setup hanya membutuhkan beberapa menit saja. Tanpa instalasi rumit.
                    </p>
                </div>

                <div class="flex flex-col md:flex-row items-start justify-center gap-8 md:gap-4 lg:gap-8">
                    <!-- Step 1 -->
                    <div class="text-center flex-1 max-w-xs">
                        <div class="w-16 h-16 bg-primary-600 text-white rounded-2xl flex items-center justify-center text-2xl font-bold mx-auto mb-6 shadow-md shadow-primary-500/30">1</div>
                        <h3 class="text-xl font-semibold text-secondary-900 mb-3">Download &amp; Daftar Akun</h3>
                        <p class="text-secondary-600 text-sm">Unduh aplikasi Absensi Gaji, lalu buat akun owner perusahaan secara gratis.</p>
                    </div>

                    <!-- Arrow 1 -->
                    <div class="hidden md:flex items-center justify-center pt-6">
                        <svg class="w-8 h-8 text-secondary-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"/>
                        </svg>
                    </div>

                    <!-- Step 2 -->
                    <div class="text-center flex-1 max-w-xs">
                        <div class="w-16 h-16 bg-primary-600 text-white rounded-2xl flex items-center justify-center text-2xl font-bold mx-auto mb-6 shadow-md shadow-primary-500/30">2</div>
                        <h3 class="text-xl font-semibold text-secondary-900 mb-3">Setup Perusahaan</h3>
                        <p class="text-secondary-600 text-sm">Lengkapi profil perusahaan, cabang, divisi, jabatan, shift, dan pengaturan payroll.</p>
                    </div>

                    <!-- Arrow 2 -->
                    <div class="hidden md:flex items-center justify-center pt-6">
                        <svg class="w-8 h-8 text-secondary-300" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 8l4 4m0 0l-4 4m4-4H3"/>
                        </svg>
                    </div>

                    <!-- Step 3 -->
                    <div class="text-center flex-1 max-w-xs">
                        <div class="w-16 h-16 bg-primary-600 text-white rounded-2xl flex items-center justify-center text-2xl font-bold mx-auto mb-6 shadow-md shadow-primary-500/30">3</div>
                        <h3 class="text-xl font-semibold text-secondary-900 mb-3">Aktifkan Karyawan</h3>
                        <p class="text-secondary-600 text-sm">Karyawan mendaftar lewat Mobile App lalu disetujui Owner, atau tambahkan langsung dari dashboard.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Testimonials -->
        <section class="py-20 lg:py-32 bg-secondary-50">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-3xl mx-auto mb-16">
                    <span class="inline-block bg-primary-100 text-primary-700 text-sm font-semibold px-4 py-1.5 rounded-full mb-4">Testimoni</span>
                    <h2 class="text-3xl md:text-4xl font-bold text-secondary-900 mb-4">
                        Testimoni Pengguna
                    </h2>
                </div>

                <div class="grid md:grid-cols-3 gap-8">
                    <!-- Testimonial 1 -->
                    <div class="bg-white rounded-2xl p-8 shadow-sm border border-secondary-100">
                        <div class="flex items-center gap-1 mb-4 text-warning-400">
                            <svg v-for="i in 5" :key="i" class="w-5 h-5 fill-current" viewBox="0 0 20 20">
                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                            </svg>
                        </div>
                        <p class="text-secondary-600 mb-6 text-sm leading-relaxed">
                            "Sebelumnya butuh 2 hari untuk proses gaji 150 karyawan. Sekarang dengan Absensi Gaji cuma 30 menit! PPh 21 dan BPJS otomatis terhitung."
                        </p>
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 bg-primary-100 rounded-full flex items-center justify-center text-primary-600 font-bold">RS</div>
                            <div>
                                <div class="font-semibold text-secondary-900">Rina Susanti</div>
                                <div class="text-sm text-secondary-500">HR Manager, PT Maju Bersama</div>
                            </div>
                        </div>
                    </div>

                    <!-- Testimonial 2 -->
                    <div class="bg-white rounded-2xl p-8 shadow-sm border border-secondary-100">
                        <div class="flex items-center gap-1 mb-4 text-warning-400">
                            <svg v-for="i in 5" :key="i" class="w-5 h-5 fill-current" viewBox="0 0 20 20">
                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                            </svg>
                        </div>
                        <p class="text-secondary-600 mb-6 text-sm leading-relaxed">
                            "Absensi dengan foto selfie dan GPS sangat membantu mencegah titip absen. Sekarang data kehadiran 100% akurat dan real-time."
                        </p>
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 bg-success-100 rounded-full flex items-center justify-center text-success-600 font-bold">BW</div>
                            <div>
                                <div class="font-semibold text-secondary-900">Budi Wijaya</div>
                                <div class="text-sm text-secondary-500">CEO, Startup Teknologi</div>
                            </div>
                        </div>
                    </div>

                    <!-- Testimonial 3 -->
                    <div class="bg-white rounded-2xl p-8 shadow-sm border border-secondary-100">
                        <div class="flex items-center gap-1 mb-4 text-warning-400">
                            <svg v-for="i in 5" :key="i" class="w-5 h-5 fill-current" viewBox="0 0 20 20">
                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                            </svg>
                        </div>
                        <p class="text-secondary-600 mb-6 text-sm leading-relaxed">
                            "Karyawan saya senang bisa akses slip gaji dan ajukan cuti dari HP. Support team juga sangat responsif dan helpful."
                        </p>
                        <div class="flex items-center gap-3">
                            <div class="w-12 h-12 bg-accent-100 rounded-full flex items-center justify-center text-accent-600 font-bold">AD</div>
                            <div>
                                <div class="font-semibold text-secondary-900">Anita Dewi</div>
                                <div class="text-sm text-secondary-500">Finance Director, PT Retail Indonesia</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Pricing Preview -->
        <section id="harga" class="py-20 lg:py-32 bg-white">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-3xl mx-auto mb-16">
                    <span class="inline-block bg-primary-100 text-primary-700 text-sm font-semibold px-4 py-1.5 rounded-full mb-4">Harga</span>
                    <h2 class="text-3xl md:text-4xl font-bold text-secondary-900 mb-4">
                        Harga Transparan,<br>Tanpa Biaya Tersembunyi
                    </h2>
                    <p class="text-lg text-secondary-600">
                        Pilih paket yang sesuai dengan kebutuhan bisnis Anda. Semua paket termasuk support.
                    </p>
                </div>

                <div class="grid md:grid-cols-3 gap-8 max-w-5xl mx-auto">
                    <!-- Professional (Popular) -->
                    <div
                        v-for="plan in plans"
                        :key="plan.slug"
                        :class="[
                            plan.popular
                                ? 'bg-primary-600 rounded-2xl p-8 text-white relative transform md:-translate-y-4 shadow-xl'
                                : 'bg-white rounded-2xl p-8 border border-secondary-200 hover:border-primary-300 transition-colors'
                        ]"
                    >
                        <div
                            v-if="plan.popular"
                            class="absolute -top-4 left-1/2 -translate-x-1/2 bg-accent-500 text-white text-xs font-semibold px-4 py-1 rounded-full uppercase tracking-wider"
                        >
                            PALING POPULER
                        </div>

                        <div class="flex items-center justify-between gap-2 mb-2">
                            <h3 :class="plan.popular ? 'text-white' : 'text-secondary-900'" class="text-xl font-bold">
                                {{ plan.name }}
                            </h3>
                            <span
                                v-if="plan.badge"
                                class="text-[11px] font-semibold px-2.5 py-0.5 rounded-full bg-secondary-100 text-secondary-700"
                            >
                                {{ plan.badge }}
                            </span>
                        </div>
                        <p :class="plan.popular ? 'text-primary-200' : 'text-secondary-500'" class="text-sm mb-6">
                            {{ plan.description }}
                        </p>

                        <div class="mb-6">
                            <span :class="plan.popular ? 'text-white' : 'text-secondary-900'" class="text-4xl font-bold">
                                {{ plan.price }}
                            </span>
                            <span :class="plan.popular ? 'text-primary-200' : 'text-secondary-500'" class="text-sm ml-1">
                                {{ plan.period }}
                            </span>
                        </div>

                        <ul class="space-y-3 text-sm">
                            <li
                                v-for="(feat, idx) in plan.features"
                                :key="idx"
                                :class="plan.popular ? 'text-primary-100' : 'text-secondary-600'"
                                class="flex items-center gap-3"
                            >
                                <svg
                                    :class="plan.popular ? 'text-primary-200' : 'text-success-500'"
                                    class="w-5 h-5 flex-shrink-0"
                                    fill="currentColor"
                                    viewBox="0 0 20 20"
                                >
                                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                </svg>
                                <span>{{ feat }}</span>
                            </li>
                        </ul>
                    </div>
                </div>

                <p class="text-center text-xs text-secondary-500 mt-10 max-w-2xl mx-auto leading-relaxed">
                    Pendaftaran perusahaan serta aktivasi dan pembayaran langganan dilakukan langsung melalui aplikasi mobile {{ appName }}. Biaya langganan berlaku per perusahaan (akun Owner), bukan per karyawan. Setelah masa gratis 1 bulan berakhir tanpa paket berbayar, akun tetap dapat digunakan dengan kuota dasar (maks. 5 karyawan, 1 cabang, 2 divisi, 2 jabatan, dan 1 shift). Untuk kebutuhan Enterprise, hubungi <a href="mailto:support@absensigaji.com?subject=Konsultasi%20Paket%20Enterprise" class="font-semibold text-primary-600 hover:underline">support@absensigaji.com</a>.
                </p>
            </div>
        </section>

        <!-- FAQ Section -->
        <section id="faq" class="py-20 lg:py-32 bg-secondary-50">
            <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="text-center mb-16">
                    <span class="inline-block bg-primary-100 text-primary-700 text-sm font-semibold px-4 py-1.5 rounded-full mb-4">FAQ</span>
                    <h2 class="text-3xl md:text-4xl font-bold text-secondary-900 mb-4">
                        Pertanyaan yang Sering Diajukan
                    </h2>
                </div>

                <div class="space-y-4">
                    <div
                        v-for="(faq, idx) in faqs"
                        :key="idx"
                        class="bg-white rounded-2xl border border-secondary-200 overflow-hidden"
                    >
                        <button
                            type="button"
                            @click="toggleFaq(idx)"
                            class="w-full px-6 py-5 text-left flex items-center justify-between font-semibold text-secondary-900 hover:text-primary-600 transition"
                        >
                            <span>{{ faq.q }}</span>
                            <svg
                                :class="activeFaq === idx ? 'rotate-180 text-primary-600' : 'text-secondary-400'"
                                class="w-5 h-5 transition-transform flex-shrink-0 ml-4"
                                fill="none"
                                stroke="currentColor"
                                viewBox="0 0 24 24"
                            >
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </button>
                        <div v-show="activeFaq === idx" class="px-6 pb-5 border-t border-secondary-100 text-secondary-600 text-sm leading-relaxed pt-3">
                            <p>{{ faq.a }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- CTA Section -->
        <section id="kontak" class="py-20 lg:py-32 bg-white">
            <div class="max-w-4xl mx-auto px-4 sm:px-6 lg:px-8">
                <div class="bg-primary-600 rounded-3xl p-8 md:p-16 text-center text-white relative overflow-hidden shadow-2xl">
                    <div class="absolute top-0 right-0 w-64 h-64 bg-white/10 rounded-full -translate-y-1/2 translate-x-1/2"></div>
                    <div class="absolute bottom-0 left-0 w-48 h-48 bg-white/10 rounded-full translate-y-1/2 -translate-x-1/2"></div>

                    <div class="relative z-10">
                        <h2 class="text-3xl md:text-4xl font-bold mb-4">
                            Siap Tingkatkan Efisiensi HR Anda?
                        </h2>
                        <p class="text-lg text-white/80 mb-8 max-w-xl mx-auto leading-relaxed">
                            Bergabung dengan 500+ perusahaan yang sudah menghemat waktu dan biaya dengan {{ appName }}.
                        </p>
                        <div class="flex flex-col sm:flex-row gap-4 justify-center">
                            <Link
                                :href="loginUrl"
                                class="btn bg-white text-primary-600 hover:bg-white/90 text-base py-4 px-8 font-semibold shadow-lg"
                            >
                                {{ authUser ? 'Buka Dashboard' : 'Login ke Dashboard' }}
                            </Link>
                            <a
                                href="mailto:support@absensigaji.com?subject=Jadwalkan%20Demo%20Absensi%20Gaji"
                                class="btn border-2 border-white/50 text-white hover:bg-white/10 text-base py-4 px-8"
                            >
                                Jadwalkan Demo
                            </a>
                        </div>
                        <p class="text-sm text-white/60 mt-6">Gratis 1 bulan penuh. Tanpa kartu kredit. Setup hanya 5 menit.</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- Footer -->
        <footer class="bg-secondary-900 text-white">
            <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-16">
                <div class="grid grid-cols-2 md:grid-cols-4 lg:grid-cols-5 gap-8 lg:gap-12">
                    <!-- Brand -->
                    <div class="col-span-2 md:col-span-4 lg:col-span-1">
                        <Link href="/" class="flex items-center gap-2 mb-4">
                            <img src="/images/logo/logo.png" alt="HRIS Logo" class="w-10 h-10 object-contain rounded-xl bg-white/10 p-1" />
                            <span class="text-xl font-bold">{{ appName }}</span>
                        </Link>
                        <p class="text-secondary-400 text-sm mb-6">Solusi HR &amp; Payroll terlengkap untuk bisnis Indonesia.</p>
                    </div>

                    <!-- Produk -->
                    <div>
                        <h4 class="font-semibold text-white mb-4">Produk</h4>
                        <ul class="space-y-3">
                            <li><a href="#fitur" class="text-secondary-400 hover:text-white transition-colors text-sm">Fitur</a></li>
                            <li><a href="#harga" class="text-secondary-400 hover:text-white transition-colors text-sm">Harga</a></li>
                            <li><a href="#faq" class="text-secondary-400 hover:text-white transition-colors text-sm">FAQ</a></li>
                        </ul>
                    </div>

                    <!-- Perusahaan -->
                    <div>
                        <h4 class="font-semibold text-white mb-4">Perusahaan</h4>
                        <ul class="space-y-3">
                            <li><a href="#tentang" class="text-secondary-400 hover:text-white transition-colors text-sm">Tentang Kami</a></li>
                            <li><a href="#kontak" class="text-secondary-400 hover:text-white transition-colors text-sm">Kontak</a></li>
                        </ul>
                    </div>

                    <!-- Legal -->
                    <div>
                        <h4 class="font-semibold text-white mb-4">Legal</h4>
                        <ul class="space-y-3">
                            <li><Link href="/privacy" class="text-secondary-400 hover:text-white transition-colors text-sm">Kebijakan Privasi</Link></li>
                            <li><Link href="/terms" class="text-secondary-400 hover:text-white transition-colors text-sm">Syarat &amp; Ketentuan</Link></li>
                        </ul>
                    </div>

                    <!-- Kontak -->
                    <div>
                        <h4 class="font-semibold text-white mb-4">Kontak</h4>
                        <ul class="space-y-3">
                            <li class="flex items-center gap-2 text-secondary-400 text-sm">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                                <a href="mailto:support@absensigaji.com" class="hover:text-white transition-colors break-all">support@absensigaji.com</a>
                            </li>
                        </ul>
                    </div>
                </div>

                <!-- Copyright -->
                <div class="border-t border-secondary-800 mt-12 pt-8 flex flex-col md:flex-row items-center justify-between gap-4">
                    <p class="text-secondary-500 text-sm">&copy; {{ new Date().getFullYear() }} {{ appName }}. All rights reserved.</p>
                </div>
            </div>
        </footer>
    </div>
</template>
