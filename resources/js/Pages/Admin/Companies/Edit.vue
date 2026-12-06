<script setup>
import { computed } from 'vue';
import { Head, Link, useForm } from '@inertiajs/vue3';
import AppLayout from '@/Layouts/AppLayout.vue';
import Input from '@/Components/UI/Input.vue';
import Select from '@/Components/UI/Select.vue';
import Button from '@/Components/UI/Button.vue';
import { indonesiaRegions, businessTypes } from '@/data/indonesiaRegions';

const props = defineProps({
    company: Object,
});

const form = useForm({
    company_name: props.company?.name || '',
    business_type: props.company?.business_type || '',
    company_email: props.company?.email || '',
    phone: props.company?.phone || '',
    province: props.company?.province || '',
    city: props.company?.city || '',
    name: props.company?.owner?.name || '',
    email: props.company?.owner?.email || props.company?.email || '',
    password: '',
});

const businessTypeOptions = computed(() => {
    const options = businessTypes.map((item) => ({
        value: item,
        label: item,
    }));
    if (form.business_type && !businessTypes.includes(form.business_type)) {
        options.unshift({
            value: form.business_type,
            label: form.business_type,
        });
    }
    return options;
});

const provinceOptions = computed(() => {
    const list = indonesiaRegions.map((region) => ({
        value: region.name,
        label: region.name,
    }));
    if (
        form.province &&
        !indonesiaRegions.some(
            (r) => r.name.toLowerCase() === form.province.toLowerCase()
        )
    ) {
        list.unshift({ value: form.province, label: form.province });
    }
    return list;
});

const cityOptions = computed(() => {
    if (!form.province) return [];
    const region = indonesiaRegions.find(
        (r) => r.name.toLowerCase() === form.province.toLowerCase()
    );
    if (!region || !region.cities) {
        return form.city ? [{ value: form.city, label: form.city }] : [];
    }
    const list = region.cities.map((city) => ({
        value: city,
        label: city,
    }));
    if (
        form.city &&
        !region.cities.some(
            (c) => c.toLowerCase() === form.city.toLowerCase()
        )
    ) {
        list.unshift({ value: form.city, label: form.city });
    }
    return list;
});

const handleProvinceChange = (newProvince) => {
    form.province = newProvince;
    const region = indonesiaRegions.find(
        (r) => r.name.toLowerCase() === (newProvince || '').toLowerCase()
    );
    if (
        !region ||
        !region.cities.some(
            (c) => c.toLowerCase() === (form.city || '').toLowerCase()
        )
    ) {
        form.city = '';
    }
};

const submit = () => {
    form.put(route('admin.companies.update', props.company.id));
};
</script>

<template>
    <Head title="Edit Perusahaan Klien" />

    <AppLayout>
        <div class="w-full space-y-6">
            <!-- Header Section -->
            <div class="flex items-start gap-3.5 sm:gap-4">
                <Link
                    :href="route('admin.companies.index')"
                    class="group inline-flex items-center justify-center w-10 h-10 rounded-xl bg-white border border-slate-200/80 text-slate-600 hover:text-slate-900 hover:border-slate-300 hover:bg-slate-50 shadow-xs transition-all shrink-0 mt-0.5"
                    title="Kembali ke Perusahaan Tenant"
                >
                    <svg class="w-5 h-5 transition-transform duration-200 group-hover:-translate-x-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                    </svg>
                </Link>
                <div>
                    <h1 class="text-2xl font-bold text-slate-900 tracking-tight">Edit Data Perusahaan Klien</h1>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">Perbarui profil instansi dan informasi akun pemilik {{ company?.name }}.</p>
                </div>
            </div>

            <!-- Form -->
            <form @submit.prevent="submit" class="space-y-6">
                <!-- Company Information Card -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                    <div class="px-6 py-4 border-b border-slate-100 rounded-t-2xl">
                        <h2 class="text-base font-bold text-slate-900">Informasi Perusahaan Klien</h2>
                    </div>

                    <div class="p-6 space-y-5">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <Input
                                label="Nama Perusahaan"
                                v-model="form.company_name"
                                placeholder="Nama perusahaan"
                                :error="form.errors.company_name"
                                required
                            />

                            <Select
                                label="Bidang Usaha"
                                v-model="form.business_type"
                                :options="businessTypeOptions"
                                placeholder="Pilih Bidang Usaha"
                                searchable
                                :error="form.errors.business_type"
                                required
                            />
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <Input
                                label="Email Perusahaan"
                                type="email"
                                v-model="form.company_email"
                                placeholder="info@perusahaan.com"
                                :error="form.errors.company_email"
                                required
                            />

                            <Input
                                label="Nomor Telepon Kantor / Hotline"
                                v-model="form.phone"
                                placeholder="021-12345678"
                                :error="form.errors.phone"
                                required
                            />
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <Select
                                label="Provinsi"
                                v-model="form.province"
                                :options="provinceOptions"
                                placeholder="Pilih Provinsi"
                                searchable
                                :error="form.errors.province"
                                required
                                @change="handleProvinceChange"
                            />

                            <Select
                                label="Kota / Kabupaten"
                                v-model="form.city"
                                :options="cityOptions"
                                :placeholder="form.province ? 'Pilih Kota / Kabupaten' : 'Pilih Provinsi terlebih dahulu'"
                                :disabled="!form.province || cityOptions.length === 0"
                                searchable
                                :error="form.errors.city"
                                required
                            />
                        </div>
                    </div>
                </div>

                <!-- Owner Account Information Card -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                    <div class="px-6 py-4 border-b border-slate-100 rounded-t-2xl">
                        <h2 class="text-base font-bold text-slate-900">Akun Pemilik Utama (Company Owner)</h2>
                    </div>

                    <div class="p-6 space-y-5">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <Input
                                label="Nama Pemilik"
                                v-model="form.name"
                                placeholder="Nama lengkap pemilik"
                                :error="form.errors.name"
                                required
                            />

                            <Input
                                label="Email Login Utama"
                                type="email"
                                v-model="form.email"
                                placeholder="owner@perusahaan.com"
                                :error="form.errors.email"
                                required
                            />
                        </div>

                        <Input
                            label="Ubah Kata Sandi"
                            type="password"
                            password-toggle
                            v-model="form.password"
                            placeholder="Minimal 8 karakter baru"
                            help="Kosongkan jika tidak ingin mengubah kata sandi."
                            :error="form.errors.password"
                        />
                    </div>
                </div>

                <!-- Submit Button Group -->
                <div class="flex items-center justify-end gap-3 pt-2">
                    <Link :href="route('admin.companies.index')">
                        <Button variant="ghost" type="button">Batal</Button>
                    </Link>
                    <Button variant="accent" type="submit" :loading="form.processing">
                        {{ form.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}
                    </Button>
                </div>
            </form>
        </div>
    </AppLayout>
</template>
