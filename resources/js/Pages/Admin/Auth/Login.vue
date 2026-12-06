<script setup>
import { ref, computed, nextTick } from 'vue';
import { Head, useForm, Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const appName = computed(() => page.props.appName || 'Absensi Gaji');

const showPassword = ref(false);
const passwordInput = ref(null);
const isShaking = ref(false);
const dismissedError = ref(false);

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const hasLoginError = computed(() => {
    if (dismissedError.value) return false;
    return Boolean(form.errors.email || form.errors.password || page.props.errors?.email || page.props.errors?.password);
});

const loginErrorMessage = computed(() =>
    form.errors.email || form.errors.password || page.props.errors?.email || page.props.errors?.password || 'Email atau password yang Anda masukkan salah.'
);

const onUserInput = () => {
    dismissedError.value = true;
    if (form.hasErrors) {
        form.clearErrors();
    }
};

const submit = () => {
    dismissedError.value = false;
    form.post(route('admin.login'), {
        onFinish: () => form.reset('password'),
        onError: () => {
            isShaking.value = true;
            setTimeout(() => {
                isShaking.value = false;
            }, 600);
            nextTick(() => {
                passwordInput.value?.focus();
            });
        },
    });
};
</script>

<template>
    <Head title="Login Super Admin" />

    <div class="admin-theme min-h-screen bg-slate-50 flex flex-col justify-center items-center py-12 px-4 sm:px-6 lg:px-8 relative overflow-hidden font-sans antialiased text-slate-900">
        <!-- Subtle SaaS Dot Grid & Warm Orange Ambient Glow -->
        <div class="absolute inset-0 overflow-hidden pointer-events-none">
            <div
                class="absolute inset-0 opacity-[0.45]"
                style="background-image: radial-gradient(#cbd5e1 1px, transparent 1px); background-size: 24px 24px;"
            ></div>
            <div class="absolute -top-40 left-1/2 -translate-x-1/2 w-[720px] h-[360px] bg-gradient-to-b from-orange-200/45 via-amber-100/35 to-transparent rounded-full blur-3xl"></div>
            <div class="absolute -bottom-32 -right-24 w-[420px] h-[420px] bg-orange-100/40 rounded-full blur-3xl"></div>
        </div>

        <div class="w-full max-w-[430px] relative z-10">
            <!-- Login Card -->
            <div
                class="bg-white/95 backdrop-blur-sm rounded-2xl border border-slate-200/90 shadow-[0_20px_50px_-14px_rgba(234,88,12,0.14)] overflow-hidden transition-all"
                :class="isShaking ? 'animate-shake' : ''"
            >
                <div class="p-7 sm:p-9">
                    <!-- Clean Card Header -->
                    <div class="mb-7">
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-orange-50 text-orange-700 border border-orange-200/80 mb-3.5">
                            {{ appName }} &mdash; Super Admin
                        </span>
                        <h1 class="text-2xl font-bold text-slate-900 tracking-tight">
                            Selamat Datang Kembali
                        </h1>
                        <p class="text-sm text-slate-500 mt-1">
                            Kelola perusahaan tenant, paket langganan, dan pengaturan platform.
                        </p>
                    </div>

                    <!-- Error Alert -->
                    <transition
                        enter-active-class="transition duration-200 ease-out"
                        enter-from-class="opacity-0 -translate-y-2 scale-95"
                        enter-to-class="opacity-100 translate-y-0 scale-100"
                        leave-active-class="transition duration-150 ease-in"
                        leave-from-class="opacity-100 translate-y-0 scale-100"
                        leave-to-class="opacity-0 -translate-y-2 scale-95"
                    >
                        <div
                            v-if="hasLoginError"
                            class="mb-5 px-3.5 py-2.5 bg-rose-50/90 border border-rose-200/80 rounded-xl text-rose-800 text-xs shadow-xs flex items-center gap-2.5"
                            role="alert"
                        >
                            <div class="w-6 h-6 rounded-lg bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                                <svg class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                                </svg>
                            </div>
                            <p class="flex-1 min-w-0 font-medium leading-snug text-rose-700">
                                {{ loginErrorMessage }}
                            </p>
                            <button
                                type="button"
                                @click="dismissedError = true"
                                class="p-1 -mr-1 text-rose-400 hover:text-rose-600 hover:bg-rose-100/80 rounded-lg transition-colors cursor-pointer shrink-0"
                                title="Tutup"
                            >
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>
                    </transition>

                    <!-- Form -->
                    <form @submit.prevent="submit" class="space-y-4">
                        <!-- Email -->
                        <div>
                            <label for="admin-email" class="block text-sm font-medium text-slate-700 mb-1.5">
                                Email
                            </label>
                            <div class="relative">
                                <div class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                    </svg>
                                </div>
                                <input
                                    id="admin-email"
                                    v-model="form.email"
                                    @input="onUserInput"
                                    type="email"
                                    required
                                    autofocus
                                    placeholder="Masukkan email Anda"
                                    class="w-full bg-slate-50/50 focus:bg-white text-slate-900 placeholder-slate-400 rounded-xl border pl-11 pr-4 py-2.5 text-sm transition-all outline-none"
                                    :class="hasLoginError
                                        ? 'border-rose-300 focus:border-rose-500 focus:ring-2 focus:ring-rose-200/60 bg-rose-50/15'
                                        : 'border-slate-300/90 focus:border-orange-500 focus:ring-2 focus:ring-orange-500/20'"
                                />
                            </div>
                        </div>

                        <!-- Password -->
                        <div>
                            <label for="admin-password" class="block text-sm font-medium text-slate-700 mb-1.5">
                                Password
                            </label>
                            <div class="relative">
                                <div class="absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                    </svg>
                                </div>
                                <input
                                    ref="passwordInput"
                                    id="admin-password"
                                    v-model="form.password"
                                    @input="onUserInput"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    placeholder="Masukkan password Anda"
                                    class="w-full bg-slate-50/50 focus:bg-white text-slate-900 placeholder-slate-400 rounded-xl border pl-11 pr-11 py-2.5 text-sm transition-all outline-none"
                                    :class="hasLoginError
                                        ? 'border-rose-300 focus:border-rose-500 focus:ring-2 focus:ring-rose-200/60 bg-rose-50/15'
                                        : 'border-slate-300/90 focus:border-orange-500 focus:ring-2 focus:ring-orange-500/20'"
                                />
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    class="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-orange-600 transition-colors cursor-pointer"
                                >
                                    <svg v-if="!showPassword" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                    </svg>
                                    <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <!-- Remember Me -->
                        <div class="flex items-center pt-0.5">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input
                                    type="checkbox"
                                    v-model="form.remember"
                                    class="w-4 h-4 rounded border-slate-300 text-orange-600 accent-orange-600 focus:ring-orange-500/30"
                                />
                                <span class="text-sm text-slate-600">Ingat saya</span>
                            </label>
                        </div>

                        <!-- Submit Button -->
                        <div class="pt-2">
                            <button
                                type="submit"
                                :disabled="form.processing"
                                class="w-full py-3 px-4 rounded-xl font-semibold text-white bg-gradient-to-r from-orange-600 to-amber-600 hover:from-orange-500 hover:to-amber-500 focus:ring-2 focus:ring-orange-500/30 shadow-md shadow-orange-600/20 flex items-center justify-center gap-2 transition-all duration-200 cursor-pointer disabled:opacity-60 active:scale-[0.99]"
                            >
                                <svg v-if="!form.processing" class="w-5 h-5 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1" />
                                </svg>
                                <svg v-else class="animate-spin -ml-1 mr-1 h-5 w-5 text-white" fill="none" viewBox="0 0 24 24">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                                </svg>
                                <span>{{ form.processing ? 'Memproses...' : 'Login' }}</span>
                            </button>
                        </div>
                    </form>
                </div>

                <!-- Subtle Footer Navigation Inside Card -->
                <div class="px-7 sm:px-9 py-4 bg-slate-50/80 border-t border-slate-100 flex items-center justify-between text-xs text-slate-500">
                    <Link :href="route('login')" class="hover:text-orange-600 transition-colors font-medium">
                        &larr; Login Perusahaan
                    </Link>
                    <Link href="/" class="hover:text-orange-600 transition-colors font-medium">
                        Halaman Depan &rarr;
                    </Link>
                </div>
            </div>

            <div class="mt-6 text-center text-xs text-slate-400">
                &copy; {{ new Date().getFullYear() }} {{ appName }}
            </div>
        </div>
    </div>
</template>

<style scoped>
@keyframes shake {
    0%, 100% {
        transform: translateX(0);
    }
    15%, 45%, 75% {
        transform: translateX(-6px);
    }
    30%, 60%, 90% {
        transform: translateX(6px);
    }
}

.animate-shake {
    animation: shake 0.5s ease-in-out;
}
</style>
