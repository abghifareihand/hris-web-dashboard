<?php

namespace App\Http\Controllers\Web\Owner\Finance;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\Employee;
use App\Models\Branch;
use App\Models\Division;
use App\Models\Attendance;
use App\Models\LeaveRequest;
use App\Models\Overtime;
use App\Models\WorkSchedule;
use App\Models\LoanInstallment;
use App\Models\Reimbursement;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Barryvdh\DomPDF\Facade\Pdf;
use App\Exports\PayrollSummaryExport;
use App\Exports\BankTransferExport;
use Maatwebsite\Excel\Facades\Excel;

class PayrollController extends Controller
{
    public function master(Request $request)
    {
        $company = auth()->user()->company;
        
        $query = Employee::where('company_id', $company->id)
            ->with(['user:id,avatar', 'branch:id,name', 'division:id,name', 'position:id,name']);

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('nip', 'like', "%{$search}%");
            });
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->input('branch_id'));
        }

        if ($request->filled('division_id')) {
            $query->where('division_id', $request->input('division_id'));
        }

        if ($request->filled('salary_status')) {
            if ($request->input('salary_status') === 'configured') {
                $query->whereNotNull('basic_salary')->where('basic_salary', '>', 0);
            } elseif ($request->input('salary_status') === 'unconfigured') {
                $query->where(function ($q) {
                    $q->whereNull('basic_salary')->orWhere('basic_salary', '<=', 0);
                });
            }
        }

        $this->scopeBranchDivision($query);

        $employees = $query->orderBy('name', 'asc')->paginate(10)->withQueryString();
        
        $bpjsTk = $company->bpjsKetenagakerjaan()->firstOrCreate(['company_id' => $company->id]);
        $bpjsKes = $company->bpjsKesehatan()->firstOrCreate(['company_id' => $company->id]);

        $branches = $this->getAllowedBranches($company->id);
        $divisions = $this->getAllowedDivisions($company->id);

        return Inertia::render('Owner/Finance/Payrolls/Master/Index', [
            'employees' => $employees,
            'bpjsTk' => $bpjsTk,
            'bpjsKes' => $bpjsKes,
            'branches' => $branches,
            'divisions' => $divisions,
            'filters' => $request->only(['search', 'branch_id', 'division_id', 'salary_status']),
        ]);
    }

    public function index(Request $request)
    {
        $company = auth()->user()->company;
        
        $query = Payroll::with(['branch:id,name', 'division:id,name'])
            ->where('company_id', $company->id)
            ->latest();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where('code', 'like', "%{$search}%");
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('start_date', [$request->input('start_date'), $request->input('end_date')]);
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->input('branch_id'));
        }

        if ($request->filled('division_id')) {
            $query->where('division_id', $request->input('division_id'));
        }
        
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $this->scopeBranchDivision($query);

        $payrolls = $query->paginate(10)->withQueryString();
        $branches = $this->getAllowedBranches($company->id);
        $divisions = $this->getAllowedDivisions($company->id);

        $statsQuery = Payroll::where('company_id', $company->id);
        $this->scopeBranchDivision($statsQuery);

        $stats = [
            'total_disbursed' => (clone $statsQuery)->where('status', 'paid')->sum('total_amount'),
            'total_in_process' => (clone $statsQuery)->where('status', 'process')->sum('total_amount'),
            'total_payrolls_count' => (clone $statsQuery)->count(),
        ];

        $empQuery = Employee::where('company_id', $company->id)->where('is_active', true);
        $this->scopeBranchDivision($empQuery);

        $activeEmployees = $empQuery->select('id', 'name', 'nip', 'basic_salary', 'branch_id', 'division_id', 'payroll_cycle')
            ->get();

        $missingSalary = $activeEmployees->filter(fn($e) => empty($e->basic_salary) || $e->basic_salary <= 0);

        $readiness = [
            'total_active' => $activeEmployees->count(),
            'missing_salary_employees' => $missingSalary->map(fn($e) => [
                'id' => $e->id,
                'name' => $e->name,
                'nip' => $e->nip,
                'branch_id' => $e->branch_id,
                'division_id' => $e->division_id,
                'payroll_cycle' => $e->payroll_cycle,
            ])->values(),
        ];

        $payrollSetting = $company->payrollSetting()->first(['is_late_penalty_active', 'late_penalty_target']) ?? [
            'is_late_penalty_active' => true,
            'late_penalty_target' => 'salary_deduction',
        ];

        return Inertia::render('Owner/Finance/Payrolls/Index', [
            'payrolls' => $payrolls,
            'branches' => $branches,
            'divisions' => $divisions,
            'stats' => $stats,
            'readiness' => $readiness,
            'payrollSetting' => $payrollSetting,
            'filters' => $request->only(['search', 'start_date', 'end_date', 'branch_id', 'division_id', 'status']),
        ]);
    }

    public function exportExcel(Request $request)
    {
        $company = auth()->user()->company;
        
        $query = Payroll::with(['branch:id,name', 'division:id,name'])
            ->where('company_id', $company->id)
            ->latest();

        if ($request->filled('search')) {
            $search = $request->input('search');
            $query->where('code', 'like', "%{$search}%");
        }

        if ($request->filled('start_date') && $request->filled('end_date')) {
            $query->whereBetween('start_date', [$request->input('start_date'), $request->input('end_date')]);
        }

        if ($request->filled('branch_id')) {
            $query->where('branch_id', $request->input('branch_id'));
        }

        if ($request->filled('division_id')) {
            $query->where('division_id', $request->input('division_id'));
        }
        
        if ($request->filled('status')) {
            $query->where('status', $request->input('status'));
        }

        $this->scopeBranchDivision($query);

        $payrolls = $query->get();

        $filename = 'Rekap-Penggajian-' . now()->format('Ymd-His') . '.xlsx';

        return Excel::download(new PayrollSummaryExport($payrolls), $filename);
    }

    public function checkEmployees()
    {
        $company = auth()->user()->company;
        $empQuery = Employee::where('company_id', $company->id)
            ->where('is_active', true);
        $this->scopeBranchDivision($empQuery);
        $employees = $empQuery->get();

        $incomplete = [];
        $completeCount = 0;
        foreach ($employees as $emp) {
            if (empty($emp->basic_salary) || $emp->basic_salary == 0) {
                $incomplete[] = $emp->name;
            } else {
                $completeCount++;
            }
        }

        if (count($incomplete) > 0) {
            $names = implode(', ', array_slice($incomplete, 0, 5));
            if (count($incomplete) > 5) {
                $names .= ' dan ' . (count($incomplete) - 5) . ' lainnya';
            }
            return redirect()->back()->with('warning', count($incomplete) . ' karyawan belum memiliki Gaji Pokok (' . $names . '). ' . $completeCount . ' karyawan lainnya sudah siap diproses.');
        }

        return redirect()->back()->with('success', 'Semua data karyawan aktif (' . $employees->count() . ' orang) lengkap, siap generate penggajian.');
    }

    public function checkOpenAttendances(Request $request)
    {
        $company = auth()->user()->company;
        $validated = $request->validate([
            'payroll_cycle' => 'required|in:monthly,weekly,daily',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'branch_id' => 'nullable|exists:branches,id',
            'division_id' => 'nullable|exists:divisions,id',
        ]);

        if (!empty($validated['branch_id']) && !$this->canAccessBranch($validated['branch_id'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk cabang yang dipilih.');
        }

        if (!empty($validated['division_id']) && !$this->canAccessDivision($validated['division_id'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk divisi yang dipilih.');
        }

        $employeeIds = $this->buildTargetEmployeesQuery(
            $company->id,
            $validated['payroll_cycle'],
            $validated['branch_id'] ?? null,
            $validated['division_id'] ?? null
        )->where('basic_salary', '>', 0)->pluck('id');

        if ($employeeIds->isEmpty()) {
            return response()->json(['count' => 0, 'items' => []]);
        }

        $openAttendances = Attendance::with('employee:id,name')
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('date', '>=', $validated['start_date'])
            ->whereDate('date', '<=', $validated['end_date'])
            ->whereNotNull('clock_in_time')
            ->whereNull('clock_out_time')
            ->whereNotIn('attendance_status', ['alpha', 'absent', 'leave'])
            ->orderBy('date')
            ->orderBy('employee_id')
            ->get();

        return response()->json([
            'count' => $openAttendances->count(),
            'items' => $openAttendances->take(8)->map(fn ($att) => [
                'id' => $att->id,
                'employee_name' => $att->employee?->name ?? '-',
                'date_formatted' => Carbon::parse($att->date)->locale('id')->isoFormat('D MMM Y'),
            ])->values(),
        ]);
    }

    public function store(Request $request)
    {
        $company = auth()->user()->company;
        $request->validate([
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'payroll_cycle' => 'required|in:monthly,weekly,daily',
            'branch_id' => 'nullable|exists:branches,id',
            'division_id' => 'nullable|exists:divisions,id',
        ], [
            'payroll_cycle.required' => 'Siklus penggajian wajib dipilih terlebih dahulu.',
            'payroll_cycle.in' => 'Siklus penggajian hanya boleh Bulanan, Mingguan, atau Harian.',
        ]);

        if ($request->filled('branch_id') && !$this->canAccessBranch($request->branch_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk cabang yang dipilih.');
        }

        if ($request->filled('division_id') && !$this->canAccessDivision($request->division_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk divisi yang dipilih.');
        }

        $allEmployees = $this->buildTargetEmployeesQuery(
            $company->id,
            $request->payroll_cycle,
            $request->branch_id,
            $request->division_id
        )->get();

        if ($allEmployees->isEmpty()) {
            return redirect()->back()->with('error', 'Tidak ada karyawan aktif untuk diproses.');
        }

        $validEmployees = $allEmployees->filter(function($emp) {
            return !empty($emp->basic_salary) && $emp->basic_salary > 0;
        });

        $skippedEmployees = $allEmployees->filter(function($emp) {
            return empty($emp->basic_salary) || $emp->basic_salary == 0;
        });

        if ($validEmployees->isEmpty()) {
            return redirect()->back()->with('error', 'Generate gagal: Semua karyawan yang dipilih belum memiliki data Gaji Pokok.');
        }

        // Cek bentrok per karyawan & irisan periode pada batch aktif (membolehkan siklus berbeda di tanggal sama, tapi cegah karyawan tergaji ganda)
        $validEmployeeIds = $validEmployees->pluck('id')->all();
        $conflictingItem = PayrollItem::with(['payroll:id,code,start_date,end_date,status,payroll_cycle', 'employee:id,name'])
            ->whereIn('employee_id', $validEmployeeIds)
            ->whereHas('payroll', function ($q) use ($company, $request) {
                $q->where('company_id', $company->id)
                  ->where('status', '!=', 'cancelled')
                  ->whereDate('start_date', '<=', $request->end_date)
                  ->whereDate('end_date', '>=', $request->start_date);
            })
            ->first();

        if ($conflictingItem && $conflictingItem->payroll) {
            $conflictBatch = $conflictingItem->payroll;
            $statusText = strtoupper($conflictBatch->status);
            $empName = $conflictingItem->employee?->name ?? 'Karyawan';
            return redirect()->back()->withInput()->with(
                'error',
                "Sebagian karyawan (mis. {$empName}) sudah masuk pada batch {$conflictBatch->code} ({$conflictBatch->start_date} s/d {$conflictBatch->end_date}, Status: {$statusText}) yang tanggalnya beririsan."
            );
        }

        $employees = $validEmployees;

        $createdPayrollId = null;

        DB::transaction(function () use ($request, $company, $employees, &$createdPayrollId) {
            $payroll = Payroll::create([
                'company_id' => $company->id,
                'code' => 'PY-' . date('Ym') . '-' . strtoupper(Str::random(4)),
                'payroll_cycle' => $request->payroll_cycle,
                'start_date' => $request->start_date,
                'end_date' => $request->end_date,
                'branch_id' => $request->branch_id,
                'division_id' => $request->division_id,
                'status' => 'process',
                'total_employees' => $employees->count(),
                'total_amount' => 0,
            ]);

            $createdPayrollId = $payroll->id;
            $totalAmount = 0;
            $bpjsTk = $company->bpjsKetenagakerjaan()->firstOrCreate(['company_id' => $company->id]);
            $bpjsKes = $company->bpjsKesehatan()->firstOrCreate(['company_id' => $company->id]);
            $payrollSetting = $company->payrollSetting()->firstOrCreate(
                ['company_id' => $company->id],
                [
                    'default_payroll_cycle' => 'monthly',
                    'monthly_working_days' => 25,
                    'weekly_working_days' => 6,
                    'is_late_penalty_active' => true,
                    'late_penalty_target' => 'salary_deduction',
                    'is_half_day_enabled' => false,
                    'half_day_threshold_percent' => 50,
                    'half_day_allowance_mode' => 'half',
                ]
            );

            $monthlyWorkingDays = (int) ($payrollSetting->monthly_working_days ?: 25);
            $weeklyWorkingDays = (int) ($payrollSetting->weekly_working_days ?: 6);
            $isHalfDayEnabled = (bool) ($payrollSetting->is_half_day_enabled ?? false);
            $halfDayThresholdPercent = (int) ($payrollSetting->half_day_threshold_percent ?: 50);
            $halfDayAllowanceMode = $payrollSetting->half_day_allowance_mode ?? 'half';

            foreach ($employees as $emp) {
                $attendances = Attendance::with('shift:id,clock_in,clock_out')
                    ->where('employee_id', $emp->id)
                    ->whereDate('date', '>=', $request->start_date)
                    ->whereDate('date', '<=', $request->end_date)
                    ->get();

                $attendedDates = $attendances->pluck('date')->map(fn($d) => Carbon::parse($d)->format('Y-m-d'))->toArray();

                $approvedLeaves = LeaveRequest::where('employee_id', $emp->id)
                    ->where('status', 'approved')
                    ->where(function($q) use ($request) {
                        $q->whereBetween('start_date', [$request->start_date, $request->end_date])
                          ->orWhereBetween('end_date', [$request->start_date, $request->end_date])
                          ->orWhere(function($sub) use ($request) {
                              $sub->where('start_date', '<=', $request->start_date)
                                  ->where('end_date', '>=', $request->end_date);
                          });
                    })
                    ->get();

                $leaveDates = [];
                foreach ($approvedLeaves as $leave) {
                    $period = CarbonPeriod::create($leave->start_date, $leave->end_date);
                    foreach ($period as $dt) {
                        $leaveDates[] = $dt->format('Y-m-d');
                    }
                }
                $leaveDates = array_unique($leaveDates);

                $scheduledWorkSchedules = WorkSchedule::with('shift:id,clock_in,clock_out')
                    ->where('employee_id', $emp->id)
                    ->where('is_day_off', false)
                    ->whereDate('date', '>=', $request->start_date)
                    ->whereDate('date', '<=', $request->end_date)
                    ->get();

                $autoAlphaDays = $this->countScheduleAutoAlphaDays(
                    $scheduledWorkSchedules,
                    $attendedDates,
                    $leaveDates,
                    $emp->joined_at
                );

                $explicitAlphaDays = $attendances->where('attendance_status', 'alpha')->count();
                $alphaDays = max($autoAlphaDays, $explicitAlphaDays);

                $workedAttendances = $attendances->whereNotIn('attendance_status', ['alpha', 'absent', 'leave']);
                $attendanceService = app(\App\Services\PayrollAttendanceService::class);
                $attendanceMetrics = $attendanceService->summarizeAttendancesForPayroll(
                    $workedAttendances,
                    $scheduledWorkSchedules->keyBy(fn ($ws) => Carbon::parse($ws->date)->format('Y-m-d')),
                    $isHalfDayEnabled,
                    $halfDayThresholdPercent
                );

                $presentDays = $attendanceMetrics['present_days'];
                $halfDayCount = $attendanceMetrics['half_day_count'];
                $standardHalfDayCount = $attendanceMetrics['standard_half_day_count'];
                $subHalfDayRatioSum = $attendanceMetrics['sub_half_day_ratio_sum'];
                $subHalfDayDeductionRatioSum = $attendanceMetrics['sub_half_day_deduction_ratio_sum'];
                $fullPresentDays = max(0, $presentDays - $halfDayCount);

                $dailyAllowanceRate = (float) ($emp->daily_allowance ?? 0);
                $allowanceBreakdown = $attendanceService->calculateDailyAllowanceBreakdown(
                    $attendanceMetrics,
                    $dailyAllowanceRate,
                    $halfDayAllowanceMode
                );
                $earnedDailyAllowance = $allowanceBreakdown['earned'];
                $grossDailyAllowance = $allowanceBreakdown['gross'];

                // Kalkulasi Gaji Pokok, Potongan Alpha, dan Potongan Setengah Hari sesuai siklus penggajian
                $cycle = $emp->payroll_cycle ?: $payrollSetting->default_payroll_cycle ?: 'monthly';
                $itemBasicSalary = (float) $emp->basic_salary;
                $itemFixedAllowance = (float) ($emp->fixed_allowance ?? 0);
                $alphaPenaltyAmount = 0;
                $halfDayDeductionAmount = 0;
                $dailyWageRate = 0.0;

                if ($cycle === 'daily') {
                    // Karyawan Harian: dibayar langsung sesuai hari & jam kerja aktual (pokok maupun tunj. harian)
                    $dailyWageRate = (float) $emp->basic_salary;
                    $effectivePresentDays = $fullPresentDays + ($standardHalfDayCount * 0.5) + $subHalfDayRatioSum;
                    $itemBasicSalary = round($effectivePresentDays * $dailyWageRate);
                    $totalDailyAllowance = $earnedDailyAllowance;
                } elseif ($cycle === 'weekly') {
                    // Karyawan Mingguan (standar 6 hari kerja / weekly_working_days): kiri tampil utuh, potongan masuk kanan
                    $dailyWageRate = $emp->basic_salary > 0 ? ((float) $emp->basic_salary / $weeklyWorkingDays) : 0.0;
                    $totalDailyAllowance = $grossDailyAllowance;
                } else {
                    // Karyawan Bulanan (standar 25 hari kerja / monthly_working_days): kiri tampil utuh, potongan masuk kanan
                    $dailyWageRate = $emp->basic_salary > 0 ? ((float) $emp->basic_salary / $monthlyWorkingDays) : 0.0;
                    $totalDailyAllowance = $grossDailyAllowance;
                }

                if ($cycle !== 'daily') {
                    if ($alphaDays > 0) {
                        if ($emp->alpha_penalty_type === 'flat' && $emp->alpha_penalty_nominal > 0) {
                            $alphaPenaltyAmount = $alphaDays * $emp->alpha_penalty_nominal;
                        } else {
                            $alphaPenaltyAmount = round($alphaDays * $dailyWageRate);
                        }
                    }

                    if ($halfDayCount > 0) {
                        $halfDayWageDeduction = $dailyWageRate > 0
                            ? round((($standardHalfDayCount * 0.5) + $subHalfDayDeductionRatioSum) * $dailyWageRate)
                            : 0;
                        $halfDayDeductionAmount = $halfDayWageDeduction + $allowanceBreakdown['deduction'];
                    }
                }

                $isLatePenaltyActive = (bool) ($payrollSetting->is_late_penalty_active ?? true);
                $latePenaltyTarget = $payrollSetting->late_penalty_target ?? 'salary_deduction';
                $latePenaltyAmount = 0;

                if ($isLatePenaltyActive && !($cycle === 'daily' && $presentDays === 0) && ($emp->late_penalty_nominal ?? 0) > 0) {
                    $penaltyNominal = (float) $emp->late_penalty_nominal;
                    $penaltyType = $emp->late_penalty_type ?? 'prorate';

                    // Potong Tunjangan Harian: ikuti tarif karyawan dengan plafon maks. tunjangan harian hari tsb
                    // Potong Total Slip Gaji: ikuti tarif karyawan dengan plafon anti-minus maks. hak hari tsb
                    // Denda hanya diterapkan pada hari kerja penuh (hari <= threshold 1/2 hari sudah terpotong 1/2 hari / prorata)
                    $fullDayCap = $latePenaltyTarget === 'daily_allowance'
                        ? round($dailyAllowanceRate)
                        : round($dailyWageRate + $dailyAllowanceRate);

                    $latePenaltyAmount = round($attendanceService->calculateCappedPenaltyTotal(
                        $attendanceMetrics['full_day_violations'],
                        $penaltyType,
                        $penaltyNominal,
                        $fullDayCap
                    ));
                }

                if ($cycle === 'daily' && $presentDays === 0) {
                    $itemFixedAllowance = 0;
                    $latePenaltyAmount = 0;
                }

                $overtimes = Overtime::where('employee_id', $emp->id)
                    ->where('status', 'approved')
                    ->whereBetween('date', [$request->start_date, $request->end_date])
                    ->get();
                
                $totalOvertimeMinutes = $overtimes->sum('duration_minutes');
                $overtimeAmount = ($totalOvertimeMinutes / 60) * ($emp->overtime_rate_per_hour ?? 0);

                $bonus = 0;
                $otherDeductions = 0;
                $remarks = null;
                $loanInstallmentId = null;

                if ($cycle === 'monthly' && $emp->joined_at) {
                    $join = Carbon::parse($emp->joined_at);
                    $periodStart = Carbon::parse($request->start_date);
                    $periodEnd = Carbon::parse($request->end_date);
                    $totalDaysInPeriod = $periodStart->diffInDays($periodEnd) + 1;

                    if ($join->gt($periodStart) && $join->lte($periodEnd)) {
                        $activeDays = $join->diffInDays($periodEnd) + 1;
                        $proratedSalary = ($emp->basic_salary / $totalDaysInPeriod) * $activeDays;
                        $prorateDeduction = max(0, round($emp->basic_salary - $proratedSalary));
                        $otherDeductions += $prorateDeduction;
                        $remarks = 'Prorata gaji baru masuk tgl ' . $join->format('d/m/Y') . " ($activeDays/$totalDaysInPeriod hr)";
                    }
                }

                $unpaidLoanInstallment = LoanInstallment::whereHas('loan', function($q) use ($emp, $company) {
                        $q->where('employee_id', $emp->id)
                          ->where('company_id', $company->id)
                          ->where('status', 'approved');
                    })
                    ->where('status', 'unpaid')
                    ->where('due_date', '<=', $request->end_date)
                    ->whereDoesntHave('payrollItem', function($q) {
                        $q->whereHas('payroll', function($pq) {
                            $pq->where('status', 'process');
                        });
                    })
                    ->orderBy('due_date')
                    ->first();

                if ($unpaidLoanInstallment) {
                    $loanInstallmentId = $unpaidLoanInstallment->id;
                    $otherDeductions += $unpaidLoanInstallment->amount;
                    $remarks = $remarks ? ($remarks . ' & Kasbon') : 'Potongan Kasbon / Cicilan Pinjaman';
                }

                $approvedReimbursements = Reimbursement::where('employee_id', $emp->id)
                    ->where('company_id', $company->id)
                    ->where('status', 'approved')
                    ->where('payout_method', 'payroll')
                    ->whereNull('payroll_item_id')
                    ->where('date', '<=', $request->end_date)
                    ->get();

                $reimbursementAmount = (float) $approvedReimbursements->sum('amount');
                if ($reimbursementAmount > 0) {
                    $remarks = $remarks ? ($remarks . ' & Reimbursement') : 'Klaim Biaya / Reimbursement';
                }
                
                $bpjsKesEmp = 0;
                $bpjsKesComp = 0;
                $jhtEmp = 0;
                $jhtComp = 0;
                $jpEmp = 0;
                $jpComp = 0;
                $jkkComp = 0;
                $jkmComp = 0;
                $pph21Amount = 0;

                // Basis gaji untuk BPJS & Pajak: untuk harian gunakan total penghasilan yang diperoleh
                $basisSalaryForBpjs = ($cycle === 'daily') ? ($itemBasicSalary + $itemFixedAllowance) : ($emp->basic_salary + $itemFixedAllowance);

                if ($cycle !== 'daily' || $itemBasicSalary > 0) {
                    if (($bpjsKes->is_active ?? true) && !empty($emp->bpjs_kesehatan_no) && $basisSalaryForBpjs > 0) {
                        $basisBpjsKes = $basisSalaryForBpjs;
                        if ($bpjsKes->minimum_wage && $basisBpjsKes < $bpjsKes->minimum_wage) {
                            $basisBpjsKes = $bpjsKes->minimum_wage;
                        }
                        if ($bpjsKes->maximum_wage && $basisBpjsKes > $bpjsKes->maximum_wage) {
                            $basisBpjsKes = $bpjsKes->maximum_wage;
                        }

                        $bpjsKesEmp = ($basisBpjsKes * ($bpjsKes->employee_percent ?? 1.00)) / 100;
                        $bpjsKesComp = ($basisBpjsKes * ($bpjsKes->company_percent ?? 4.00)) / 100;
                    }

                    $basisBpjsTk = $basisSalaryForBpjs;
                    $basisJp = min($basisSalaryForBpjs, (float)($bpjsTk->jp_maximum_wage ?? 10042300));

                    if ((!empty($emp->jht_no) || !empty($emp->jp_no) || !empty($emp->jkk_no) || !empty($emp->jkm_no)) && $basisSalaryForBpjs > 0) {
                        $jhtEmp = ($bpjsTk->jht_active ?? true) ? (($basisBpjsTk * ($bpjsTk->jht_employee_percent ?? 2.00)) / 100) : 0;
                        $jhtComp = ($bpjsTk->jht_active ?? true) ? (($basisBpjsTk * ($bpjsTk->jht_company_percent ?? 3.70)) / 100) : 0;
                        
                        $jpEmp = ($bpjsTk->jp_active ?? true) ? (($basisJp * ($bpjsTk->jp_employee_percent ?? 1.00)) / 100) : 0;
                        $jpComp = ($bpjsTk->jp_active ?? true) ? (($basisJp * ($bpjsTk->jp_company_percent ?? 2.00)) / 100) : 0;
                        
                        $jkkComp = ($bpjsTk->jkk_active ?? true) ? (($basisBpjsTk * ($bpjsTk->jkk_percent ?? 0.24)) / 100) : 0;
                        $jkmComp = ($bpjsTk->jkm_active ?? true) ? (($basisBpjsTk * ($bpjsTk->jkm_percent ?? 0.30)) / 100) : 0;
                    }

                    if ($emp->taxable && $basisSalaryForBpjs > 0) {
                        $ptkpYearly = 54000000;
                        if ($emp->ptkp_status === 'TK/1' || $emp->ptkp_status === 'K/0') $ptkpYearly = 58500000;
                        elseif ($emp->ptkp_status === 'TK/2' || $emp->ptkp_status === 'K/1') $ptkpYearly = 63000000;
                        elseif ($emp->ptkp_status === 'TK/3' || $emp->ptkp_status === 'K/2') $ptkpYearly = 67500000;
                        elseif ($emp->ptkp_status === 'K/3') $ptkpYearly = 72000000;
                        elseif ($emp->ptkp_status === 'K/I/0') $ptkpYearly = 112500000;
                        elseif ($emp->ptkp_status === 'K/I/1') $ptkpYearly = 117000000;
                        elseif ($emp->ptkp_status === 'K/I/2') $ptkpYearly = 121500000;
                        elseif ($emp->ptkp_status === 'K/I/3') $ptkpYearly = 126000000;

                        $grossPajak = min($itemBasicSalary, 12000000);
                        $biayaJabatan = min($grossPajak * 0.05, 500000);
                        $totalBpjsKaryawan = $bpjsKesEmp + $jhtEmp + $jpEmp;
                        $totalBpjsPerusahaanDeduction = $bpjsKesComp + $jkkComp + $jkmComp; 
                        
                        $netoMonthly = $grossPajak - $biayaJabatan - $totalBpjsKaryawan - $totalBpjsPerusahaanDeduction;
                        $netoYearly = $netoMonthly * 12;
                        $pkpYearly = max(0, $netoYearly - $ptkpYearly);

                        if ($pkpYearly > 0) {
                            $pph21Yearly = $pkpYearly * 0.05;
                            $pph21Amount = round($pph21Yearly / 12);
                        }
                    }
                }

                $totalEarnings = $itemBasicSalary + $itemFixedAllowance + $totalDailyAllowance + ($emp->other_allowance ?? 0) + $overtimeAmount + $bonus + $reimbursementAmount;
                
                $totalPenalty = $latePenaltyAmount + $alphaPenaltyAmount + $halfDayDeductionAmount;
                $totalDeductions = $totalPenalty + $otherDeductions + $pph21Amount + $bpjsKesEmp + $jhtEmp + $jpEmp;
                $totalBenefits = $bpjsKesComp + $jhtComp + $jpComp + $jkkComp + $jkmComp;
                
                $netSalary = max(0, $totalEarnings - $totalDeductions);

                $payrollItem = $payroll->items()->create([
                    'employee_id' => $emp->id,
                    'basic_salary' => $itemBasicSalary,
                    'fixed_allowance' => $itemFixedAllowance,
                    'daily_allowance' => $totalDailyAllowance,
                    'other_allowance' => $emp->other_allowance ?? 0,
                    'overtime_amount' => $overtimeAmount,
                    'bonus' => $bonus,
                    'reimbursement_amount' => $reimbursementAmount,
                    'late_penalty_amount' => $latePenaltyAmount,
                    'alpha_penalty_amount' => $alphaPenaltyAmount,
                    'half_day_count' => $halfDayCount,
                    'half_day_deduction_amount' => $halfDayDeductionAmount,
                    'total_penalty' => $totalPenalty,
                    'other_deductions' => $otherDeductions,
                    'pph21_amount' => $pph21Amount,
                    'ptkp_status' => $emp->ptkp_status,
                    'bpjs_kesehatan_employee' => $bpjsKesEmp,
                    'bpjs_kesehatan_company' => $bpjsKesComp,
                    'jht_employee' => $jhtEmp,
                    'jht_company' => $jhtComp,
                    'jp_employee' => $jpEmp,
                    'jp_company' => $jpComp,
                    'jkk_company' => $jkkComp,
                    'jkm_company' => $jkmComp,
                    'total_earnings' => $totalEarnings,
                    'total_benefits' => $totalBenefits,
                    'total_deductions' => $totalDeductions,
                    'net_salary' => $netSalary,
                    'loan_installment_id' => $loanInstallmentId,
                    'remarks' => $remarks
                ]);

                if ($approvedReimbursements->isNotEmpty()) {
                    foreach ($approvedReimbursements as $reimb) {
                        $reimb->update(['payroll_item_id' => $payrollItem->id]);
                    }
                }

                $totalAmount += $netSalary;
            }

            $payroll->update(['total_amount' => $totalAmount]);
        });

        if ($skippedEmployees->isNotEmpty()) {
            $skippedNames = $skippedEmployees->pluck('name')->take(3)->implode(', ');
            if ($skippedEmployees->count() > 3) {
                $skippedNames .= ' dan ' . ($skippedEmployees->count() - 3) . ' lainnya';
            }
            return redirect()->route('owner.finance.payrolls.show', $createdPayrollId)->with('success', "Penggajian berhasil digenerate untuk {$validEmployees->count()} karyawan. (Catatan: {$skippedEmployees->count()} dilewati karena Gaji Pokok belum diatur: {$skippedNames}).");
        }

        return redirect()->route('owner.finance.payrolls.show', $createdPayrollId)->with('success', 'Penggajian berhasil digenerate.');
    }

    public function show($id)
    {
        $company = auth()->user()->company;
        $payroll = Payroll::with([
            'branch:id,name',
            'division:id,name',
            'items.employee:id,company_id,name,nip,branch_id,division_id,position_id,joined_at',
            'items.employee.division:id,name',
            'items.employee.position:id,name',
            'items.employee.branch:id,name',
            'items.loanInstallment.loan',
            'items.reimbursements'
        ])->where('company_id', $company->id)->find($id);

        if (!$payroll) {
            return redirect()->route('owner.finance.payrolls.index')->with('error', 'Batch penggajian tidak ditemukan atau telah dihapus.');
        }

        if ($payroll->branch_id && !$this->canAccessBranch($payroll->branch_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat data cabang ini.');
        }

        if ($payroll->division_id && !$this->canAccessDivision($payroll->division_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat data divisi ini.');
        }

        $payroll->setRelation('items', $payroll->items->filter(function ($item) {
            return $this->canAccessEmployee($item->employee);
        })->values());

        $unpaidLoanInstallments = LoanInstallment::whereHas('loan', function($q) use ($company) {
                $q->where('company_id', $company->id)->where('status', 'approved');
            })
            ->where('status', 'unpaid')
            ->where('due_date', '<=', $payroll->end_date)
            ->whereDoesntHave('payrollItem', function($q) use ($payroll) {
                $q->where('payroll_id', '!=', $payroll->id)
                  ->whereHas('payroll', function($pq) {
                      $pq->where('status', 'process');
                  });
            })
            ->with('loan')
            ->get()
            ->groupBy(function($item) {
                return $item->loan->employee_id;
            });

        return Inertia::render('Owner/Finance/Payrolls/Show', [
            'payroll' => $payroll,
            'unpaidLoanInstallments' => $unpaidLoanInstallments,
        ]);
    }

    public function showItem($id, $itemId)
    {
        $company = auth()->user()->company;
        $payroll = Payroll::where('company_id', $company->id)->find($id);

        if (!$payroll) {
            return redirect()->route('owner.finance.payrolls.index')->with('error', 'Batch penggajian tidak ditemukan atau telah dihapus.');
        }

        $item = $payroll->items()
            ->with([
                'employee:id,company_id,name,nip,payroll_cycle,basic_salary,daily_allowance,late_penalty_type,late_penalty_nominal,alpha_penalty_type,alpha_penalty_nominal,branch_id,division_id,position_id,joined_at,bank_name,bank_account_number,bank_account_name,bpjs_kesehatan_no,jht_no,jp_no,ptkp_status',
                'employee.division:id,name',
                'employee.position:id,name',
                'employee.branch:id,name',
                'employee.company:id,name_company',
                'loanInstallment.loan',
                'reimbursements'
            ])
            ->find($itemId);

        if (!$item) {
            return redirect()->route('owner.finance.payrolls.show', $id)->with('error', 'Data rincian slip gaji tidak ditemukan atau telah dihapus.');
        }

        if (!$this->canAccessEmployee($item->employee)) {
            abort(403, 'Anda tidak memiliki hak akses untuk melihat rincian slip gaji karyawan ini.');
        }

        $startDate = Carbon::parse($payroll->start_date);
        $endDate = Carbon::parse($payroll->end_date);
        $totalDaysInPeriod = $startDate->diffInDays($endDate) + 1;

        $attendances = Attendance::with('shift:id,clock_in,clock_out')
            ->where('employee_id', $item->employee_id)
            ->whereDate('date', '>=', $payroll->start_date)
            ->whereDate('date', '<=', $payroll->end_date)
            ->get();

        $workedAttendances = $attendances->whereNotIn('attendance_status', ['alpha', 'absent', 'leave']);
        $presentCount = $workedAttendances->count();

        $attendedDates = $attendances->pluck('date')->map(fn($d) => Carbon::parse($d)->format('Y-m-d'))->toArray();

        $approvedLeaves = LeaveRequest::where('employee_id', $item->employee_id)
            ->where('status', 'approved')
            ->where(function($q) use ($payroll) {
                $q->whereBetween('start_date', [$payroll->start_date, $payroll->end_date])
                  ->orWhereBetween('end_date', [$payroll->start_date, $payroll->end_date])
                  ->orWhere(function($sub) use ($payroll) {
                      $sub->where('start_date', '<=', $payroll->start_date)
                          ->where('end_date', '>=', $payroll->end_date);
                  });
            })
            ->get();

        $leaveDates = [];
        foreach ($approvedLeaves as $leave) {
            $period = CarbonPeriod::create($leave->start_date, $leave->end_date);
            foreach ($period as $dt) {
                $leaveDates[] = $dt->format('Y-m-d');
            }
        }
        $leaveDates = array_unique($leaveDates);
        $leaveCount = count($leaveDates);

        $scheduledWorkSchedules = WorkSchedule::with('shift:id,clock_in,clock_out')
            ->where('employee_id', $item->employee_id)
            ->where('is_day_off', false)
            ->whereDate('date', '>=', $payroll->start_date)
            ->whereDate('date', '<=', $payroll->end_date)
            ->get();

        $autoAlphaDays = $this->countScheduleAutoAlphaDays(
            $scheduledWorkSchedules,
            $attendedDates,
            $leaveDates,
            $item->employee?->joined_at
        );

        $explicitAlphaDays = $attendances->filter(fn($a) => in_array($a->attendance_status, ['alpha', 'absent']))->count();
        $absentCount = max($autoAlphaDays, $explicitAlphaDays);

        $attendancePercent = $totalDaysInPeriod > 0 ? round(($presentCount / $totalDaysInPeriod) * 100) : 0;

        $payrollSetting = $company->payrollSetting()->first([
            'is_half_day_enabled',
            'half_day_threshold_percent',
            'half_day_allowance_mode',
            'weekly_working_days',
            'monthly_working_days',
            'default_payroll_cycle',
            'late_penalty_target',
        ]);
        $isHalfDayEnabled = (bool) ($payrollSetting?->is_half_day_enabled ?? false);
        $halfDayThresholdPercent = (int) ($payrollSetting?->half_day_threshold_percent ?: 50);
        $halfDayAllowanceMode = $payrollSetting?->half_day_allowance_mode ?? 'half';
        $monthlyWorkingDays = (int) ($payrollSetting?->monthly_working_days ?: 25);
        $weeklyWorkingDays = (int) ($payrollSetting?->weekly_working_days ?: 6);

        $attendanceService = app(\App\Services\PayrollAttendanceService::class);
        $detailMetrics = $attendanceService->summarizeAttendancesForPayroll(
            $workedAttendances,
            $scheduledWorkSchedules->keyBy(fn ($ws) => Carbon::parse($ws->date)->format('Y-m-d')),
            $isHalfDayEnabled,
            $halfDayThresholdPercent
        );

        $cycle = $item->employee?->payroll_cycle ?? $payrollSetting?->default_payroll_cycle ?? $payroll->payroll_cycle ?? 'monthly';
        $empBasic = (float) ($item->employee?->basic_salary ?? $item->basic_salary ?? 0);
        $dailyWageRate = match ($cycle) {
            'daily' => $empBasic,
            'weekly' => $empBasic > 0 ? ($empBasic / $weeklyWorkingDays) : 0.0,
            default => $empBasic > 0 ? ($empBasic / $monthlyWorkingDays) : 0.0,
        };
        $dailyAllowanceRate = (float) ($item->employee?->daily_allowance ?? 0);
        $allowanceBreakdown = $attendanceService->calculateDailyAllowanceBreakdown(
            $detailMetrics,
            $dailyAllowanceRate,
            $halfDayAllowanceMode
        );
        $halfDaySplit = $attendanceService->splitHalfDayDeduction(
            (int) ($item->half_day_deduction_amount ?? 0),
            (float) ($item->daily_allowance ?? 0),
            $allowanceBreakdown
        );

        $subHalfEarnedWage = (int) round($detailMetrics['sub_half_day_ratio_sum'] * $dailyWageRate);
        $subHalfEarnedAllowance = $allowanceBreakdown['sub_half_earned'];
        $halfDayFullWage = (int) round($detailMetrics['half_day_count'] * $dailyWageRate);
        $halfDayFullAllowance = (int) round($detailMetrics['half_day_count'] * $dailyAllowanceRate);

        $attendanceSummary = [
            'total_days' => $totalDaysInPeriod,
            'present' => $presentCount,
            'half_day' => (int) ($item->half_day_count ?? $detailMetrics['half_day_count']),
            'standard_half_day_count' => $detailMetrics['standard_half_day_count'],
            'sub_half_day_count' => $detailMetrics['sub_half_day_count'],
            'sub_half_day_work_minutes' => $detailMetrics['sub_half_day_work_minutes'],
            'sub_half_day_earned_wage' => $subHalfEarnedWage,
            'sub_half_day_earned_allowance' => $subHalfEarnedAllowance,
            'sub_half_day_earned_total' => $subHalfEarnedWage + $subHalfEarnedAllowance,
            'half_day_wage_deduction' => $halfDaySplit['wage_deduction'],
            'half_day_allowance_deduction' => $halfDaySplit['allowance_deduction'],
            'half_day_full_wage' => $halfDayFullWage,
            'half_day_earned_wage' => max(0, $halfDayFullWage - $halfDaySplit['wage_deduction']),
            'half_day_full_allowance' => $halfDayFullAllowance,
            'half_day_earned_allowance' => max(0, $halfDayFullAllowance - $halfDaySplit['allowance_deduction']),
            'late' => $detailMetrics['penalized_late_days'],
            'early_leaving_days' => $detailMetrics['full_day_early_leaving_days'],
            'early_leaving_minutes' => $detailMetrics['full_day_early_leaving_minutes'],
            'absent' => $absentCount,
            'leave' => $leaveCount,
            'percent' => $attendancePercent,
            'late_penalty_target' => $payrollSetting?->late_penalty_target ?? 'salary_deduction',
            'late_penalty_type' => $item->employee?->late_penalty_type ?? 'prorate',
            'late_penalty_nominal' => (int) ($item->employee?->late_penalty_nominal ?? 0),
            'alpha_penalty_type' => $item->employee?->alpha_penalty_type ?? 'prorate',
            'alpha_penalty_nominal' => (int) ($item->employee?->alpha_penalty_nominal ?? 0),
            'daily_wage_rate' => (int) round($dailyWageRate),
            'daily_allowance_rate' => (int) round($dailyAllowanceRate),
        ];

        // Prorata calculation details
        $prorataDetails = null;
        if ($cycle === 'monthly' && $item->employee?->joined_at) {
            $join = Carbon::parse($item->employee->joined_at);
            if ($join->gt($startDate) && $join->lte($endDate)) {
                $activeDays = $join->diffInDays($endDate) + 1;
                $proratedSalary = ($item->basic_salary / $totalDaysInPeriod) * $activeDays;
                $prorateAmount = max(0, round($item->basic_salary - $proratedSalary));
                $prorataDetails = [
                    'join_date' => $join->format('Y-m-d'),
                    'join_date_formatted' => $join->locale('id')->isoFormat('D MMMM Y'),
                    'active_days' => $activeDays,
                    'total_days' => $totalDaysInPeriod,
                    'prorate_amount' => $prorateAmount,
                ];
            }
        }

        $bpjsTk = $company->bpjsKetenagakerjaan()->firstOrCreate(['company_id' => $company->id]);
        $bpjsKes = $company->bpjsKesehatan()->firstOrCreate(['company_id' => $company->id]);
        $remainingLoans = app(\App\Services\PayrollSlipPdfService::class)->resolveRemainingLoansByItem(
            collect([$item]),
            $payroll,
            $company->id
        );

        return Inertia::render('Owner/Finance/Payrolls/Items/Show', [
            'payroll' => $payroll,
            'item' => $item,
            'company' => $company,
            'attendanceSummary' => $attendanceSummary,
            'prorataDetails' => $prorataDetails,
            'remainingLoanAmount' => (int) ($remainingLoans[$item->id] ?? 0),
            'bpjsTk' => $bpjsTk,
            'bpjsKes' => $bpjsKes,
        ]);
    }

    public function printSlips($id)
    {
        return $this->renderUnifiedF4Slips($id);
    }

    public function printSlipsF4($id)
    {
        return $this->renderUnifiedF4Slips($id);
    }

    public function printSlipsF4Grid8($id)
    {
        return $this->renderUnifiedF4Slips($id);
    }

    private function renderUnifiedF4Slips($id)
    {
        $company = auth()->user()->company;
        $payroll = Payroll::with([
            'items.employee.position',
            'items.employee.division',
            'items.employee.company',
            'items.reimbursements',
            'items.loanInstallment.loan',
        ])
        ->where('company_id', $company->id)
        ->find($id);

        if (!$payroll) {
            return redirect()->route('owner.finance.payrolls.index')->with('error', 'Batch penggajian tidak ditemukan atau telah dihapus.');
        }

        if ($payroll->branch_id && !$this->canAccessBranch($payroll->branch_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencetak slip cabang ini.');
        }
        if ($payroll->division_id && !$this->canAccessDivision($payroll->division_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencetak slip divisi ini.');
        }
        $payroll->setRelation('items', $payroll->items->filter(function ($item) {
            return $this->canAccessEmployee($item->employee);
        })->values());

        $pdf = $this->buildF4SlipPdf($payroll, $company, false);

        return $pdf->stream('Slip-Gaji-'. $payroll->code .'.pdf');
    }

    public function printSingleSlip($id, $itemId)
    {
        $company = auth()->user()->company;
        $payroll = Payroll::with([
            'items' => function($q) use ($itemId) {
                $q->where('id', $itemId)->with([
                    'employee.position',
                    'employee.division',
                    'employee.company',
                    'reimbursements',
                    'loanInstallment.loan',
                ]);
            }
        ])
        ->where('company_id', $company->id)
        ->find($id);

        if (!$payroll) {
            return redirect()->route('owner.finance.payrolls.index')->with('error', 'Batch penggajian tidak ditemukan atau telah dihapus.');
        }

        if ($payroll->items->isEmpty()) {
            abort(404, 'Data slip gaji tidak ditemukan');
        }

        $firstItem = $payroll->items->first();
        if (!$this->canAccessEmployee($firstItem->employee)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mencetak slip gaji karyawan ini.');
        }

        $pdf = $this->buildF4SlipPdf($payroll, $company, true);

        $employeeName = Str::slug($firstItem->employee?->name ?? 'karyawan');
        return $pdf->stream('Slip-Gaji-'. $employeeName .'-'. $payroll->code .'.pdf');
    }

    /**
     * Build unified payslip PDF via shared service (bulk F4 6-grid or compact single-slip).
     */
    private function buildF4SlipPdf(Payroll $payroll, $company, bool $singleSlip = false)
    {
        return app(\App\Services\PayrollSlipPdfService::class)->build($payroll, $company, $singleSlip);
    }

    /**
     * Query active employees scoped by company, cycle, branch, division, and RBAC access.
     */
    private function buildTargetEmployeesQuery(int $companyId, string $cycle, $branchId = null, $divisionId = null)
    {
        $query = Employee::where('company_id', $companyId)
            ->where('is_active', true)
            ->where('payroll_cycle', $cycle);

        if (!empty($branchId)) {
            $query->where('branch_id', $branchId);
        }
        if (!empty($divisionId)) {
            $query->where('division_id', $divisionId);
        }

        $this->scopeBranchDivision($query);

        return $query;
    }

    /**
     * Count unexcused absences from scheduled workdays, skipping dates before the employee's join date.
     */
    private function countScheduleAutoAlphaDays($scheduledWorkSchedules, array $attendedDates, array $leaveDates, $joinedAt = null): int
    {
        if ($scheduledWorkSchedules->isEmpty()) {
            return 0;
        }

        $joinDate = $joinedAt ? Carbon::parse($joinedAt)->format('Y-m-d') : null;
        $autoAlphaDays = 0;

        foreach ($scheduledWorkSchedules as $ws) {
            $schedDate = Carbon::parse($ws->date)->format('Y-m-d');
            if ($joinDate && $schedDate < $joinDate) {
                continue;
            }
            if (!in_array($schedDate, $attendedDates) && !in_array($schedDate, $leaveDates)) {
                $autoAlphaDays++;
            }
        }

        return $autoAlphaDays;
    }

    public function exportBankExcel($id)
    {
        $company = auth()->user()->company;
        $payroll = Payroll::with(['items.employee'])->where('company_id', $company->id)->find($id);

        if (!$payroll) {
            return redirect()->route('owner.finance.payrolls.index')->with('error', 'Batch penggajian tidak ditemukan atau telah dihapus.');
        }

        if ($payroll->branch_id && !$this->canAccessBranch($payroll->branch_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengekspor data cabang ini.');
        }
        if ($payroll->division_id && !$this->canAccessDivision($payroll->division_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengekspor data divisi ini.');
        }
        $payroll->setRelation('items', $payroll->items->filter(function ($item) {
            return $this->canAccessEmployee($item->employee);
        })->values());

        $period = Carbon::parse($payroll->start_date)->locale('id')->translatedFormat('F-Y');
        $filename = 'Bank-Transfer-' . Str::slug($payroll->code) . '-' . $period . '.xlsx';

        return Excel::download(new BankTransferExport($payroll), $filename);
    }

    public function exportBankCsv($id)
    {
        return $this->exportBankExcel($id);
    }

    public function updateStatus(Request $request, $id)
    {
        $company = auth()->user()->company;
        $payroll = Payroll::where('company_id', $company->id)->find($id);

        if (!$payroll) {
            return redirect()->route('owner.finance.payrolls.index')->with('error', 'Batch penggajian tidak ditemukan atau telah dihapus.');
        }

        if ($payroll->branch_id && !$this->canAccessBranch($payroll->branch_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah status batch cabang ini.');
        }
        if ($payroll->division_id && !$this->canAccessDivision($payroll->division_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah status batch divisi ini.');
        }
        if ($payroll->branch_id === null && ($this->getAllowedBranchIds() !== null)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah status batch seluruh perusahaan.');
        }
        
        $request->validate(['status' => 'required|in:process,paid,cancelled']);

        $updateData = ['status' => $request->status];
        if ($request->status === 'paid') {
            $updateData['paid_at'] = now();

            foreach ($payroll->items()->whereNotNull('loan_installment_id')->get() as $item) {
                $installment = LoanInstallment::find($item->loan_installment_id);
                if ($installment) {
                    $installment->update(['status' => 'paid']);
                    $loan = $installment->loan;
                    if ($loan && $loan->status !== 'paid' && $loan->installments()->where('status', 'unpaid')->count() === 0) {
                        $loan->update(['status' => 'paid']);
                        \App\Services\NotificationService::notifyLoanSettled($company, $loan, 1, (int) $installment->amount);
                    }
                }
            }

            foreach ($payroll->items as $item) {
                Reimbursement::where('payroll_item_id', $item->id)->update(['status' => 'paid']);
            }
        } elseif ($request->status === 'cancelled') {
            $updateData['paid_at'] = null;

            foreach ($payroll->items()->whereNotNull('loan_installment_id')->get() as $item) {
                $installment = LoanInstallment::find($item->loan_installment_id);
                if ($installment) {
                    $installment->update(['status' => 'unpaid']);
                    $loan = $installment->loan;
                    if ($loan) {
                        $loan->update(['status' => 'approved']);
                    }
                }
                $item->update(['loan_installment_id' => null]);
            }

            foreach ($payroll->items as $item) {
                Reimbursement::where('payroll_item_id', $item->id)->update([
                    'payroll_item_id' => null,
                    'status' => 'approved',
                ]);
            }
        } elseif ($request->status !== 'paid') {
            $updateData['paid_at'] = null;

            foreach ($payroll->items()->whereNotNull('loan_installment_id')->get() as $item) {
                $installment = LoanInstallment::find($item->loan_installment_id);
                if ($installment) {
                    $installment->update(['status' => 'unpaid']);
                    $loan = $installment->loan;
                    if ($loan) {
                        $loan->update(['status' => 'approved']);
                    }
                }
            }

            foreach ($payroll->items as $item) {
                Reimbursement::where('payroll_item_id', $item->id)->update(['status' => 'approved']);
            }
        }

        $payroll->update($updateData);

        return redirect()->back()->with('success', 'Status penggajian berhasil diperbarui.');
    }

    public function updateItems(Request $request, $id)
    {
        $company = auth()->user()->company;
        $payroll = Payroll::where('company_id', $company->id)->find($id);

        if (!$payroll) {
            return redirect()->route('owner.finance.payrolls.index')->with('error', 'Batch penggajian tidak ditemukan atau telah dihapus.');
        }

        if ($payroll->branch_id && !$this->canAccessBranch($payroll->branch_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data batch cabang ini.');
        }
        if ($payroll->division_id && !$this->canAccessDivision($payroll->division_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data batch divisi ini.');
        }
        if ($payroll->branch_id === null && ($this->getAllowedBranchIds() !== null)) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengubah data batch seluruh perusahaan.');
        }

        if ($payroll->status === 'paid') {
            return redirect()->back()->with('error', 'Tidak dapat mengubah data penyesuaian karena status penggajian sudah PAID.');
        }

        $itemsData = $request->input('items', []);

        DB::transaction(function () use ($payroll, $itemsData) {
            foreach ($itemsData as $itemId => $data) {
                $item = $payroll->items()->find($itemId);
                if (!$item) continue;

                $bonus = (float) ($data['bonus'] ?? 0);
                $otherDeductions = (float) ($data['other_deductions'] ?? 0);
                $remarks = array_key_exists('remarks', $data) ? $data['remarks'] : $item->remarks;
                $loanInstallmentId = !empty($data['loan_installment_id']) ? $data['loan_installment_id'] : null;

                $reimbursementAmount = (float) ($item->reimbursement_amount ?? 0);
                $totalEarnings = $item->basic_salary + $item->fixed_allowance + $item->daily_allowance + $item->other_allowance + $item->overtime_amount + $reimbursementAmount + $bonus;
                $totalDeductions = $item->total_penalty + $otherDeductions + $item->pph21_amount + $item->bpjs_kesehatan_employee + $item->jht_employee + $item->jp_employee;
                $netSalary = max(0, $totalEarnings - $totalDeductions);

                $item->update([
                    'bonus' => $bonus,
                    'other_deductions' => $otherDeductions,
                    'total_earnings' => $totalEarnings,
                    'total_deductions' => $totalDeductions,
                    'net_salary' => $netSalary,
                    'remarks' => $remarks,
                    'loan_installment_id' => $loanInstallmentId,
                ]);
            }

            $payroll->update([
                'total_amount' => $payroll->items()->sum('net_salary'),
            ]);
        });

        return redirect()->back()->with('success', 'Penyesuaian penggajian berhasil disimpan.');
    }

    public function destroy($id)
    {
        $company = auth()->user()->company;
        $payroll = Payroll::where('company_id', $company->id)->find($id);

        if (!$payroll) {
            return redirect()->route('owner.finance.payrolls.index')->with('error', 'Data penggajian tidak ditemukan atau telah dihapus.');
        }

        if ($payroll->branch_id && !$this->canAccessBranch($payroll->branch_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus data cabang ini.');
        }
        if ($payroll->division_id && !$this->canAccessDivision($payroll->division_id)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus data divisi ini.');
        }
        if ($payroll->branch_id === null && ($this->getAllowedBranchIds() !== null)) {
            abort(403, 'Anda tidak memiliki hak akses untuk menghapus batch penggajian seluruh perusahaan.');
        }

        if ($payroll->status === 'paid') {
            return redirect()->back()->with('error', 'Data penggajian yang sudah berstatus PAID tidak dapat dihapus demi integritas pembukuan keuangan.');
        }

        foreach ($payroll->items()->whereNotNull('loan_installment_id')->get() as $item) {
            $installment = LoanInstallment::find($item->loan_installment_id);
            if ($installment) {
                $installment->update(['status' => 'unpaid']);
                $loan = $installment->loan;
                if ($loan) {
                    $loan->update(['status' => 'approved']);
                }
            }
        }

        foreach ($payroll->items as $item) {
            Reimbursement::where('payroll_item_id', $item->id)->update([
                'payroll_item_id' => null,
                'status' => 'approved',
            ]);
        }

        $payroll->delete();

        return redirect()->route('owner.finance.payrolls.index')->with('success', 'Data penggajian berhasil dihapus.');
    }
}
