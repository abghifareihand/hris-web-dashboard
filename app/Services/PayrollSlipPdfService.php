<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\Company;
use App\Models\Loan;
use App\Models\Payroll;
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

        $employeeIds = $payroll->items->pluck('employee_id')->filter()->unique();
        $activeLoans = Loan::where('company_id', $company->id)
            ->whereIn('employee_id', $employeeIds)
            ->whereIn('status', ['approved', 'ongoing'])
            ->with(['installments'])
            ->get()
            ->groupBy('employee_id');

        $remainingLoans = [];
        foreach ($payroll->items as $item) {
            $empId = $item->employee_id;
            $loans = $activeLoans->get($empId, collect());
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

        $attendances = Attendance::whereIn('employee_id', $employeeIds)
            ->whereBetween('date', [$payroll->start_date, $payroll->end_date])
            ->get()
            ->groupBy('employee_id');

        $attendanceSummaries = [];
        foreach ($payroll->items as $item) {
            $empAtt = $attendances->get($item->employee_id, collect());
            $present = $empAtt->whereNotIn('attendance_status', ['alpha', 'absent', 'leave'])->count();
            $late = $empAtt->where('late_minutes', '>', 0)->count();
            $earlyLeaving = $empAtt->where('early_leaving_minutes', '>', 0)->count();
            $attendanceSummaries[$item->employee_id] = [
                'present' => $present > 0 ? $present : (($item->employee?->payroll_cycle === 'weekly') ? 6 : 25),
                'late' => $late,
                'early_leaving' => $earlyLeaving,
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
}
