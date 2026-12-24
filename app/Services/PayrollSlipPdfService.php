<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\Loan;
use App\Models\Payroll;
use App\Models\WorkSchedule;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class PayrollSlipPdfService
{
    /**
     * Build unified payslip PDF on F4 paper (215mm x 325mm) with flexible 2-column layout.
     * Single-slip mode renders one item cleanly in the top-left slot of the same F4 sheet.
     */
    public function build(Payroll $payroll, Company $company, bool $singleSlip = false)
    {
        $bpjsTk = $company->bpjsKetenagakerjaan()->firstOrCreate(['company_id' => $company->id]);
        $bpjsKes = $company->bpjsKesehatan()->firstOrCreate(['company_id' => $company->id]);
        $payrollSetting = $company->payrollSetting()->first(['is_half_day_enabled', 'half_day_threshold_percent', 'half_day_allowance_mode']);
        $isHalfDayEnabled = (bool) ($payrollSetting?->is_half_day_enabled ?? false);
        $halfDayThresholdPercent = (int) ($payrollSetting?->half_day_threshold_percent ?: 50);
        $halfDayAllowanceMode = $payrollSetting?->half_day_allowance_mode ?? 'half';

        $remainingLoans = $this->resolveRemainingLoansByItem($payroll->items, $payroll, $company->id);
        $employeeIds = $payroll->items->pluck('employee_id')->filter()->unique();

        $attendances = Attendance::with('shift:id,clock_in,clock_out')
            ->whereIn('employee_id', $employeeIds)
            ->whereDate('date', '>=', $payroll->start_date)
            ->whereDate('date', '<=', $payroll->end_date)
            ->get()
            ->groupBy('employee_id');

        $schedulesByEmp = WorkSchedule::with('shift:id,clock_in,clock_out')
            ->whereIn('employee_id', $employeeIds)
            ->where('is_day_off', false)
            ->whereDate('date', '>=', $payroll->start_date)
            ->whereDate('date', '<=', $payroll->end_date)
            ->get()
            ->groupBy('employee_id');

        $attendanceService = app(PayrollAttendanceService::class);
        $attendanceSummaries = [];
        foreach ($payroll->items as $item) {
            $empAtt = $attendances->get($item->employee_id, collect());
            $workedAtt = $empAtt->whereNotIn('attendance_status', ['alpha', 'absent', 'leave']);
            $empScheds = $schedulesByEmp->get($item->employee_id, collect())
                ->keyBy(fn ($ws) => Carbon::parse($ws->date)->format('Y-m-d'));

            $metrics = $attendanceService->summarizeAttendancesForPayroll(
                $workedAtt,
                $empScheds,
                $isHalfDayEnabled,
                $halfDayThresholdPercent
            );

            $present = $metrics['present_days'];
            $late = $metrics['penalized_late_days'];
            $earlyLeaving = $metrics['full_day_early_leaving_days'];
            $allowanceBreakdown = $attendanceService->calculateDailyAllowanceBreakdown(
                $metrics,
                (float) ($item->employee?->daily_allowance ?? 0),
                $halfDayAllowanceMode
            );
            $halfDaySplit = $attendanceService->splitHalfDayDeduction(
                (int) ($item->half_day_deduction_amount ?? 0),
                (float) ($item->daily_allowance ?? 0),
                $allowanceBreakdown
            );

            $attendanceSummaries[$item->employee_id] = [
                'present' => $present > 0 ? $present : (($item->employee?->payroll_cycle === 'weekly') ? 6 : 25),
                'half_day_count' => $metrics['half_day_count'],
                'standard_half_day_count' => $metrics['standard_half_day_count'],
                'sub_half_day_count' => $metrics['sub_half_day_count'],
                'sub_half_day_work_minutes' => $metrics['sub_half_day_work_minutes'],
                'half_day_wage_deduction' => $halfDaySplit['wage_deduction'],
                'half_day_allowance_deduction' => $halfDaySplit['allowance_deduction'],
                'late' => $late,
                'early_leaving' => $earlyLeaving,
                'early_leaving_days' => $metrics['full_day_early_leaving_days'],
            ];
        }

        $isSingleSlip = $singleSlip;
        $pdf = Pdf::loadView(
            'pdf.payroll-slip-f4-v2',
            compact('payroll', 'company', 'bpjsTk', 'bpjsKes', 'remainingLoans', 'attendanceSummaries', 'isSingleSlip')
        );

        // Kertas F4: 215mm x 325mm = 609.45pt x 921.26pt (both bulk & single top-left print)
        $pdf->setPaper([0, 0, 609.45, 921.26], 'portrait');

        return $pdf;
    }

    /**
     * Sum unpaid installments across active/ongoing loans per payroll item,
     * excluding the current batch installment while the batch is still in process.
     *
     * @param  iterable<int, \App\Models\PayrollItem>  $items
     * @return array<int, int|float>
     */
    public function resolveRemainingLoansByItem(iterable $items, Payroll $payroll, int $companyId): array
    {
        $itemList = collect($items);
        $employeeIds = $itemList->pluck('employee_id')->filter()->unique();
        if ($employeeIds->isEmpty()) {
            return [];
        }

        $activeLoans = Loan::where('company_id', $companyId)
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('status', ['approved', 'ongoing'])
            ->with(['installments'])
            ->get()
            ->groupBy('employee_id');

        $remainingLoans = [];
        foreach ($itemList as $item) {
            $loans = $activeLoans->get($item->employee_id, collect());
            $unpaidSum = 0;
            foreach ($loans as $loan) {
                foreach ($loan->installments as $inst) {
                    if ($inst->status === 'unpaid') {
                        if ($payroll->status === 'process' && $item->loan_installment_id && $inst->id == $item->loan_installment_id) {
                            continue;
                        }
                        $unpaidSum += $inst->amount;
                    }
                }
            }
            $remainingLoans[$item->id] = $unpaidSum;
        }

        return $remainingLoans;
    }
}
