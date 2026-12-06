/**
 * Resolves breadcrumbs hierarchy based on current route or component,
 * 100% aligned with the exact sidebar accordion and menu names.
 *
 * @param {Function} currentRoute - Ziggy's route().current function
 * @param {string} component - Inertia component name (e.g. 'Owner/Dashboard/Index')
 * @returns {Array<{ label: string, href?: string }>}
 */
export function getBreadcrumbs(currentRoute, component = '') {
    const isRoute = (pattern) => {
        try {
            return typeof currentRoute === 'function' && currentRoute(pattern);
        } catch (e) {
            return false;
        }
    };

    const safeRoute = (name, params) => {
        try {
            if (typeof route === 'function') {
                return route(name, params);
            }
        } catch (e) {
            return null;
        }
        return null;
    };

    // ==========================================
    // 1. OWNER ROUTES
    // ==========================================

    // Dashboard
    if (isRoute('owner.dashboard') || component === 'Owner/Dashboard/Index') {
        return [{ label: 'Dashboard' }];
    }

    // MANAJEMEN -> Karyawan
    if (isRoute('owner.management.employees.pending.*')) {
        return [
            { label: 'Karyawan', href: safeRoute('owner.management.employees.index') },
            { label: 'Menunggu Persetujuan' },
        ];
    }
    if (isRoute('owner.management.employees.create')) {
        return [
            { label: 'Karyawan', href: safeRoute('owner.management.employees.index') },
            { label: 'Tambah Karyawan' },
        ];
    }
    if (isRoute('owner.management.employees.import*')) {
        return [
            { label: 'Karyawan', href: safeRoute('owner.management.employees.index') },
            { label: 'Import Karyawan' },
        ];
    }
    if (isRoute('owner.management.employees.edit')) {
        return [
            { label: 'Karyawan', href: safeRoute('owner.management.employees.index') },
            { label: 'Edit Karyawan' },
        ];
    }
    if (isRoute('owner.management.employees.show')) {
        return [
            { label: 'Karyawan', href: safeRoute('owner.management.employees.index') },
            { label: 'Detail Karyawan' },
        ];
    }
    if (isRoute('owner.management.employees.*')) {
        return [
            { label: 'Karyawan' },
            { label: 'Daftar Karyawan' },
        ];
    }

    // MANAJEMEN -> Perusahaan
    if (isRoute('owner.management.company.profile.*')) {
        return [
            { label: 'Perusahaan' },
            { label: 'Informasi Perusahaan' },
        ];
    }
    if (isRoute('owner.management.company.branches.*')) {
        return [
            { label: 'Perusahaan' },
            { label: 'Cabang' },
        ];
    }
    if (isRoute('owner.management.company.divisions.*')) {
        return [
            { label: 'Perusahaan' },
            { label: 'Divisi' },
        ];
    }
    if (isRoute('owner.management.company.positions.*')) {
        return [
            { label: 'Perusahaan' },
            { label: 'Jabatan' },
        ];
    }

    // MANAJEMEN -> Penjadwalan (Matches sidebar accordion 'Penjadwalan')
    if (isRoute('owner.management.schedules.shifts.*')) {
        return [
            { label: 'Penjadwalan' },
            { label: 'Shift Kerja' },
        ];
    }
    if (isRoute('owner.management.schedules.holidays.*')) {
        return [
            { label: 'Penjadwalan' },
            { label: 'Hari Libur' },
        ];
    }
    if (isRoute('owner.management.schedules.work.*')) {
        return [
            { label: 'Penjadwalan' },
            { label: 'Jadwal Kerja' },
        ];
    }
    if (isRoute('owner.management.schedules.swap-personal.*')) {
        return [
            { label: 'Penjadwalan' },
            { label: 'Tukar Jadwal Pribadi' },
        ];
    }
    if (isRoute('owner.management.schedules.swap-team.*')) {
        return [
            { label: 'Penjadwalan' },
            { label: 'Tukar Jadwal Tim' },
        ];
    }

    // MANAJEMEN -> Cuti
    if (isRoute('owner.management.leaves.pending.*')) {
        return [
            { label: 'Cuti', href: safeRoute('owner.management.leaves.index') },
            { label: 'Menunggu Persetujuan' },
        ];
    }
    if (isRoute('owner.management.leaves.balance.*')) {
        return [
            { label: 'Cuti', href: safeRoute('owner.management.leaves.index') },
            { label: 'Sisa Cuti' },
        ];
    }
    if (isRoute('owner.management.leaves.categories.*')) {
        return [
            { label: 'Cuti', href: safeRoute('owner.management.leaves.index') },
            { label: 'Kategori Cuti' },
        ];
    }
    if (isRoute('owner.management.leaves.*')) {
        return [
            { label: 'Cuti' },
            { label: 'Data Cuti' },
        ];
    }

    // MANAJEMEN -> Lembur
    if (isRoute('owner.management.overtimes.pending.*')) {
        return [
            { label: 'Lembur', href: safeRoute('owner.management.overtimes.index') },
            { label: 'Menunggu Persetujuan' },
        ];
    }
    if (isRoute('owner.management.overtimes.*')) {
        return [
            { label: 'Lembur' },
            { label: 'Data Lembur' },
        ];
    }

    // KEUANGAN -> Klaim Biaya
    if (isRoute('owner.finance.reimbursements.pending.*')) {
        return [
            { label: 'Klaim Biaya', href: safeRoute('owner.finance.reimbursements.index') },
            { label: 'Menunggu Persetujuan' },
        ];
    }
    if (isRoute('owner.finance.reimbursements.create')) {
        return [
            { label: 'Klaim Biaya', href: safeRoute('owner.finance.reimbursements.index') },
            { label: 'Input Klaim Baru' },
        ];
    }
    if (isRoute('owner.finance.reimbursements.show')) {
        return [
            { label: 'Klaim Biaya', href: safeRoute('owner.finance.reimbursements.index') },
            { label: 'Detail Klaim Biaya' },
        ];
    }
    if (isRoute('owner.finance.reimbursements.*')) {
        return [
            { label: 'Klaim Biaya' },
            { label: 'Data Klaim Biaya' },
        ];
    }

    // KEUANGAN -> Pinjaman (Matches sidebar accordion 'Pinjaman')
    if (isRoute('owner.finance.loans.pending.*')) {
        return [
            { label: 'Pinjaman', href: safeRoute('owner.finance.loans.index') },
            { label: 'Menunggu Persetujuan' },
        ];
    }
    if (isRoute('owner.finance.loans.create')) {
        return [
            { label: 'Pinjaman', href: safeRoute('owner.finance.loans.index') },
            { label: 'Input Pinjaman Baru' },
        ];
    }
    if (isRoute('owner.finance.loans.show')) {
        return [
            { label: 'Pinjaman', href: safeRoute('owner.finance.loans.index') },
            { label: 'Detail Pinjaman' },
        ];
    }
    if (isRoute('owner.finance.loans.settings.*')) {
        return [
            { label: 'Pengaturan' },
            { label: 'Pengaturan Pinjaman' },
        ];
    }
    if (isRoute('owner.finance.loans.*')) {
        return [
            { label: 'Pinjaman' },
            { label: 'Data Pinjaman' },
        ];
    }

    // KEUANGAN -> Penggajian
    if (isRoute('owner.finance.payrolls.master.*')) {
        return [
            { label: 'Penggajian', href: safeRoute('owner.finance.payrolls.index') },
            { label: 'Master Gaji' },
        ];
    }
    if (isRoute('owner.finance.payrolls.settings.*')) {
        return [
            { label: 'Pengaturan' },
            { label: 'Pengaturan Penggajian' },
        ];
    }
    if (isRoute('owner.finance.payrolls.items.*')) {
        return [
            { label: 'Penggajian', href: safeRoute('owner.finance.payrolls.index') },
            { label: 'Rincian Gaji Karyawan' },
        ];
    }
    if (isRoute('owner.finance.payrolls.show')) {
        return [
            { label: 'Penggajian', href: safeRoute('owner.finance.payrolls.index') },
            { label: 'Detail Penggajian' },
        ];
    }
    if (isRoute('owner.finance.payrolls.*')) {
        return [
            { label: 'Penggajian' },
            { label: 'Data Penggajian' },
        ];
    }

    // KEUANGAN -> Pajak & BPJS
    if (isRoute('owner.finance.taxes.pph21*')) {
        return [
            { label: 'Pajak & BPJS' },
            { label: 'PPh 21' },
        ];
    }
    if (isRoute('owner.finance.taxes.bpjs-tk*')) {
        return [
            { label: 'Pajak & BPJS' },
            { label: 'BPJS Ketenagakerjaan' },
        ];
    }
    if (isRoute('owner.finance.taxes.bpjs-kes*')) {
        return [
            { label: 'Pajak & BPJS' },
            { label: 'BPJS Kesehatan' },
        ];
    }
    if (isRoute('owner.finance.taxes.*')) {
        return [
            { label: 'Pajak & BPJS' },
            { label: 'PPh 21 & BPJS' },
        ];
    }

    // KEUANGAN -> THR
    if (isRoute('owner.finance.thr.create')) {
        return [
            { label: 'THR', href: safeRoute('owner.finance.thr.index') },
            { label: 'Hitung THR' },
        ];
    }
    if (isRoute('owner.finance.thr.settings.*')) {
        return [
            { label: 'THR', href: safeRoute('owner.finance.thr.index') },
            { label: 'Pengaturan THR' },
        ];
    }
    if (isRoute('owner.finance.thr.show')) {
        return [
            { label: 'THR', href: safeRoute('owner.finance.thr.index') },
            { label: 'Detail THR' },
        ];
    }
    if (isRoute('owner.finance.thr.*')) {
        return [
            { label: 'THR' },
            { label: 'Data THR' },
        ];
    }

    // LAPORAN -> Kehadiran (Matches sidebar accordion 'Kehadiran')
    if (isRoute('owner.reports.attendances.recap.*')) {
        return [
            { label: 'Kehadiran', href: safeRoute('owner.reports.attendances.index') },
            { label: 'Rekap Kehadiran' },
        ];
    }
    if (isRoute('owner.reports.attendances.rate.*')) {
        return [
            { label: 'Kehadiran', href: safeRoute('owner.reports.attendances.index') },
            { label: 'Tingkat Kehadiran' },
        ];
    }
    if (isRoute('owner.reports.attendances.overtime-recap.*')) {
        return [
            { label: 'Kehadiran', href: safeRoute('owner.reports.attendances.index') },
            { label: 'Rekap Lembur' },
        ];
    }
    if (isRoute('owner.reports.attendances.*')) {
        return [
            { label: 'Kehadiran' },
            { label: 'Data Kehadiran' },
        ];
    }

    // LAPORAN -> Kinerja (Matches sidebar accordion 'Kinerja')
    if (isRoute('owner.reports.performances.daily.*')) {
        return [
            { label: 'Kinerja' },
            { label: 'Laporan Harian' },
        ];
    }
    if (isRoute('owner.reports.performances.employee.*')) {
        return [
            { label: 'Kinerja' },
            { label: 'Karyawan' },
        ];
    }
    if (isRoute('owner.reports.performances.branch.*')) {
        return [
            { label: 'Kinerja' },
            { label: 'Cabang' },
        ];
    }

    // SISTEM -> Pengumuman (Matches sidebar accordion 'Pengumuman')
    if (isRoute('owner.announcements.create')) {
        return [
            { label: 'Pengumuman', href: safeRoute('owner.announcements.index') },
            { label: 'Tambah Pengumuman' },
        ];
    }
    if (isRoute('owner.announcements.edit')) {
        return [
            { label: 'Pengumuman', href: safeRoute('owner.announcements.index') },
            { label: 'Edit Pengumuman' },
        ];
    }
    if (isRoute('owner.announcements.show')) {
        return [
            { label: 'Pengumuman', href: safeRoute('owner.announcements.index') },
            { label: 'Detail Pengumuman' },
        ];
    }
    if (isRoute('owner.announcements.*')) {
        return [
            { label: 'Pengumuman' },
            { label: 'Data Pengumuman' },
        ];
    }
    if (isRoute('owner.feedbacks.show')) {
        return [
            { label: 'Pengumuman', href: safeRoute('owner.feedbacks.index') },
            { label: 'Detail Kritik & Saran' },
        ];
    }
    if (isRoute('owner.feedbacks.*')) {
        return [
            { label: 'Pengumuman' },
            { label: 'Kritik & Saran' },
        ];
    }

    // SISTEM -> Pengaturan
    if (isRoute('owner.management.attendance.settings.*')) {
        return [
            { label: 'Pengaturan' },
            { label: 'Pengaturan Absensi' },
        ];
    }

    // Profil & Notifikasi
    if (isRoute('owner.profile.edit')) {
        return [
            { label: 'Profil Saya', href: safeRoute('owner.profile.index') },
            { label: 'Edit Profil' },
        ];
    }
    if (isRoute('owner.profile.password')) {
        return [
            { label: 'Profil Saya', href: safeRoute('owner.profile.index') },
            { label: 'Ganti Kata Sandi' },
        ];
    }
    if (isRoute('owner.profile.*')) {
        return [
            { label: 'Profil Saya' },
        ];
    }
    if (isRoute('owner.notifications.*')) {
        return [
            { label: 'Pusat Notifikasi' },
        ];
    }

    // ==========================================
    // 2. ADMIN (SUPER ADMIN) ROUTES
    // ==========================================
    if (isRoute('admin.dashboard')) {
        return [{ label: 'Dashboard' }];
    }
    if (isRoute('admin.companies.create')) {
        return [
            { label: 'Perusahaan Tenant', href: safeRoute('admin.companies.index') },
            { label: 'Daftarkan Perusahaan' },
        ];
    }
    if (isRoute('admin.companies.edit')) {
        return [
            { label: 'Perusahaan Tenant', href: safeRoute('admin.companies.index') },
            { label: 'Edit Perusahaan' },
        ];
    }
    if (isRoute('admin.companies.*')) {
        return [{ label: 'Perusahaan Tenant' }];
    }
    if (isRoute('admin.plans.*')) {
        return [{ label: 'Paket Langganan' }];
    }
    if (isRoute('admin.transactions.show')) {
        return [
            { label: 'Transaksi & Tagihan', href: safeRoute('admin.transactions.index') },
            { label: 'Detail Transaksi' },
        ];
    }
    if (isRoute('admin.transactions.edit')) {
        return [
            { label: 'Transaksi & Tagihan', href: safeRoute('admin.transactions.index') },
            { label: 'Edit Transaksi' },
        ];
    }
    if (isRoute('admin.transactions.*')) {
        return [{ label: 'Transaksi & Tagihan' }];
    }
    if (isRoute('admin.payment-tester.*')) {
        return [{ label: 'Simulasi Xendit' }];
    }
    if (isRoute('admin.settings.*')) {
        return [{ label: 'Pengaturan Platform' }];
    }
    if (isRoute('admin.profile.edit')) {
        return [{ label: 'Edit Profil' }];
    }
    if (isRoute('admin.profile.password*')) {
        return [{ label: 'Ganti Kata Sandi' }];
    }

    // Default fallback based on component name if not matched
    if (component) {
        const parts = component.split('/').filter(p => !['Index', 'AppLayout'].includes(p));
        if (parts.length > 1) {
            const last = parts[parts.length - 1].replace(/([A-Z])/g, ' $1').trim();
            const parent = parts[parts.length - 2].replace(/([A-Z])/g, ' $1').trim();
            return [{ label: parent }, { label: last }];
        }
        if (parts.length === 1) {
            return [{ label: parts[0].replace(/([A-Z])/g, ' $1').trim() }];
        }
    }

    return [{ label: 'Dashboard' }];
}
