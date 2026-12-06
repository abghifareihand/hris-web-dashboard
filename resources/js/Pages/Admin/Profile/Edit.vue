<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Button from '@/Components/UI/Button.vue';
import Input from '@/Components/UI/Input.vue';

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    user: {
        type: Object,
        required: true,
    },
});

const form = useForm({
    name: props.user?.name || '',
    email: props.user?.email || '',
});

const submit = () => {
    form.post(route('admin.profile.update'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <Head title="Edit Profil Super Admin" />

    <div class="w-full space-y-6">
        <!-- Header Section -->
        <div class="flex items-start gap-3.5 sm:gap-4">
            <Link
                :href="route('admin.dashboard')"
                class="group inline-flex items-center justify-center w-10 h-10 rounded-xl bg-white border border-slate-200/80 text-slate-600 hover:text-slate-900 hover:border-slate-300 hover:bg-slate-50 shadow-xs transition-all shrink-0 mt-0.5"
                title="Kembali ke Dashboard"
            >
                <svg class="w-5 h-5 transition-transform duration-200 group-hover:-translate-x-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
            </Link>
            <div>
                <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Edit Profil Super Admin</h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Perbarui nama tampilan dan alamat email untuk masuk ke Portal Super Admin.
                </p>
            </div>
        </div>

        <!-- Simple Form Card -->
        <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs">
            <form @submit.prevent="submit" class="p-6 space-y-5">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-5">
                    <Input
                        label="Nama Lengkap"
                        v-model="form.name"
                        :error="form.errors.name"
                        placeholder="Masukkan nama lengkap..."
                        required
                    />

                    <Input
                        type="email"
                        label="Alamat Email"
                        v-model="form.email"
                        :error="form.errors.email"
                        placeholder="admin@email.com"
                        required
                    />
                </div>

                <!-- Action Buttons -->
                <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
                    <Link :href="route('admin.dashboard')">
                        <Button type="button" variant="ghost" class="cursor-pointer">
                            Batal
                        </Button>
                    </Link>
                    <Button
                        type="submit"
                        variant="accent"
                        :loading="form.processing"
                        class="cursor-pointer"
                    >
                        Simpan Perubahan
                    </Button>
                </div>
            </form>
        </div>
    </div>
</template>
