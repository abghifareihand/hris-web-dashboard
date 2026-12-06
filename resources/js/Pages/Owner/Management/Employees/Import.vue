<script setup>
import { ref, computed } from "vue";
import { Head, Link } from "@inertiajs/vue3";
import AppLayout from "@/Layouts/AppLayout.vue";
import Button from "@/Components/UI/Button.vue";

defineOptions({
    layout: AppLayout,
});

const props = defineProps({
    counts: {
        type: Object,
        default: () => ({
            branches: 0,
            divisions: 0,
            positions: 0,
        }),
    },
});

const fileInput = ref(null);
const selectedFile = ref(null);
const isDragging = ref(false);
const uiNotice = ref(null);

const acceptedExtensions = [".xlsx", ".xls", ".csv"];
const maxSizeBytes = 10 * 1024 * 1024; // 10 MB

const masterChecklist = computed(() => [
    { label: "Cabang", count: Number(props.counts?.branches || 0) },
    { label: "Divisi", count: Number(props.counts?.divisions || 0) },
    { label: "Jabatan", count: Number(props.counts?.positions || 0) },
]);

const isMasterDataReady = computed(() =>
    masterChecklist.value.every((item) => item.count > 0)
);

const formattedFileSize = computed(() => {
    if (!selectedFile.value) return "";
    const bytes = selectedFile.value.size;
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
});

const validateAndSetFile = (file) => {
    uiNotice.value = null;
    if (!file) return;

    const lowerName = file.name.toLowerCase();
    const hasValidExt = acceptedExtensions.some((ext) => lowerName.endsWith(ext));

    if (!hasValidExt) {
        uiNotice.value = {
            type: "error",
            text: "Format file tidak didukung. Gunakan file .xlsx, .xls, atau .csv.",
        };
        return;
    }

    if (file.size > maxSizeBytes) {
        uiNotice.value = {
            type: "error",
            text: "Ukuran file melebihi batas maksimal 10MB.",
        };
        return;
    }

    selectedFile.value = file;
};

const openFilePicker = () => {
    fileInput.value?.click();
};

const onFileChange = (event) => {
    const file = event.target.files?.[0];
    validateAndSetFile(file);
};

const onDragOver = () => {
    isDragging.value = true;
};

const onDragLeave = () => {
    isDragging.value = false;
};

const onDrop = (event) => {
    isDragging.value = false;
    const file = event.dataTransfer?.files?.[0];
    validateAndSetFile(file);
};

const removeFile = () => {
    selectedFile.value = null;
    uiNotice.value = null;
    if (fileInput.value) {
        fileInput.value.value = "";
    }
};

const handleDownloadTemplate = () => {
    uiNotice.value = {
        type: "info",
        text: "Desain UI siap. Fitur unduh template Excel resmi akan diaktifkan pada tahap implementasi berikutnya.",
    };
};

const handleImportData = () => {
    if (!selectedFile.value) {
        uiNotice.value = {
            type: "error",
            text: "Silakan pilih atau drag & drop file Excel/CSV terlebih dahulu.",
        };
        return;
    }

    uiNotice.value = {
        type: "info",
        text: `File "${selectedFile.value.name}" siap diproses. Logika parsing & validasi import akan diaktifkan pada tahap berikutnya.`,
    };
};
</script>

<template>
    <Head title="Import Karyawan" />

    <div class="w-full space-y-6">
        <!-- Header -->
        <div class="flex items-start gap-3.5 sm:gap-4">
            <Link
                :href="route('owner.management.employees.index')"
                class="group inline-flex items-center justify-center w-10 h-10 rounded-xl bg-white border border-slate-200/80 text-slate-600 hover:text-slate-900 hover:border-slate-300 hover:bg-slate-50 shadow-xs transition-all shrink-0 mt-0.5"
                title="Kembali ke Daftar Karyawan"
            >
                <svg
                    class="w-5 h-5 transition-transform duration-200 group-hover:-translate-x-0.5"
                    fill="none"
                    viewBox="0 0 24 24"
                    stroke="currentColor"
                >
                    <path
                        stroke-linecap="round"
                        stroke-linejoin="round"
                        stroke-width="2"
                        d="M10 19l-7-7m0 0l7-7m-7 7h18"
                    />
                </svg>
            </Link>
            <div>
                <h1 class="text-2xl font-bold text-slate-900 tracking-tight">
                    Import Karyawan
                </h1>
                <p class="text-xs sm:text-sm text-slate-500 mt-1">
                    Tambahkan data karyawan secara massal menggunakan template Excel atau CSV.
                </p>
            </div>
        </div>

        <!-- Main 2-Column Layout -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            <!-- Left Column: Upload File -->
            <div class="lg:col-span-7 xl:col-span-8 bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                <div class="px-6 py-4 border-b border-slate-100 rounded-t-2xl">
                    <h2 class="text-base font-bold text-slate-900">
                        Upload File
                    </h2>
                </div>

                <div class="p-6 space-y-5">
                    <div>
                        <label class="block text-sm font-medium text-slate-700 mb-2">
                            File Excel / CSV
                        </label>

                        <input
                            ref="fileInput"
                            type="file"
                            accept=".xlsx,.xls,.csv"
                            class="hidden"
                            @change="onFileChange"
                        />

                        <!-- Dropzone -->
                        <div
                            role="button"
                            tabindex="0"
                            @click="openFilePicker"
                            @keydown.enter.prevent="openFilePicker"
                            @keydown.space.prevent="openFilePicker"
                            @dragover.prevent="onDragOver"
                            @dragleave.prevent="onDragLeave"
                            @drop.prevent="onDrop"
                            :class="[
                                isDragging
                                    ? 'border-primary-500 bg-primary-50/50'
                                    : selectedFile
                                        ? 'border-primary-300 bg-primary-50/20'
                                        : 'border-slate-300 hover:border-primary-400 hover:bg-slate-50/60'
                            ]"
                            class="border-2 border-dashed rounded-2xl px-6 py-10 sm:py-12 text-center transition-all cursor-pointer focus:outline-none focus:ring-2 focus:ring-primary-500/30"
                        >
                            <template v-if="!selectedFile">
                                <div class="w-12 h-12 rounded-2xl bg-slate-100 text-slate-500 flex items-center justify-center mx-auto mb-3.5">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                                    </svg>
                                </div>
                                <p class="text-sm font-semibold text-slate-700">
                                    Klik untuk memilih file atau drag &amp; drop
                                </p>
                                <p class="text-xs text-slate-400 mt-1">
                                    Format: .xlsx, .xls, .csv (Maks. 10MB)
                                </p>
                            </template>

                            <template v-else>
                                <div class="w-12 h-12 rounded-2xl bg-primary-100 text-primary-600 flex items-center justify-center mx-auto mb-3">
                                    <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                </div>
                                <p class="text-sm font-semibold text-slate-900 break-all">
                                    {{ selectedFile.name }}
                                </p>
                                <p class="text-xs text-slate-500 mt-1">
                                    {{ formattedFileSize }} • Klik area ini untuk mengganti file
                                </p>
                                <button
                                    type="button"
                                    @click.stop="removeFile"
                                    class="inline-flex items-center gap-1 mt-3 text-xs font-medium text-danger-600 hover:text-danger-500 hover:underline"
                                >
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                    Hapus file
                                </button>
                            </template>
                        </div>
                    </div>

                    <!-- Inline Feedback Notice -->
                    <div
                        v-if="uiNotice"
                        :class="[
                            uiNotice.type === 'error'
                                ? 'bg-danger-50 border-rose-200 text-danger-600'
                                : 'bg-primary-50 border-primary-200 text-primary-800'
                        ]"
                        class="flex items-start gap-2.5 px-4 py-3 rounded-xl border text-xs sm:text-sm"
                    >
                        <svg class="w-4 h-4 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path
                                v-if="uiNotice.type === 'error'"
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                            />
                            <path
                                v-else
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"
                            />
                        </svg>
                        <span>{{ uiNotice.text }}</span>
                    </div>

                    <!-- Action Buttons -->
                    <div class="flex flex-wrap items-center justify-end gap-3 pt-1">
                        <Button variant="secondary" @click="handleDownloadTemplate">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4" />
                            </svg>
                            Download Template
                        </Button>

                        <Button variant="primary" @click="handleImportData">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                            </svg>
                            Import Data
                        </Button>
                    </div>
                </div>
            </div>

            <!-- Right Column: Panduan & Data Master -->
            <div class="lg:col-span-5 xl:col-span-4 space-y-6">
                <!-- Card 1: Panduan Import -->
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs">
                    <div class="px-6 py-4 border-b border-slate-100 rounded-t-2xl">
                        <h2 class="text-base font-bold text-slate-900">
                            Panduan Import
                        </h2>
                    </div>

                    <div class="p-6 space-y-5 text-xs sm:text-[13px] text-slate-600 leading-relaxed">
                        <!-- Callout Persiapan -->
                        <div
                            :class="
                                isMasterDataReady
                                    ? 'bg-primary-50/70 border-primary-200'
                                    : 'bg-amber-50/80 border-amber-200/70'
                            "
                            class="border rounded-xl p-4 transition-colors"
                        >
                            <p
                                :class="isMasterDataReady ? 'text-primary-900' : 'text-amber-900'"
                                class="font-semibold mb-1"
                            >
                                Persiapan:
                            </p>
                            <p
                                :class="isMasterDataReady ? 'text-primary-800' : 'text-amber-800'"
                                class="mb-2"
                            >
                                {{
                                    isMasterDataReady
                                        ? 'Data master perusahaan sudah tersedia dan siap digunakan:'
                                        : 'Pastikan data master perusahaan berikut sudah tersedia terlebih dahulu:'
                                }}
                            </p>
                            <ul class="space-y-1">
                                <li
                                    v-for="item in masterChecklist"
                                    :key="item.label"
                                    :class="isMasterDataReady ? 'text-primary-800' : 'text-amber-800'"
                                    class="flex items-center gap-2"
                                >
                                    <span
                                        :class="
                                            item.count > 0
                                                ? 'text-primary-600'
                                                : 'text-amber-600'
                                        "
                                        class="text-xs font-bold"
                                    >
                                        {{ item.count > 0 ? '✓' : '•' }}
                                    </span>
                                    <span>
                                        {{ item.label }}
                                        <span
                                            :class="
                                                item.count > 0
                                                    ? isMasterDataReady
                                                        ? 'text-primary-700/80'
                                                        : 'text-amber-700/80'
                                                    : 'font-semibold text-amber-900'
                                            "
                                        >
                                            ({{ item.count > 0 ? `${item.count} tersedia` : 'belum tersedia' }})
                                        </span>
                                    </span>
                                </li>
                            </ul>
                        </div>

                        <!-- Kolom Wajib -->
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900 mb-2">
                                Kolom Wajib:
                            </h3>
                            <ul class="space-y-1">
                                <li><span class="font-medium text-slate-800">Nama Lengkap</span> - Nama lengkap karyawan</li>
                                <li><span class="font-medium text-slate-800">Email</span> - Email aktif &amp; unik untuk login</li>
                                <li><span class="font-medium text-slate-800">No. Telepon</span> - Nomor HP / WhatsApp aktif</li>
                                <li><span class="font-medium text-slate-800">Siklus Gaji</span> - Bulanan / Mingguan / Harian</li>
                            </ul>
                        </div>

                        <!-- Kolom Referensi -->
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900 mb-2">
                                Kolom Referensi:
                            </h3>
                            <ul class="space-y-1">
                                <li><span class="font-medium text-slate-800">Nama Cabang</span> - Mengacu ke data cabang</li>
                                <li><span class="font-medium text-slate-800">Nama Divisi</span> - Mengacu ke data divisi</li>
                                <li><span class="font-medium text-slate-800">Nama Jabatan</span> - Mengacu ke data jabatan</li>
                            </ul>
                        </div>

                        <!-- Format Data -->
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900 mb-2">
                                Format Data:
                            </h3>
                            <ul class="space-y-1">
                                <li><span class="font-medium text-slate-800">Tanggal</span> - DD/MM/YYYY (misal 15/12/2026)</li>
                                <li><span class="font-medium text-slate-800">Jenis Kelamin</span> - Laki-laki / Perempuan</li>
                                <li><span class="font-medium text-slate-800">Nominal Gaji</span> - Angka tanpa titik/koma</li>
                            </ul>
                        </div>
                    </div>
                </div>

                <!-- Card 2: Data Master Terkait -->
                <div
                    v-if="$can('company_branches', 'view') || $can('company_divisions', 'view') || $can('company_positions', 'view')"
                    class="bg-white rounded-2xl border border-slate-200/80 shadow-xs"
                >
                    <div class="px-6 py-4 border-b border-slate-100 rounded-t-2xl">
                        <h2 class="text-base font-bold text-slate-900">
                            Kelola Data Master
                        </h2>
                    </div>

                    <div class="p-6">
                        <p class="text-xs sm:text-[13px] text-slate-500 mb-3.5">
                            Lengkapi data master berikut terlebih dahulu sebelum import:
                        </p>

                        <div class="space-y-2.5">
                            <Link
                                v-if="$can('company_branches', 'view')"
                                :href="route('owner.management.company.branches.index')"
                                class="flex items-center justify-between gap-2 text-sm font-medium text-primary-600 hover:text-primary-700 group py-1"
                            >
                                <span class="inline-flex items-center gap-2">
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4" />
                                    </svg>
                                    Kelola Data Cabang
                                </span>
                                <span class="text-xs text-slate-400 group-hover:text-primary-600 transition-colors">→</span>
                            </Link>

                            <Link
                                v-if="$can('company_divisions', 'view')"
                                :href="route('owner.management.company.divisions.index')"
                                class="flex items-center justify-between gap-2 text-sm font-medium text-primary-600 hover:text-primary-700 group py-1"
                            >
                                <span class="inline-flex items-center gap-2">
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                                    </svg>
                                    Kelola Data Divisi
                                </span>
                                <span class="text-xs text-slate-400 group-hover:text-primary-600 transition-colors">→</span>
                            </Link>

                            <Link
                                v-if="$can('company_positions', 'view')"
                                :href="route('owner.management.company.positions.index')"
                                class="flex items-center justify-between gap-2 text-sm font-medium text-primary-600 hover:text-primary-700 group py-1"
                            >
                                <span class="inline-flex items-center gap-2">
                                    <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z" />
                                    </svg>
                                    Kelola Data Jabatan
                                </span>
                                <span class="text-xs text-slate-400 group-hover:text-primary-600 transition-colors">→</span>
                            </Link>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
