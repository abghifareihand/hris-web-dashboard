<script setup>
import { ref, computed, onBeforeUnmount, nextTick } from 'vue';
import { Head, useForm, Link, usePage } from '@inertiajs/vue3';

const page = usePage();
const appName = computed(() => page.props.appName || 'Absensi Gaji');

const step = ref(1);
const showPassword = ref(false);
const showConfirmPassword = ref(false);
const otpDigits = ref(['', '', '', '', '', '']);
const otpInputs = ref([]);
const passwordInput = ref(null);
const isShaking = ref(false);
const dismissedError = ref(false);
const statusNotice = ref('');
const cooldownSeconds = ref(0);
let cooldownTimer = null;

const form = useForm({
    email: '',
    otp: '',
    password: '',
    password_confirmation: '',
});

const stepTitle = computed(() => {
    if (step.value === 1) return 'Lupa Password?';
    if (step.value === 2) return 'Verifikasi Kode OTP';
    return 'Buat Password Baru';
});

const stepSubtitle = computed(() => {
    if (step.value === 1) return 'Masukkan email akun yang terdaftar untuk menerima kode OTP 6 digit.';
    if (step.value === 2) return `Masukkan 6 digit kode OTP yang telah dikirim ke ${form.email}.`;
    return 'Buat password baru minimal 8 karakter untuk mengamankan akun Anda.';
});

const errorMessage = computed(() => {
    if (dismissedError.value) return '';
    return form.errors.email || form.errors.otp || form.errors.password || '';
});

const triggerShake = () => {
    isShaking.value = true;
    setTimeout(() => {
        isShaking.value = false;
    }, 600);
};

const clearFeedback = () => {
    dismissedError.value = true;
    if (form.hasErrors) {
        form.clearErrors();
    }
};

const startCooldown = (seconds = 60) => {
    if (cooldownTimer) {
        clearInterval(cooldownTimer);
    }
    cooldownSeconds.value = seconds;
    cooldownTimer = setInterval(() => {
        if (cooldownSeconds.value <= 1) {
            clearInterval(cooldownTimer);
            cooldownTimer = null;
            cooldownSeconds.value = 0;
        } else {
            cooldownSeconds.value -= 1;
        }
    }, 1000);
};

onBeforeUnmount(() => {
    if (cooldownTimer) {
        clearInterval(cooldownTimer);
    }
});

const sendOtp = (isResend = false) => {
    dismissedError.value = false;
    statusNotice.value = '';
    form.post(route('password.send-otp'), {
        preserveScroll: true,
        onSuccess: () => {
            step.value = 2;
            clearOtpInputs();
            startCooldown(60);
            statusNotice.value = isResend
                ? `Kode OTP baru telah dikirim ulang ke ${form.email}.`
                : `Kode OTP 6 digit telah dikirim ke ${form.email}.`;
            nextTick(() => {
                otpInputs.value[0]?.focus();
            });
        },
        onError: () => {
            triggerShake();
        },
    });
};

const verifyOtp = () => {
    dismissedError.value = false;
    statusNotice.value = '';
    form.post(route('password.verify-otp'), {
        preserveScroll: true,
        onSuccess: () => {
            step.value = 3;
            statusNotice.value = 'Kode OTP terverifikasi. Silakan masukkan password baru.';
            nextTick(() => {
                passwordInput.value?.focus();
            });
        },
        onError: () => {
            triggerShake();
        },
    });
};

const resetPassword = () => {
    dismissedError.value = false;
    statusNotice.value = '';
    form.post(route('password.reset'), {
        preserveScroll: true,
        onError: (errors) => {
            if (errors.otp) {
                step.value = 2;
            }
            triggerShake();
        },
    });
};

const setOtpInputRef = (el, index) => {
    if (el) {
        otpInputs.value[index] = el;
    }
};

const syncOtpForm = () => {
    form.otp = otpDigits.value.join('');
    clearFeedback();
};

const clearOtpInputs = () => {
    otpDigits.value = ['', '', '', '', '', ''];
    form.otp = '';
};

const handleOtpInput = (index, event) => {
    const raw = event.target.value.replace(/\D/g, '');
    if (!raw) {
        otpDigits.value[index] = '';
        syncOtpForm();
        return;
    }

    // Handle multi-digit autofill / fast input from current box onward
    const chars = raw.slice(0, 6 - index).split('');
    chars.forEach((char, offset) => {
        otpDigits.value[index + offset] = char;
    });
    event.target.value = otpDigits.value[index];
    syncOtpForm();

    const nextIndex = Math.min(index + chars.length, 5);
    nextTick(() => {
        otpInputs.value[nextIndex]?.focus();
        otpInputs.value[nextIndex]?.select();
    });
};

const handleOtpKeydown = (index, event) => {
    if (event.key === 'Backspace') {
        if (otpDigits.value[index]) {
            otpDigits.value[index] = '';
            syncOtpForm();
        } else if (index > 0) {
            event.preventDefault();
            otpDigits.value[index - 1] = '';
            syncOtpForm();
            nextTick(() => {
                otpInputs.value[index - 1]?.focus();
            });
        }
    } else if (event.key === 'ArrowLeft' && index > 0) {
        event.preventDefault();
        otpInputs.value[index - 1]?.focus();
    } else if (event.key === 'ArrowRight' && index < 5) {
        event.preventDefault();
        otpInputs.value[index + 1]?.focus();
    }
};

const handleOtpPaste = (event) => {
    const pasted = (event.clipboardData?.getData('text') || '').replace(/\D/g, '').slice(0, 6);
    if (!pasted) return;

    const nextDigits = ['', '', '', '', '', ''];
    pasted.split('').forEach((char, idx) => {
        nextDigits[idx] = char;
    });
    otpDigits.value = nextDigits;
    syncOtpForm();

    const focusIdx = Math.min(pasted.length, 6) - 1;
    nextTick(() => {
        otpInputs.value[Math.max(focusIdx, 0)]?.focus();
    });
};

const changeEmail = () => {
    clearFeedback();
    statusNotice.value = '';
    clearOtpInputs();
    form.password = '';
    form.password_confirmation = '';
    step.value = 1;
};
</script>

<template>
    <Head title="Lupa Password" />

    <div class="min-h-screen flex font-sans antialiased text-secondary-900 bg-white">
        <!-- Left Panel - Branding -->
        <div class="hidden lg:flex lg:w-1/2 bg-hero-gradient p-12 flex-col relative overflow-hidden">
            <div class="absolute inset-0 overflow-hidden pointer-events-none">
                <div class="absolute -top-24 -left-24 w-96 h-96 bg-white/5 rounded-full blur-3xl"></div>
                <div class="absolute -bottom-24 -right-24 w-96 h-96 bg-white/5 rounded-full blur-3xl"></div>
                <div class="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[600px] h-[600px] bg-white/3 rounded-full blur-3xl"></div>
                <div class="absolute inset-0 opacity-10" style="background-image: url('data:image/svg+xml,%3Csvg width=\'60\' height=\'60\' viewBox=\'0 0 60 60\' xmlns=\'http://www.w3.org/2000/svg\'%3E%3Cg fill=\'none\' fill-rule=\'evenodd\'%3E%3Cg fill=\'%23ffffff\' fill-opacity=\'0.4\'%3E%3Cpath d=\'M36 34v-4h-2v4h-4v2h4v4h2v-4h4v-2h-4zm0-30V0h-2v4h-4v2h4v4h2V6h4V4h-4zM6 34v-4H4v4H0v2h4v4h2v-4h4v-2H6zM6 4V0H4v4H0v2h4v4h2V6h4V4H6z\'/%3E%3C/g%3E%3C/g%3E%3C/svg%3E');"></div>
            </div>

            <div class="relative z-10 flex flex-col h-full justify-between">
                <div>
                    <Link href="/" class="flex items-center gap-3">
                        <img src="/images/logo/logo.png" alt="HRIS Logo" class="w-12 h-12 object-contain rounded-xl bg-white/20 backdrop-blur-sm p-1 shadow" />
                        <span class="text-2xl font-bold text-white tracking-tight">{{ appName }}</span>
                    </Link>
                </div>

                <div class="my-auto py-8">
                    <div class="max-w-md">
                        <div class="inline-flex items-center gap-2 bg-white/10 backdrop-blur-sm rounded-full px-4 py-2 mb-6 border border-white/10">
                            <svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                            </svg>
                            <span class="text-white/90 text-sm font-medium">Pemulihan Akun Aman via OTP</span>
                        </div>

                        <h1 class="text-4xl lg:text-5xl font-bold text-white mb-4 leading-tight">
                            Pulihkan Akses<br>Akun Anda
                        </h1>
                        <p class="text-primary-100 text-lg mb-10 leading-relaxed">
                            Kami akan mengirimkan kode verifikasi 6 digit ke email terdaftar Anda sebelum membuat password baru.
                        </p>

                        <div class="space-y-4">
                            <div class="flex items-center gap-4">
                                <div class="w-10 h-10 bg-white/10 rounded-xl flex items-center justify-center flex-shrink-0 border border-white/10 text-white font-bold text-sm">
                                    1
                                </div>
                                <span class="text-white font-medium">Masukkan email akun Owner / Karyawan</span>
                            </div>
                            <div class="flex items-center gap-4">
                                <div class="w-10 h-10 bg-white/10 rounded-xl flex items-center justify-center flex-shrink-0 border border-white/10 text-white font-bold text-sm">
                                    2
                                </div>
                                <span class="text-white font-medium">Verifikasi kode OTP 6 digit dari email</span>
                            </div>
                            <div class="flex items-center gap-4">
                                <div class="w-10 h-10 bg-white/10 rounded-xl flex items-center justify-center flex-shrink-0 border border-white/10 text-white font-bold text-sm">
                                    3
                                </div>
                                <span class="text-white font-medium">Buat password baru dan login kembali</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Panel - Form -->
        <div class="w-full lg:w-1/2 flex items-center justify-center p-6 lg:p-12 bg-white overflow-y-auto">
            <div class="w-full max-w-md py-8">
                <!-- Mobile Logo -->
                <div class="lg:hidden mb-8 text-center">
                    <Link href="/" class="inline-flex items-center gap-2">
                        <img src="/images/logo/logo.png" alt="HRIS Logo" class="w-10 h-10 object-contain rounded-xl shadow-xs" />
                        <span class="text-xl font-bold text-secondary-900">{{ appName }}</span>
                    </Link>
                </div>

                <!-- Stepper Indicator -->
                <div class="flex items-center justify-center gap-2 mb-7">
                    <div class="flex items-center gap-1.5">
                        <span
                            :class="[
                                'w-6 h-6 rounded-full text-xs font-bold flex items-center justify-center transition-colors',
                                step >= 1 ? 'bg-primary-600 text-white' : 'bg-secondary-100 text-secondary-500'
                            ]"
                        >1</span>
                        <span :class="['text-xs font-semibold', step === 1 ? 'text-primary-700' : 'text-secondary-500']">Email</span>
                    </div>
                    <div class="w-6 h-px bg-secondary-200"></div>
                    <div class="flex items-center gap-1.5">
                        <span
                            :class="[
                                'w-6 h-6 rounded-full text-xs font-bold flex items-center justify-center transition-colors',
                                step >= 2 ? 'bg-primary-600 text-white' : 'bg-secondary-100 text-secondary-500'
                            ]"
                        >2</span>
                        <span :class="['text-xs font-semibold', step === 2 ? 'text-primary-700' : 'text-secondary-500']">OTP</span>
                    </div>
                    <div class="w-6 h-px bg-secondary-200"></div>
                    <div class="flex items-center gap-1.5">
                        <span
                            :class="[
                                'w-6 h-6 rounded-full text-xs font-bold flex items-center justify-center transition-colors',
                                step >= 3 ? 'bg-primary-600 text-white' : 'bg-secondary-100 text-secondary-500'
                            ]"
                        >3</span>
                        <span :class="['text-xs font-semibold', step === 3 ? 'text-primary-700' : 'text-secondary-500']">Password Baru</span>
                    </div>
                </div>

                <!-- Header -->
                <div class="text-center mb-8">
                    <h2 class="text-2xl lg:text-3xl font-bold text-secondary-900 mb-2">{{ stepTitle }}</h2>
                    <p class="text-secondary-500 text-sm leading-relaxed">{{ stepSubtitle }}</p>
                </div>

                <!-- Success Notice -->
                <div
                    v-if="statusNotice && !errorMessage"
                    class="mb-5 px-3.5 py-2.5 bg-emerald-50/90 border border-emerald-200/80 rounded-xl text-emerald-800 text-xs shadow-xs flex items-center gap-2.5"
                    role="status"
                >
                    <div class="w-6 h-6 rounded-lg bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                        <svg class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor">
                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                        </svg>
                    </div>
                    <p class="flex-1 min-w-0 font-medium leading-snug text-emerald-800">
                        {{ statusNotice }}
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
                        v-if="errorMessage"
                        :class="[
                            'mb-5 px-3.5 py-2.5 bg-rose-50/90 border border-rose-200/80 rounded-xl text-rose-800 text-xs shadow-xs transition-all flex items-center gap-2.5',
                            isShaking ? 'animate-shake' : ''
                        ]"
                        role="alert"
                    >
                        <div class="w-6 h-6 rounded-lg bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                            <svg class="w-3.5 h-3.5" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                            </svg>
                        </div>
                        <p class="flex-1 min-w-0 font-medium leading-snug text-rose-700">
                            {{ errorMessage }}
                        </p>
                        <button
                            type="button"
                            @click="dismissedError = true"
                            class="p-1 -mr-1 text-rose-400 hover:text-rose-600 hover:bg-rose-100/80 rounded-lg transition-colors cursor-pointer shrink-0"
                            title="Tutup Pesan"
                        >
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    </div>
                </transition>

                <!-- Step 1: Email -->
                <form v-if="step === 1" @submit.prevent="sendOtp(false)" class="space-y-5">
                    <div>
                        <label for="email" class="block text-sm font-medium text-secondary-700 mb-2">Email Terdaftar</label>
                        <div class="relative">
                            <div class="absolute left-4 top-1/2 -translate-y-1/2 text-secondary-400 pointer-events-none z-10">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                </svg>
                            </div>
                            <input
                                type="email"
                                id="email"
                                v-model="form.email"
                                @input="clearFeedback"
                                required
                                autofocus
                                class="form-input w-full rounded-xl transition-all"
                                :class="[
                                    errorMessage
                                        ? 'border-rose-300 focus:border-rose-500 focus:ring-rose-200/60 bg-rose-50/15'
                                        : 'border-secondary-300 focus:border-primary-500 focus:ring-primary-500 bg-white'
                                ]"
                                style="padding-left: 3rem;"
                                placeholder="Masukkan email Anda"
                            />
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="btn btn-primary w-full py-3.5 text-base shadow-sm shadow-primary-500/30 flex items-center justify-center font-semibold disabled:opacity-70"
                    >
                        <svg v-if="form.processing" class="animate-spin -ml-1 mr-3 h-5 w-5 text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        {{ form.processing ? 'Mengirim OTP...' : 'Kirim Kode OTP' }}
                    </button>
                </form>

                <!-- Step 2: Verify OTP -->
                <form v-else-if="step === 2" @submit.prevent="verifyOtp" class="space-y-5">
                    <div>
                        <div class="flex items-center justify-between mb-3">
                            <label for="otp-0" class="block text-sm font-medium text-secondary-700">Kode OTP (6 Digit)</label>
                            <button
                                type="button"
                                @click="changeEmail"
                                class="text-xs font-medium text-primary-600 hover:text-primary-700 cursor-pointer"
                            >
                                Ganti Email
                            </button>
                        </div>
                        <div class="grid grid-cols-6 gap-2 sm:gap-3" @paste.prevent="handleOtpPaste">
                            <input
                                v-for="(_, index) in otpDigits"
                                :key="index"
                                :id="`otp-${index}`"
                                :ref="(el) => setOtpInputRef(el, index)"
                                type="text"
                                inputmode="numeric"
                                :autocomplete="index === 0 ? 'one-time-code' : 'off'"
                                maxlength="6"
                                :value="otpDigits[index]"
                                @input="handleOtpInput(index, $event)"
                                @keydown="handleOtpKeydown(index, $event)"
                                @focus="$event.target.select()"
                                class="w-full h-12 sm:h-14 rounded-xl border text-center text-xl sm:text-2xl font-bold font-mono transition-all outline-none"
                                :class="[
                                    errorMessage
                                        ? 'border-rose-300 bg-rose-50/20 text-rose-700 focus:border-rose-500 focus:ring-2 focus:ring-rose-200/60'
                                        : otpDigits[index]
                                            ? 'border-primary-500 bg-primary-50/30 text-secondary-900 focus:border-primary-600 focus:ring-2 focus:ring-primary-500/20'
                                            : 'border-secondary-300 bg-white text-secondary-900 focus:border-primary-500 focus:ring-2 focus:ring-primary-500/20'
                                ]"
                            />
                        </div>
                        <p class="mt-2.5 text-xs text-secondary-500 text-center">
                            Kode OTP berlaku selama 5 menit.
                        </p>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing || form.otp.length !== 6"
                        class="btn btn-primary w-full py-3.5 text-base shadow-sm shadow-primary-500/30 flex items-center justify-center font-semibold disabled:opacity-60"
                    >
                        <svg v-if="form.processing" class="animate-spin -ml-1 mr-3 h-5 w-5 text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        {{ form.processing ? 'Memverifikasi...' : 'Verifikasi Kode OTP' }}
                    </button>

                    <div class="text-center">
                        <button
                            v-if="cooldownSeconds === 0"
                            type="button"
                            :disabled="form.processing"
                            @click="sendOtp(true)"
                            class="text-sm font-medium text-primary-600 hover:text-primary-700 cursor-pointer disabled:opacity-60"
                        >
                            Tidak menerima kode? Kirim Ulang OTP
                        </button>
                        <p v-else class="text-xs text-secondary-500">
                            Kirim ulang kode tersedia dalam <span class="font-semibold text-secondary-700">{{ cooldownSeconds }}</span> detik
                        </p>
                    </div>
                </form>

                <!-- Step 3: Reset Password -->
                <form v-else @submit.prevent="resetPassword" class="space-y-5">
                    <div>
                        <label for="password" class="block text-sm font-medium text-secondary-700 mb-2">Password Baru</label>
                        <div class="relative">
                            <div class="absolute left-4 top-1/2 -translate-y-1/2 text-secondary-400 pointer-events-none z-10">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/>
                                </svg>
                            </div>
                            <input
                                ref="passwordInput"
                                :type="showPassword ? 'text' : 'password'"
                                id="password"
                                v-model="form.password"
                                @input="clearFeedback"
                                minlength="8"
                                required
                                class="form-input w-full rounded-xl transition-all"
                                :class="[
                                    errorMessage
                                        ? 'border-rose-300 focus:border-rose-500 focus:ring-rose-200/60 bg-rose-50/15'
                                        : 'border-secondary-300 focus:border-primary-500 focus:ring-primary-500 bg-white'
                                ]"
                                style="padding-left: 3rem; padding-right: 3rem;"
                                placeholder="Minimal 8 karakter"
                            />
                            <button
                                type="button"
                                @click="showPassword = !showPassword"
                                class="absolute right-4 top-1/2 -translate-y-1/2 text-secondary-400 hover:text-secondary-600 focus:outline-none"
                            >
                                <svg v-if="!showPassword" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                                <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="password_confirmation" class="block text-sm font-medium text-secondary-700 mb-2">Konfirmasi Password Baru</label>
                        <div class="relative">
                            <div class="absolute left-4 top-1/2 -translate-y-1/2 text-secondary-400 pointer-events-none z-10">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                                </svg>
                            </div>
                            <input
                                :type="showConfirmPassword ? 'text' : 'password'"
                                id="password_confirmation"
                                v-model="form.password_confirmation"
                                @input="clearFeedback"
                                minlength="8"
                                required
                                class="form-input w-full rounded-xl transition-all"
                                :class="[
                                    errorMessage
                                        ? 'border-rose-300 focus:border-rose-500 focus:ring-rose-200/60 bg-rose-50/15'
                                        : 'border-secondary-300 focus:border-primary-500 focus:ring-primary-500 bg-white'
                                ]"
                                style="padding-left: 3rem; padding-right: 3rem;"
                                placeholder="Ulangi password baru"
                            />
                            <button
                                type="button"
                                @click="showConfirmPassword = !showConfirmPassword"
                                class="absolute right-4 top-1/2 -translate-y-1/2 text-secondary-400 hover:text-secondary-600 focus:outline-none"
                            >
                                <svg v-if="!showConfirmPassword" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                </svg>
                                <svg v-else class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="btn btn-primary w-full py-3.5 text-base shadow-sm shadow-primary-500/30 flex items-center justify-center font-semibold disabled:opacity-70"
                    >
                        <svg v-if="form.processing" class="animate-spin -ml-1 mr-3 h-5 w-5 text-white" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Password Baru' }}
                    </button>
                </form>

                <!-- Back to Login -->
                <div class="mt-6 text-center">
                    <Link
                        :href="route('login')"
                        class="inline-flex items-center gap-1.5 text-sm font-medium text-secondary-600 hover:text-primary-600 transition-colors"
                    >
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                        Kembali ke halaman Login
                    </Link>
                </div>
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
