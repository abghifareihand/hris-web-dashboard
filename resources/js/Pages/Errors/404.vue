<script setup>
import { computed } from 'vue';
import { Head, Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const authUser = computed(() => page.props.auth?.user);

const homeTarget = computed(() => {
    if (!authUser.value) {
        return {
            url: '/',
            label: 'Ke Halaman Utama',
        };
    }
    const role = authUser.value.role;
    if (role === 'admin') {
        return {
            url: route('admin.dashboard'),
            label: 'Dashboard Master',
        };
    }
    return {
        url: route('owner.dashboard'),
        label: 'Kembali ke Dashboard',
    };
});

const goBack = () => {
    if (window.history.length > 1) {
        window.history.back();
    } else {
        window.location.href = homeTarget.value.url;
    }
};
</script>

<template>
    <Head title="404 - Halaman Tidak Ditemukan" />

    <div class="min-h-screen bg-gradient-to-b from-slate-50 via-white to-slate-50 flex flex-col justify-center items-center px-4 py-12 relative overflow-hidden font-sans antialiased text-slate-800">
        <!-- Ambient decorative blurs -->
        <div class="absolute -top-32 -left-32 w-96 h-96 bg-emerald-200/40 rounded-full blur-3xl pointer-events-none"></div>
        <div class="absolute -bottom-32 -right-32 w-96 h-96 bg-teal-200/40 rounded-full blur-3xl pointer-events-none"></div>

        <!-- Main 404 Card -->
        <main class="w-full max-w-lg z-10 text-center">
            <!-- 404 Badge with Glow -->
            <div class="relative inline-flex items-center justify-center mb-6">
                <div class="absolute inset-0 bg-emerald-400/20 rounded-full blur-xl animate-pulse"></div>
                <div class="relative w-24 h-24 sm:w-28 sm:h-28 rounded-3xl bg-gradient-to-tr from-emerald-500 to-teal-400 p-0.5 shadow-lg shadow-emerald-500/25 flex items-center justify-center">
                    <div class="w-full h-full bg-white rounded-[22px] flex items-center justify-center">
                        <svg class="w-12 h-12 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                        </svg>
                    </div>
                </div>
            </div>

            <!-- Big 404 Text -->
            <h1 class="text-6xl sm:text-7xl font-extrabold tracking-tight bg-gradient-to-r from-emerald-600 via-teal-600 to-slate-800 bg-clip-text text-transparent">
                404
            </h1>

            <h2 class="text-xl sm:text-2xl font-bold text-slate-900 mt-3 tracking-tight">
                Halaman Tidak Ditemukan
            </h2>

            <p class="text-sm sm:text-base text-slate-500 mt-2 max-w-md mx-auto leading-relaxed">
                Maaf, halaman yang Anda tuju tidak tersedia, URL mungkin salah diketik, atau tautan telah dipindahkan.
            </p>

            <!-- Actions -->
            <div class="mt-8 flex flex-col sm:flex-row items-center justify-center gap-3">
                <button
                    type="button"
                    @click="goBack"
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 hover:border-slate-400 shadow-xs transition-all cursor-pointer"
                >
                    <svg class="w-4 h-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                    <span>Kembali</span>
                </button>

                <Link
                    :href="homeTarget.url"
                    class="w-full sm:w-auto inline-flex items-center justify-center gap-2 px-5 py-2.5 rounded-xl text-sm font-semibold text-white bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-700 hover:to-teal-700 shadow-md shadow-emerald-600/20 hover:shadow-lg hover:shadow-emerald-600/25 transition-all cursor-pointer"
                >
                    <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                    </svg>
                    <span>{{ homeTarget.label }}</span>
                </Link>
            </div>
        </main>

        <!-- Footer -->
        <footer class="absolute bottom-6 inset-x-0 text-center text-xs text-slate-400 pointer-events-none">
            &copy; {{ new Date().getFullYear() }} {{ page.props.appName || 'Absensi Gaji' }}. All rights reserved.
        </footer>
    </div>
</template>
