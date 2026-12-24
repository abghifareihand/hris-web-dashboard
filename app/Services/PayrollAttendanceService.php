<?php

namespace App\Services;

use App\Models\Attendance;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PayrollAttendanceService
{
    /**
     * Resolve total shift duration in minutes (supports overnight shifts).
     */
    public function resolveShiftDurationMinutes($shift): int
    {
        if (!$shift || !$shift->clock_in || !$shift->clock_out) {
            return 0;
        }

        $in = Carbon::parse($shift->clock_in);
        $out = Carbon::parse($shift->clock_out);
        if ($out->lessThan($in)) {
            $out->addDay();
        }

        return (int) $in->diffInMinutes($out);
    }

    /**
     * Evaluate worked attendances into full-day, standard half-day (>= shift/2), and
     * prorated sub-half-day (< shift/2) buckets for payroll computation.
     *
     * @param  Collection<int, Attendance>  $workedAttendances
     * @param  Collection<string, WorkSchedule>  $scheduleByDate
     * @return array<string, mixed>
     */
    public function summarizeAttendancesForPayroll($workedAttendances, $scheduleByDate, bool $isHalfDayEnabled, int $thresholdPercent): array
    {
        $presentDays = $workedAttendances->count();
        $halfDayCount = 0;
        $standardHalfDayCount = 0;
        $subHalfDayCount = 0;
        $subHalfDayWorkMinutes = 0;
        $subHalfDayRatioSum = 0.0;
        $subHalfDayDeductionRatioSum = 0.0;

        $penalizedLateDays = 0;

        $fullDayViolations = [];
        $fullDayViolationDays = 0;
        $fullDayViolationMinutes = 0;
        $fullDayEarlyLeavingDays = 0;
        $fullDayEarlyLeavingMinutes = 0;

        foreach ($workedAttendances as $att) {
            $attDate = Carbon::parse($att->date)->format('Y-m-d');
            $lateMins = (int) ($att->late_minutes ?? 0);
            $isLate = $lateMins > 0 || $att->attendance_status === 'late';

            $metrics = $isHalfDayEnabled
                ? $this->resolveHalfDayMetrics($att, $scheduleByDate->get($attDate), $thresholdPercent)
                : ['category' => 'full', 'work_minutes' => 0, 'work_ratio' => 1.0];

            if ($metrics['category'] === 'sub_half') {
                $halfDayCount++;
                $subHalfDayCount++;
                $subHalfDayWorkMinutes += $metrics['work_minutes'];
                $subHalfDayRatioSum += $metrics['work_ratio'];
                $subHalfDayDeductionRatioSum += (1.0 - $metrics['work_ratio']);
            } elseif ($metrics['category'] === 'half') {
                $halfDayCount++;
                $standardHalfDayCount++;
            } else {
                $earlyMins = (int) ($att->early_leaving_minutes ?? 0);
                if ($isLate) {
                    $penalizedLateDays++;
                }
                if ($earlyMins > 0) {
                    $fullDayEarlyLeavingDays++;
                    $fullDayEarlyLeavingMinutes += $earlyMins;
                }

                if ($isLate || $earlyMins > 0) {
                    $fullDayViolationDays++;
                    $fullDayViolations[] = [
                        'is_late' => $isLate,
                        'violation_minutes' => $lateMins + $earlyMins,
                    ];
                }

                $fullDayViolationMinutes += $lateMins + $earlyMins;
            }
        }

        return [
            'present_days' => $presentDays,
            'half_day_count' => $halfDayCount,
            'standard_half_day_count' => $standardHalfDayCount,
            'sub_half_day_count' => $subHalfDayCount,
            'sub_half_day_work_minutes' => $subHalfDayWorkMinutes,
            'sub_half_day_ratio_sum' => $subHalfDayRatioSum,
            'sub_half_day_deduction_ratio_sum' => $subHalfDayDeductionRatioSum,
            'penalized_late_days' => $penalizedLateDays,
            'full_day_violations' => $fullDayViolations,
            'full_day_violation_days' => $fullDayViolationDays,
            'full_day_violation_minutes' => $fullDayViolationMinutes,
            'full_day_early_leaving_days' => $fullDayEarlyLeavingDays,
            'full_day_early_leaving_minutes' => $fullDayEarlyLeavingMinutes,
        ];
    }

    /**
     * Sum daily discipline penalties using employee flat/prorate tariff, capped per day
     * by the active daily ceiling (daily allowance or total daily earnings).
     */
    public function calculateCappedPenaltyTotal(array $violations, string $penaltyType, float $penaltyNominal, float $dailyCap): float
    {
        if ($penaltyNominal <= 0 || $dailyCap <= 0) {
            return 0.0;
        }

        $total = 0.0;
        foreach ($violations as $violation) {
            $raw = $penaltyType === 'flat'
                ? $penaltyNominal
                : round(($violation['violation_minutes'] ?? 0) * ($penaltyNominal / 60));

            $total += min($raw, $dailyCap);
        }

        return $total;
    }

    /**
     * Compute gross, earned, and half-day deduction amounts for daily allowance
     * across full days, standard half-days (>= shift/2), and prorated sub-half-days (< shift/2).
     *
     * @return array{gross: int, earned: int, deduction: int, sub_half_earned: int}
     */
    public function calculateDailyAllowanceBreakdown(array $metrics, float $dailyAllowanceRate, string $halfDayAllowanceMode): array
    {
        $presentDays = (int) ($metrics['present_days'] ?? 0);
        $halfDayCount = (int) ($metrics['half_day_count'] ?? 0);
        $standardHalfDayCount = (int) ($metrics['standard_half_day_count'] ?? 0);
        $subHalfDayRatioSum = (float) ($metrics['sub_half_day_ratio_sum'] ?? 0.0);
        $fullPresentDays = max(0, $presentDays - $halfDayCount);

        $halfDayAllowanceRate = match ($halfDayAllowanceMode) {
            'zero' => 0.0,
            'full' => $dailyAllowanceRate,
            default => $dailyAllowanceRate * 0.5,
        };

        // Hari < 1/2 shift dibayar prorata jam kerja aktual (kecuali opsi tidak dibayar / zero)
        $subHalfAllowance = $halfDayAllowanceMode === 'zero'
            ? 0.0
            : ($subHalfDayRatioSum * $dailyAllowanceRate);

        $gross = (int) round($presentDays * $dailyAllowanceRate);
        $earned = (int) round(
            ($fullPresentDays * $dailyAllowanceRate)
            + ($standardHalfDayCount * $halfDayAllowanceRate)
            + $subHalfAllowance
        );
        $deduction = $halfDayCount > 0 ? max(0, $gross - $earned) : 0;

        return [
            'gross' => $gross,
            'earned' => $earned,
            'deduction' => $deduction,
            'sub_half_earned' => (int) round($subHalfAllowance),
        ];
    }

    /**
     * Split stored half_day_deduction_amount into basic-wage and daily-allowance portions,
     * while preserving single-line display for legacy batches generated with net daily allowance.
     *
     * @return array{wage_deduction: int, allowance_deduction: int}
     */
    public function splitHalfDayDeduction(int $storedHalfDayDeduction, float $storedDailyAllowance, array $allowanceBreakdown): array
    {
        if ($storedHalfDayDeduction <= 0) {
            return ['wage_deduction' => 0, 'allowance_deduction' => 0];
        }

        $grossAllowance = $allowanceBreakdown['gross'];
        $expectedAllowanceDeduction = $allowanceBreakdown['deduction'];

        if ($grossAllowance > 0 && $storedDailyAllowance >= $grossAllowance && $expectedAllowanceDeduction > 0) {
            $allowanceDeduction = min($storedHalfDayDeduction, $expectedAllowanceDeduction);
            return [
                'wage_deduction' => max(0, $storedHalfDayDeduction - $allowanceDeduction),
                'allowance_deduction' => $allowanceDeduction,
            ];
        }

        return [
            'wage_deduction' => $storedHalfDayDeduction,
            'allowance_deduction' => 0,
        ];
    }

    /**
     * Classify an attendance record as 'full', 'half' (>= shift/2 and <= threshold), or
     * 'sub_half' (< shift/2 and <= threshold) and return actual work ratio against full shift.
     * Requires both clock-in/out and a known shift duration so open clock-ins are never falsely penalized.
     *
     * @return array{category: string, work_minutes: int, work_ratio: float}
     */
    public function resolveHalfDayMetrics(Attendance $att, ?WorkSchedule $ws, int $thresholdPercent): array
    {
        if (!$att->clock_in_time || !$att->clock_out_time) {
            return ['category' => 'full', 'work_minutes' => 0, 'work_ratio' => 1.0];
        }

        $shift = $att->shift ?? $ws?->shift;
        $shiftDurationMinutes = $this->resolveShiftDurationMinutes($shift);
        if ($shiftDurationMinutes <= 0) {
            return ['category' => 'full', 'work_minutes' => 0, 'work_ratio' => 1.0];
        }

        $workMinutes = (int) ($att->total_work_minutes ?? 0);
        if ($workMinutes <= 0) {
            $in = Carbon::parse($att->clock_in_time);
            $out = Carbon::parse($att->clock_out_time);
            $workMinutes = $out->greaterThan($in) ? (int) $in->diffInMinutes($out) : 0;
        }

        if ($workMinutes <= 0) {
            return ['category' => 'full', 'work_minutes' => 0, 'work_ratio' => 1.0];
        }

        $isHalfDay = $workMinutes <= ($shiftDurationMinutes * ($thresholdPercent / 100));
        if (!$isHalfDay) {
            return ['category' => 'full', 'work_minutes' => $workMinutes, 'work_ratio' => 1.0];
        }

        $halfDayTargetMinutes = (int) round($shiftDurationMinutes * 0.5);
        if ($workMinutes < $halfDayTargetMinutes) {
            return [
                'category' => 'sub_half',
                'work_minutes' => $workMinutes,
                'work_ratio' => min(0.5, $workMinutes / $shiftDurationMinutes),
            ];
        }

        return [
            'category' => 'half',
            'work_minutes' => $workMinutes,
            'work_ratio' => 0.5,
        ];
    }
}
