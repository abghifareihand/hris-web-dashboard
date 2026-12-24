@php
    $emp = $item->employee;
    $cycle = $emp->payroll_cycle ?? ($payroll->payroll_cycle ?? 'monthly');
    $cycleLabel = match ($cycle) {
        'daily' => 'Gaji Harian',
        'weekly' => 'Gaji Mingguan',
        default => 'Gaji Bulanan',
    };

    $bpjsTkTotal = ($item->jht_employee ?? 0) + ($item->jp_employee ?? 0);
    $bpjsKesTotal = $item->bpjs_kesehatan_employee ?? 0;

    $sisaPinjaman = $remainingLoans[$item->id] ?? 0;
    $potonganPinjaman = 0;
    if ($item->loanInstallment) {
        $potonganPinjaman = $item->loanInstallment->amount;
    }
    $otherDeductionMinusLoan = max(0, ($item->other_deductions ?? 0) - $potonganPinjaman);

    $att = $attendanceSummaries[$item->employee_id] ?? null;
    $presentDays = $att['present'] ?? ($cycle === 'weekly' ? 6 : 25);
    $halfDayCount = $att['half_day_count'] ?? (int) ($item->half_day_count ?? 0);
    $standardHalfDays = $att['standard_half_day_count'] ?? 0;
    $subHalfDays = $att['sub_half_day_count'] ?? 0;
    $totalHalfDays = ($standardHalfDays + $subHalfDays) > 0 ? ($standardHalfDays + $subHalfDays) : $halfDayCount;
    $fullDays = max(0, $presentDays - $totalHalfDays);

    if ($totalHalfDays === 1) {
        $absenKerjaText = $fullDays > 0 ? "{$fullDays} + 1/2 HARI" : '1/2 HARI';
    } elseif ($totalHalfDays > 1) {
        $absenKerjaText = $fullDays > 0 ? "{$fullDays} + {$totalHalfDays}x 1/2 HARI" : "{$totalHalfDays}x 1/2 HARI";
    } else {
        $absenKerjaText = "{$presentDays} HARI";
    }

    $lateCount = $att['late'] ?? 0;
    $earlyCount = $att['early_leaving_days'] ?? $att['early_leaving'] ?? 0;
    $lateLabelVal = $lateCount > 0 ? "{$lateCount}x" : '-';
    $earlyLabelVal = $earlyCount > 0 ? "{$earlyCount}x" : '-';
    $divJab = ($emp->division?->name ?? '-') . ' / ' . ($emp->position?->name ?? '-');

    // Collect Earnings (> 0 only, except basic salary)
    $earnings = [];
    $earnings[] = ['label' => $cycleLabel, 'amount' => $item->basic_salary];
    if ($item->fixed_allowance > 0) {
        $earnings[] = ['label' => 'Tunjangan Tetap', 'amount' => $item->fixed_allowance];
    }
    if ($item->daily_allowance > 0) {
        $earnings[] = ['label' => 'Tunjangan Harian', 'amount' => $item->daily_allowance];
    }
    if ($item->other_allowance > 0) {
        $earnings[] = ['label' => 'Tunjangan Lainnya', 'amount' => $item->other_allowance];
    }
    if ($item->overtime_amount > 0) {
        $earnings[] = ['label' => 'Upah Lembur', 'amount' => $item->overtime_amount];
    }
    if (($item->reimbursement_amount ?? 0) > 0) {
        $earnings[] = ['label' => 'Klaim Biaya', 'amount' => $item->reimbursement_amount];
    }
    if ($item->bonus > 0) {
        $earnings[] = ['label' => 'Bonus', 'amount' => $item->bonus];
    }

    // Collect Deductions (> 0 only)
    $deductions = [];
    if (($item->late_penalty_amount ?? 0) > 0) {
        $latePenaltyLabel = ($lateCount > 0 && $earlyCount > 0)
            ? 'Denda Telat & Plg Cepat'
            : ($earlyCount > 0 ? 'Denda Pulang Cepat' : 'Denda Telat Masuk');
        $deductions[] = ['label' => $latePenaltyLabel, 'amount' => $item->late_penalty_amount];
    }
    if (($item->alpha_penalty_amount ?? 0) > 0) {
        $deductions[] = ['label' => 'Potongan Alpha', 'amount' => $item->alpha_penalty_amount];
    }
    $halfDayAmount = (int) ($item->half_day_deduction_amount ?? 0);
    if ($halfDayAmount > 0) {
        $wageHalfDed = (int) ($att['half_day_wage_deduction'] ?? $halfDayAmount);
        $allowHalfDed = (int) ($att['half_day_allowance_deduction'] ?? 0);
        if ($allowHalfDed > 0) {
            if ($wageHalfDed > 0) {
                $deductions[] = ['label' => 'Potongan Gaji 1/2 Hari', 'amount' => $wageHalfDed];
            }
            $deductions[] = ['label' => 'Potongan Tunj 1/2 Hari', 'amount' => $allowHalfDed];
        } else {
            $deductions[] = ['label' => 'Potongan 1/2 Hari', 'amount' => $halfDayAmount];
        }
    }
    if ($bpjsTkTotal > 0) {
        $deductions[] = ['label' => 'BPJS TK', 'amount' => $bpjsTkTotal];
    }
    if ($bpjsKesTotal > 0) {
        $deductions[] = ['label' => 'BPJS Kesehatan', 'amount' => $bpjsKesTotal];
    }
    if (($item->pph21_amount ?? 0) > 0) {
        $deductions[] = ['label' => 'PPh 21', 'amount' => $item->pph21_amount];
    }
    if ($potonganPinjaman > 0) {
        $deductions[] = ['label' => 'Potongan Pinjaman', 'amount' => $potonganPinjaman];
    }
    if ($otherDeductionMinusLoan > 0) {
        $deductions[] = ['label' => 'Potongan Lainnya', 'amount' => $otherDeductionMinusLoan];
    }

    $maxRows = max(3, count($earnings), count($deductions));
@endphp

<div class="slip-box">
    <table class="slip-inner">
        <colgroup>
            <col style="width: 34.5%;">
            <col style="width: 15.5%;">
            <col style="width: 34.5%;">
            <col style="width: 15.5%;">
        </colgroup>

        <!-- Header Title -->
        <tr>
            <td colspan="4" class="slip-title-cell">
                <div>{{ $companyName }}</div>
                <div class="slip-subtitle">SLIP GAJI KARYAWAN</div>
            </td>
        </tr>

        <!-- Meta Rows -->
        <tr>
            <td colspan="2" class="meta-cell-left font-bold">
                NAMA : {{ strtoupper($emp->name ?? '-') }}
            </td>
            <td colspan="2" class="meta-cell-right">
                HARI / TANGGAL : {{ $dateFormatted }}
            </td>
        </tr>
        <tr>
            <td colspan="2" class="meta-cell-left">
                DIV/JAB : {{ strtoupper($divJab) }}
            </td>
            <td colspan="2" class="meta-cell-right">
                TELAT MASUK : {{ $lateLabelVal }}<br>PULANG CEPAT : {{ $earlyLabelVal }}
            </td>
        </tr>
        <tr>
            <td colspan="2" class="meta-cell-left">
                PERIODE : {{ $periodText }}
            </td>
            <td colspan="2" class="meta-cell-right">
                ABSEN KERJA : {{ $absenKerjaText }}
            </td>
        </tr>

        <!-- Financial Column Header -->
        <tr>
            <th class="fin-th-left">Penghasilan</th>
            <th class="fin-th-inc-val">Jumlah</th>
            <th class="fin-th-left">Potongan</th>
            <th class="fin-th-ded-val">Jumlah</th>
        </tr>

        <!-- Financial Body Rows -->
        @for ($i = 0; $i < $maxRows; $i++)
            @php
                $inc = $earnings[$i] ?? null;
                $ded = $deductions[$i] ?? null;
            @endphp
            <tr>
                <td class="fin-td-label">@if ($inc){{ $inc['label'] }}@else&nbsp;@endif</td>
                <td class="fin-td-inc-val">{{ $inc ? number_format($inc['amount'], 0, ',', '.') : '' }}</td>
                @if (empty($deductions) && $i === 0)
                    <td class="fin-td-label italic">Nihil</td>
                    <td class="fin-td-ded-val">-</td>
                @else
                    <td class="fin-td-label">{{ $ded ? $ded['label'] : '' }}</td>
                    <td class="fin-td-ded-val">{{ $ded ? number_format($ded['amount'], 0, ',', '.') : '' }}</td>
                @endif
            </tr>
        @endfor

        <!-- Total Row -->
        <tr>
            <td class="total-td-label">Total Masuk</td>
            <td class="total-td-inc-val">Rp {{ number_format($item->total_earnings, 0, ',', '.') }}</td>
            <td class="total-td-label">Total Potong</td>
            <td class="total-td-ded-val">Rp {{ number_format($item->total_deductions, 0, ',', '.') }}</td>
        </tr>

        <!-- Summary Footer -->
        <tr>
            <td colspan="2" class="sum-label sum-label-first">GAJI YANG DI TERIMA</td>
            <td class="sum-sep sum-label-first">: Rp</td>
            <td class="sum-val sum-label-first">{{ number_format($item->net_salary, 0, ',', '.') }}</td>
        </tr>
        <tr>
            <td colspan="2" class="sum-label sum-label-last">SISA PINJAMAN POKOK</td>
            <td class="sum-sep sum-label-last">: Rp</td>
            <td class="sum-val sum-label-last">{{ $sisaPinjaman > 0 ? number_format($sisaPinjaman, 0, ',', '.') : '-' }}</td>
        </tr>
    </table>
</div>
