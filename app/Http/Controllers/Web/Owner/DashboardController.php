<?php

namespace App\Http\Controllers\Web\Owner;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ScopesDataByPermission;
use App\Models\Employee;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\LeaveCategory;
use App\Models\Overtime;
use App\Models\Payroll;
use App\Models\Division;
use App\Models\Reimbursement;
use App\Models\Loan;
use App\Models\Announcement;
use App\Models\PendingEmployee;
use App\Models\SwapPersonal;
use App\Models\SwapTeam;
use App\Models\Feedback;
use App\Models\Holiday;
use Illuminate\Http\Request;
use Carbon\Carbon;
use Inertia\Inertia;

class DashboardController extends Controller
{
    use ScopesDataByPermission;

    public function index()
    {
        $user = auth()->user();
        $company = $user->getCompany();

        if (!$company) {
            abort(403, 'Akses ditolak.');
        }

        $isOwner = $user->isOwner() || $user->isAdmin();

        // 1. EVALUASI IZIN BERDASARKAN RBAC
        $canViewEmployees = $isOwner || $user->hasPermission('employees', 'view', 'web');
        $canViewAttendances = $isOwner || $user->hasPermission('attendances', 'view', 'web');
        $canViewLeaves = $isOwner || $user->hasPermission('leaves', 'view', 'web');
        $canViewPayrolls = $isOwner || $user->hasPermission('payrolls', 'view', 'web');
        $canViewOvertimes = $isOwner || $user->hasPermission('overtimes', 'view', 'web');
        $canViewReimbursements = $isOwner || $user->hasPermission('reimbursements', 'view', 'web');
        $canViewLoans = $isOwner || $user->hasPermission('loans', 'view', 'web');
        $canViewAnnouncements = $isOwner || $user->hasPermission('announcements', 'view', 'web');
        $canViewFeedbacks = $isOwner || $user->hasPermission('feedbacks', 'view', 'web');
        $canViewSchedules = $isOwner || $user->hasPermission('schedules', 'view', 'web');
        $canViewShifts = $isOwner || $user->hasPermission('shifts', 'view', 'web');
        $canViewHolidays = $isOwner || $user->hasPermission('holidays', 'view', 'web');
        $canViewSwaps = $isOwner || $user->hasPermission('swap_schedules', 'view', 'web');

        // Hak persetujuan (approval) - hanya jika memiliki aksi edit pada modul terkait
        $canApproveEmployees = $isOwner || $user->hasPermission('employees', 'edit', 'web');
        $canApproveLeaves = $isOwner || $user->hasPermission('leaves', 'edit', 'web');
        $canApproveOvertimes = $isOwner || $user->hasPermission('overtimes', 'edit', 'web');
        $canApproveReimbursements = $isOwner || $user->hasPermission('reimbursements', 'edit', 'web');
        $canApproveLoans = $isOwner || $user->hasPermission('loans', 'edit', 'web');
        $canApproveSwaps = $isOwner || $user->hasPermission('swap_schedules', 'edit', 'web');

        $hasAnyWebPermission = $isOwner || $canViewEmployees || $canViewAttendances || $canViewLeaves
            || $canViewPayrolls || $canViewOvertimes || $canViewReimbursements || $canViewLoans
            || $canViewAnnouncements || $canViewFeedbacks || $canViewSchedules || $canViewShifts
            || $canViewHolidays || $canViewSwaps;

        $today = Carbon::today();
        $todayStr = $today->toDateString();

        // Scoping dasar karyawan
        $empBaseQuery = $this->scopeBranchDivision(Employee::where('company_id', $company->id));

        // 2. STATS UTAMA (4 KARTU ATAS)
        $totalEmployees = $canViewEmployees ? (clone $empBaseQuery)->count() : null;
        $newEmployeesThisMonth = $canViewEmployees
            ? (clone $empBaseQuery)->whereYear('joined_at', $today->year)->whereMonth('joined_at', $today->month)->count()
            : 0;

        $todayPresentCount = null;
        $attendanceRate = 0;
        if ($canViewAttendances) {
            $todayPresentCount = $this->scopeByEmployeeRelation(
                Attendance::where('company_id', $company->id)
                    ->whereDate('date', $todayStr)
                    ->where(function ($q) {
                        $q->whereNotNull('clock_in_time')
                          ->orWhereIn('attendance_status', ['present', 'good', 'very_good', 'fair', 'late']);
                    })
            )->count();
            $totalCountForRate = $totalEmployees ?? (clone $empBaseQuery)->count();
            $attendanceRate = $totalCountForRate > 0 ? round(($todayPresentCount / $totalCountForRate) * 100, 1) : 0;
        }

        $pendingLeavesCount = $canViewLeaves
            ? $this->scopeByEmployeeRelation(LeaveRequest::where('company_id', $company->id)->where('status', 'pending'))->count()
            : null;

        // Estimasi Payroll - HANYA JIKA MEMILIKI HAK AKSES PAYROLL
        $formattedPayroll = null;
        if ($canViewPayrolls) {
            $currentMonthPayroll = Payroll::where('company_id', $company->id)
                ->whereYear('start_date', $today->year)
                ->whereMonth('start_date', $today->month)
                ->first();

            if ($currentMonthPayroll && $currentMonthPayroll->total_amount > 0) {
                $estimatedPayrollAmount = $currentMonthPayroll->total_amount;
            } else {
                $estimatedPayrollAmount = (clone $empBaseQuery)
                    ->selectRaw('SUM(basic_salary + fixed_allowance) as total')
                    ->value('total') ?? 0;
            }

            if ($estimatedPayrollAmount >= 1000000000) {
                $formattedPayroll = 'Rp ' . number_format($estimatedPayrollAmount / 1000000000, 1, ',', '.') . ' M';
            } elseif ($estimatedPayrollAmount >= 1000000) {
                $formattedPayroll = 'Rp ' . number_format($estimatedPayrollAmount / 1000000, 1, ',', '.') . ' Jt';
            } else {
                $formattedPayroll = 'Rp ' . number_format($estimatedPayrollAmount, 0, ',', '.');
            }
        }

        // 3. STATISTIK 30 HARI TERAKHIR
        $thirtyDaysAgo = Carbon::now()->subDays(30);
        $stats30Days = [
            'avg_work_hours' => '8.0',
            'total_overtime' => 0,
            'total_lateness' => 0,
        ];

        if ($canViewAttendances) {
            $driver = \DB::connection()->getDriverName();
            if ($driver === 'sqlite') {
                $attendances = $this->scopeByEmployeeRelation(
                    Attendance::where('company_id', $company->id)
                        ->where('date', '>=', $thirtyDaysAgo->toDateString())
                        ->whereNotNull('clock_in_time')
                        ->whereNotNull('clock_out_time')
                )->get(['clock_in_time', 'clock_out_time']);

                $avgWorkMinutes = $attendances->isNotEmpty()
                    ? $attendances->avg(function ($att) {
                        $in = Carbon::parse($att->clock_in_time);
                        $out = Carbon::parse($att->clock_out_time);
                        return $out->greaterThan($in) ? $out->diffInMinutes($in) : 0;
                    })
                    : null;
            } else {
                $avgWorkMinutes = $this->scopeByEmployeeRelation(
                    Attendance::where('company_id', $company->id)
                        ->where('date', '>=', $thirtyDaysAgo->toDateString())
                        ->whereNotNull('clock_in_time')
                        ->whereNotNull('clock_out_time')
                )->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, clock_in_time, clock_out_time)) as avg_min')->value('avg_min');
            }
            $stats30Days['avg_work_hours'] = $avgWorkMinutes ? number_format($avgWorkMinutes / 60, 1, '.', '') : '8.0';

            $stats30Days['total_lateness'] = $this->scopeByEmployeeRelation(
                Attendance::where('company_id', $company->id)
                    ->where('date', '>=', $thirtyDaysAgo->toDateString())
                    ->where('late_minutes', '>', 0)
            )->count();
        }

        if ($canViewOvertimes) {
            $totalOvertimeMinutes = $this->scopeByEmployeeRelation(
                Overtime::where('company_id', $company->id)
                    ->where('date', '>=', $thirtyDaysAgo->toDateString())
                    ->where('status', 'approved')
            )->sum('duration_minutes');
            $stats30Days['total_overtime'] = round($totalOvertimeMinutes / 60);
        }

        // 4. CHARTS DATA (DINAMIS SESUAI IZIN)
        $chartData = [
            'attendance' => null,
            'payroll' => null,
            'department' => null,
            'leave' => null,
            'late' => null,
        ];

        if ($canViewAttendances) {
            $attendanceLabels = [];
            $attendanceDataHadir = [];
            $attendanceDataTerlambat = [];
            for ($i = 13; $i >= 0; $i--) {
                $d = Carbon::today()->subDays($i);
                $dStr = $d->toDateString();
                $attendanceLabels[] = $d->translatedFormat('d M');

                $hadir = $this->scopeByEmployeeRelation(
                    Attendance::where('company_id', $company->id)
                        ->whereDate('date', $dStr)
                        ->whereNotNull('clock_in_time')
                        ->where('late_minutes', 0)
                )->count();

                $terlambat = $this->scopeByEmployeeRelation(
                    Attendance::where('company_id', $company->id)
                        ->whereDate('date', $dStr)
                        ->where('late_minutes', '>', 0)
                )->count();

                $attendanceDataHadir[] = $hadir;
                $attendanceDataTerlambat[] = $terlambat;
            }
            $chartData['attendance'] = [
                'labels' => $attendanceLabels,
                'data_hadir' => $attendanceDataHadir,
                'data_terlambat' => $attendanceDataTerlambat,
            ];

            $lateCountsPerEmployee = $this->scopeByEmployeeRelation(
                Attendance::where('company_id', $company->id)
                    ->where('date', '>=', $thirtyDaysAgo->toDateString())
                    ->where('late_minutes', '>', 0)
            )->selectRaw('employee_id, count(*) as total_late')
            ->groupBy('employee_id')
            ->pluck('total_late', 'employee_id');

            $onTimeCount = 0;
            $late1to3Count = 0;
            $lateOver3Count = 0;
            $allScopedEmpIds = (clone $empBaseQuery)->pluck('id');
            foreach ($allScopedEmpIds as $eId) {
                $lCount = $lateCountsPerEmployee[$eId] ?? 0;
                if ($lCount == 0) {
                    $onTimeCount++;
                } elseif ($lCount <= 3) {
                    $late1to3Count++;
                } else {
                    $lateOver3Count++;
                }
            }
            $chartData['late'] = [
                'labels' => ['Tepat Waktu', 'Terlambat 1-3x', 'Terlambat >3x'],
                'data' => [$onTimeCount, $late1to3Count, $lateOver3Count],
                'colors' => ['#10b981', '#f59e0b', '#ef4444'],
            ];
        }

        if ($canViewEmployees) {
            $divisions = Division::where('company_id', $company->id)->get();
            $allowedDivIds = $this->getAllowedDivisionIds();
            if ($allowedDivIds !== null) {
                $divisions = $divisions->whereIn('id', $allowedDivIds);
            }
            $deptLabels = [];
            $deptData = [];
            $palette = ['#3b82f6', '#10b981', '#f59e0b', '#8b5cf6', '#ec4899', '#06b6d4', '#6366f1'];
            $deptColors = [];
            $colorIdx = 0;
            foreach ($divisions as $div) {
                $deptLabels[] = $div->name;
                $deptData[] = (clone $empBaseQuery)->where('division_id', $div->id)->count();
                $deptColors[] = $palette[$colorIdx % count($palette)];
                $colorIdx++;
            }
            if (empty($deptLabels)) {
                $deptLabels = ['Umum'];
                $deptData = [$totalEmployees ?? 0];
                $deptColors = ['#3b82f6'];
            }
            $chartData['department'] = [
                'labels' => $deptLabels,
                'data' => $deptData,
                'colors' => $deptColors,
            ];
        }

        if ($canViewPayrolls) {
            $payrollLabels = [];
            $payrollData = [];
            for ($i = 5; $i >= 0; $i--) {
                $m = Carbon::today()->subMonths($i);
                $payrollLabels[] = $m->translatedFormat('M Y');
                $pAmount = Payroll::where('company_id', $company->id)
                    ->whereYear('start_date', $m->year)
                    ->whereMonth('start_date', $m->month)
                    ->sum('total_amount');
                if ($pAmount == 0 && $i == 0 && isset($estimatedPayrollAmount)) {
                    $pAmount = $estimatedPayrollAmount;
                }
                $payrollData[] = round($pAmount / 1000000, 1);
            }
            $chartData['payroll'] = [
                'labels' => $payrollLabels,
                'data' => $payrollData,
            ];
        }

        if ($canViewLeaves) {
            $leaveCategories = LeaveCategory::where('company_id', $company->id)->get();
            $leaveLabels = [];
            $leaveData = [];
            $leaveColors = ['#3b82f6', '#10b981', '#f59e0b', '#ef4444', '#8b5cf6'];
            $leaveColorsSelected = [];
            $lColorIdx = 0;
            foreach ($leaveCategories as $cat) {
                $count = $this->scopeByEmployeeRelation(
                    LeaveRequest::where('company_id', $company->id)
                        ->where('leave_category_id', $cat->id)
                        ->where('status', 'approved')
                        ->whereYear('start_date', $today->year)
                )->count();
                $leaveLabels[] = $cat->name;
                $leaveData[] = $count;
                $leaveColorsSelected[] = $leaveColors[$lColorIdx % count($leaveColors)];
                $lColorIdx++;
            }
            if (empty($leaveLabels) || array_sum($leaveData) == 0) {
                $approvedCount = $this->scopeByEmployeeRelation(
                    LeaveRequest::where('company_id', $company->id)->where('status', 'approved')
                )->count();
                $leaveLabels = ['Cuti Disetujui', 'Lainnya'];
                $leaveData = [$approvedCount, 0];
                $leaveColorsSelected = ['#3b82f6', '#94a3b8'];
            }
            $chartData['leave'] = [
                'labels' => $leaveLabels,
                'data' => $leaveData,
                'colors' => $leaveColorsSelected,
            ];
        }

        // 5. AKTIVITAS HARI INI
        $todayAttendanceBreakdown = $canViewAttendances ? [
            'present' => $this->scopeByEmployeeRelation(Attendance::where('company_id', $company->id)->whereDate('date', $todayStr)->where('attendance_status', 'present'))->count(),
            'late' => $this->scopeByEmployeeRelation(Attendance::where('company_id', $company->id)->whereDate('date', $todayStr)->where('attendance_status', 'late'))->count(),
            'leave' => $this->scopeByEmployeeRelation(LeaveRequest::where('company_id', $company->id)->where('status', 'approved')->whereDate('start_date', '<=', $todayStr)->whereDate('end_date', '>=', $todayStr))->count(),
            'alpha' => $this->scopeByEmployeeRelation(Attendance::where('company_id', $company->id)->whereDate('date', $todayStr)->where('attendance_status', 'alpha'))->count(),
        ] : null;

        $recentClockIns = $canViewAttendances
            ? $this->scopeByEmployeeRelation(
                Attendance::with(['employee.division', 'employee.branch:id,name,timezone'])
                    ->where('company_id', $company->id)
                    ->whereDate('date', $todayStr)
                    ->whereNotNull('clock_in_time')
                    ->orderBy('clock_in_time', 'desc')
            )->take(5)->get()->map(function ($att) {
                $data = $att->toArray();
                $data['clock_in_time'] = $att->clock_in_time ? Carbon::parse($att->clock_in_time)->format('H:i:s') : null;
                $data['clock_out_time'] = $att->clock_out_time ? Carbon::parse($att->clock_out_time)->format('H:i:s') : null;
                return $data;
            })
            : [];

        $recentEmployees = $canViewEmployees
            ? $this->scopeBranchDivision(
                Employee::with('division')
                    ->where('company_id', $company->id)
                    ->orderBy('joined_at', 'desc')
            )->take(5)->get()
            : [];

        $birthdaysToday = $this->scopeBranchDivision(
            Employee::with(['division', 'user'])
                ->where('company_id', $company->id)
                ->whereHas('user', function ($q) use ($today) {
                    $q->whereMonth('birth_date', $today->month)
                      ->whereDay('birth_date', $today->day);
                })
        )->take(5)->get();

        $leavesToday = $canViewLeaves
            ? $this->scopeByEmployeeRelation(
                LeaveRequest::with(['employee.division', 'leaveCategory'])
                    ->where('company_id', $company->id)
                    ->where('status', 'approved')
                    ->whereDate('start_date', '<=', $todayStr)
                    ->whereDate('end_date', '>=', $todayStr)
            )->take(5)->get()
            : [];

        // 6. ACTION REQUIRED / PENDING APPROVALS
        // Hanya dihitung untuk item yang memiliki izin edit (persetujuan)
        $pendingApprovals = [
            'employees' => $canApproveEmployees ? $this->scopeBranchDivision(PendingEmployee::where('company_id', $company->id)->where('status', 'pending'))->count() : 0,
            'leaves' => $canApproveLeaves ? $this->scopeByEmployeeRelation(LeaveRequest::where('company_id', $company->id)->where('status', 'pending'))->count() : 0,
            'overtimes' => $canApproveOvertimes ? $this->scopeByEmployeeRelation(Overtime::where('company_id', $company->id)->where('status', 'pending'))->count() : 0,
            'reimbursements' => $canApproveReimbursements ? $this->scopeByEmployeeRelation(Reimbursement::where('company_id', $company->id)->where('status', 'pending'))->count() : 0,
            'loans' => $canApproveLoans ? $this->scopeByEmployeeRelation(Loan::where('company_id', $company->id)->where('status', 'pending'))->count() : 0,
            'swaps' => $canApproveSwaps ? (
                $this->scopeByEmployeeRelation(SwapPersonal::where('company_id', $company->id)->where('status', 'pending'))->count()
                + $this->scopeByEmployeeRelation(SwapTeam::where('company_id', $company->id)->where('status', 'pending'), 'requestor')->count()
            ) : 0,
        ];
        $totalPendingApprovals = array_sum($pendingApprovals);

        // 7. Pengumuman Aktif
        $activeAnnouncements = Announcement::with(['branch', 'division'])
            ->where('company_id', $company->id)
            ->where('start_date', '<=', $todayStr)
            ->where('end_date', '>=', $todayStr)
            ->orderBy('created_at', 'desc')
            ->take(3)
            ->get();

        // 8. Kritik & Saran
        $recentFeedbacks = [];
        $totalFeedbacksCount = 0;
        if ($canViewFeedbacks) {
            $recentFeedbacks = Feedback::with(['employee.division'])
                ->where('company_id', $company->id)
                ->orderBy('created_at', 'desc')
                ->take(4)
                ->get()
                ->map(function ($f) {
                    return [
                        'id' => $f->id,
                        'is_anonymous' => (bool) $f->is_anonymous,
                        'sender_name' => $f->is_anonymous ? 'Anonim' : ($f->employee->name ?? 'Karyawan'),
                        'sender_division' => $f->is_anonymous ? 'Identitas Dirahasiakan' : ($f->employee->division->name ?? 'Umum'),
                        'target' => $f->target,
                        'criticism' => $f->criticism,
                        'suggestion' => $f->suggestion,
                        'created_at_human' => $f->created_at ? $f->created_at->locale('id')->diffForHumans() : '-',
                    ];
                });
            $totalFeedbacksCount = Feedback::where('company_id', $company->id)->count();
        }

        // 9. Hari Libur Mendatang
        $upcomingHolidays = Holiday::where('company_id', $company->id)
            ->where('end_date', '>=', $todayStr)
            ->orderBy('start_date', 'asc')
            ->take(4)
            ->get()
            ->map(function ($h) {
                return [
                    'id' => $h->id,
                    'name' => $h->name,
                    'start_date' => $h->start_date ? Carbon::parse($h->start_date)->translatedFormat('d M Y') : '-',
                    'end_date' => $h->end_date ? Carbon::parse($h->end_date)->translatedFormat('d M Y') : '-',
                    'days_count' => $h->start_date && $h->end_date ? (Carbon::parse($h->start_date)->diffInDays(Carbon::parse($h->end_date)) + 1) : 1,
                ];
            });

        // 10. Pintasan Menu Kerja Cepat (Quick Links)
        $quickLinks = [];
        $candidates = [
            ['key' => 'employees', 'title' => 'Data Karyawan', 'desc' => 'Daftar & kelola data pegawai', 'route' => 'owner.management.employees.index', 'icon' => 'users'],
            ['key' => 'shifts', 'title' => 'Shift Kerja', 'desc' => 'Jam operasional & jam presensi', 'route' => 'owner.management.schedules.shifts.index', 'icon' => 'clock'],
            ['key' => 'holidays', 'title' => 'Hari Libur', 'desc' => 'Daftar libur nasional & cuti bersama', 'route' => 'owner.management.schedules.holidays.index', 'icon' => 'calendar-days'],
            ['key' => 'schedules', 'title' => 'Jadwal Kerja', 'desc' => 'Plotting kalender jadwal tim', 'route' => 'owner.management.schedules.work.index', 'icon' => 'calendar'],
            ['key' => 'swap_schedules', 'title' => 'Tukar Shift', 'desc' => 'Tukar shift jadwal tim & pribadi', 'route' => 'owner.management.schedules.swap-personal.index', 'icon' => 'switch'],
            ['key' => 'leaves', 'title' => 'Cuti & Izin', 'desc' => 'Kelola pengajuan cuti pegawai', 'route' => 'owner.management.leaves.index', 'icon' => 'document'],
            ['key' => 'overtimes', 'title' => 'Lembur', 'desc' => 'Pengajuan & persetujuan lembur', 'route' => 'owner.management.overtimes.index', 'icon' => 'fire'],
            ['key' => 'reimbursements', 'title' => 'Klaim Biaya', 'desc' => 'Klaim pengeluaran kas operasional', 'route' => 'owner.finance.reimbursements.index', 'icon' => 'receipt'],
            ['key' => 'loans', 'title' => 'Pinjaman & Kasbon', 'desc' => 'Pinjaman & kasbon karyawan', 'route' => 'owner.finance.loans.index', 'icon' => 'cash'],
            ['key' => 'payrolls', 'title' => 'Penggajian', 'desc' => 'Gaji & unduh slip karyawan', 'route' => 'owner.finance.payrolls.index', 'icon' => 'calculator'],
            ['key' => 'attendances', 'title' => 'Laporan Absensi', 'desc' => 'Log presensi & rekap kehadiran', 'route' => 'owner.reports.attendances.index', 'icon' => 'chart'],
            ['key' => 'announcements', 'title' => 'Pengumuman', 'desc' => 'Publikasi info resmi kantor', 'route' => 'owner.announcements.index', 'icon' => 'megaphone'],
            ['key' => 'feedbacks', 'title' => 'Kritik & Saran', 'desc' => 'Kotak aspirasi & masukan tim', 'route' => 'owner.feedbacks.index', 'icon' => 'chat'],
        ];

        foreach ($candidates as $cand) {
            if ($isOwner || $user->hasPermission($cand['key'], 'view', 'web')) {
                $quickLinks[] = $cand;
            }
        }

        return Inertia::render('Owner/Dashboard/Index', [
            'hasAnyWebPermission' => $hasAnyWebPermission,
            'isOwner' => $isOwner,
            'permissions' => [
                'employees' => $canViewEmployees,
                'attendances' => $canViewAttendances,
                'leaves' => $canViewLeaves,
                'payrolls' => $canViewPayrolls,
                'overtimes' => $canViewOvertimes,
                'reimbursements' => $canViewReimbursements,
                'loans' => $canViewLoans,
                'announcements' => $canViewAnnouncements,
                'feedbacks' => $canViewFeedbacks,
                'schedules' => $canViewSchedules,
                'shifts' => $canViewShifts,
                'holidays' => $canViewHolidays,
                'swap_schedules' => $canViewSwaps,
            ],
            'totalEmployees' => $totalEmployees,
            'newEmployeesThisMonth' => $newEmployeesThisMonth,
            'todayPresentCount' => $todayPresentCount,
            'attendanceRate' => $attendanceRate,
            'pendingLeavesCount' => $pendingLeavesCount,
            'formattedPayroll' => $formattedPayroll,
            'chartData' => $chartData,
            'stats30Days' => $stats30Days,
            'todayAttendanceBreakdown' => $todayAttendanceBreakdown,
            'recentClockIns' => $recentClockIns,
            'recentEmployees' => $recentEmployees,
            'birthdaysToday' => $birthdaysToday,
            'leavesToday' => $leavesToday,
            'pendingApprovals' => $pendingApprovals,
            'totalPendingApprovals' => $totalPendingApprovals,
            'activeAnnouncements' => $activeAnnouncements,
            'recentFeedbacks' => $recentFeedbacks,
            'totalFeedbacksCount' => $totalFeedbacksCount,
            'upcomingHolidays' => $upcomingHolidays,
            'quickLinks' => $quickLinks,
        ]);
    }
}
