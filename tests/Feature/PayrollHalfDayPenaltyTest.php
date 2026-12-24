<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanyPayrollSetting;
use App\Models\Division;
use App\Models\Employee;
use App\Models\PayrollItem;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PayrollHalfDayPenaltyTest extends TestCase
{
    use RefreshDatabase;

    protected User $ownerUser;
    protected Company $company;
    protected Branch $branch;
    protected Division $division;
    protected Position $position;
    protected Shift $shift;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownerUser = User::factory()->create(['role' => 'owner']);
        $this->company = Company::create([
            'user_id' => $this->ownerUser->id,
            'name_company' => 'PT Half Day Test',
            'email' => 'owner@halfday.test',
            'phone' => '081234567890',
            'province' => 'Jawa Tengah',
            'city' => 'Kudus',
            'business_type' => 'Teknologi',
        ]);

        $this->branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Pusat',
            'code' => 'PST',
            'timezone' => 'WIB',
            'radius' => 100,
            'latitude' => -6.8,
            'longitude' => 110.8,
            'address' => 'Kudus',
        ]);

        $this->division = Division::create([
            'company_id' => $this->company->id,
            'name' => 'Operasional',
        ]);

        $this->position = Position::create([
            'company_id' => $this->company->id,
            'name' => 'Staff',
            'permissions' => Position::defaultPermissions(),
        ]);

        // 8-hour shift: half-shift target = 4 hours (240 minutes)
        $this->shift = Shift::create([
            'company_id' => $this->company->id,
            'name' => 'Pagi 8 Jam',
            'clock_in' => '08:00:00',
            'clock_out' => '16:00:00',
        ]);
    }

    protected function createEmployee(array $overrides = []): Employee
    {
        $empUser = User::factory()->create(['role' => 'employee']);

        return Employee::create(array_merge([
            'user_id' => $empUser->id,
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'division_id' => $this->division->id,
            'position_id' => $this->position->id,
            'name' => $empUser->name,
            'email' => $empUser->email,
            'payroll_cycle' => 'weekly',
            'basic_salary' => 600000, // 100k/day (weekly / 6)
            'daily_allowance' => 0,
            'late_penalty_type' => 'prorate',
            'late_penalty_nominal' => 10000,
            'alpha_penalty_type' => 'prorate',
            'alpha_penalty_nominal' => 0,
            'taxable' => false,
            'is_active' => true,
        ], $overrides));
    }

    protected function recordWorkDay(
        Employee $emp,
        string $date,
        string $clockIn,
        string $clockOut,
        int $workMinutes,
        int $lateMinutes = 0,
        int $earlyLeavingMinutes = 0
    ): void {
        WorkSchedule::create([
            'company_id' => $this->company->id,
            'employee_id' => $emp->id,
            'shift_id' => $this->shift->id,
            'date' => $date,
            'is_day_off' => false,
            'attendance_type' => 'one',
        ]);

        Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $emp->id,
            'shift_id' => $this->shift->id,
            'date' => $date,
            'clock_in_time' => "{$date} {$clockIn}",
            'clock_out_time' => "{$date} {$clockOut}",
            'late_minutes' => $lateMinutes,
            'early_leaving_minutes' => $earlyLeavingMinutes,
            'total_work_minutes' => $workMinutes,
            'total_violation_minutes' => $lateMinutes + $earlyLeavingMinutes,
            'attendance_status' => $lateMinutes > 0 ? 'late' : 'very_good',
        ]);
    }

    public function test_sub_half_day_prorates_both_basic_wage_and_daily_allowance_in_both_penalty_modes(): void
    {
        CompanyPayrollSetting::create([
            'company_id' => $this->company->id,
            'default_payroll_cycle' => 'weekly',
            'monthly_working_days' => 25,
            'weekly_working_days' => 6,
            'is_late_penalty_active' => true,
            'late_penalty_target' => 'daily_allowance',
            'is_half_day_enabled' => true,
            'half_day_threshold_percent' => 50,
            'half_day_allowance_mode' => 'half',
        ]);

        // Client's exact example: 8h shift, 80k/day basic (480k/6 weekly) + 40k/day allowance = 120k/day (15k/hour)
        $weeklyEmp = $this->createEmployee([
            'payroll_cycle' => 'weekly',
            'basic_salary' => 480000, // 80k/day
            'daily_allowance' => 40000,
            'late_penalty_nominal' => 25000,
        ]);

        // Also verify daily employee: 80k/day + 40k/day allowance
        $dailyEmp = $this->createEmployee([
            'payroll_cycle' => 'daily',
            'basic_salary' => 80000,
            'daily_allowance' => 40000,
            'late_penalty_nominal' => 25000,
        ]);

        // Both weekly and daily work on the exact same date 2026-12-07
        $this->recordWorkDay($weeklyEmp, '2026-12-07', '08:00:00', '09:00:00', 60, 0, 420);
        $this->recordWorkDay($dailyEmp, '2026-12-07', '08:00:00', '09:00:00', 60, 0, 420);

        // Verify 'all' cycle is rejected; cycles must be generated explicitly per cycle
        $this->actingAs($this->ownerUser)
            ->post(route('owner.finance.payrolls.store'), [
                'start_date' => '2026-12-07',
                'end_date' => '2026-12-07',
                'payroll_cycle' => 'all',
            ])
            ->assertSessionHasErrors('payroll_cycle');

        $this->actingAs($this->ownerUser)
            ->post(route('owner.finance.payrolls.store'), [
                'start_date' => '2026-12-07',
                'end_date' => '2026-12-07',
                'payroll_cycle' => 'weekly',
            ])
            ->assertRedirect();

        // Different cycle ('daily') on the EXACT SAME dates succeeds without duplicate conflict
        $this->actingAs($this->ownerUser)
            ->post(route('owner.finance.payrolls.store'), [
                'start_date' => '2026-12-07',
                'end_date' => '2026-12-07',
                'payroll_cycle' => 'daily',
            ])
            ->assertRedirect();

        // Overlapping dates for the SAME cycle ('weekly') are blocked to prevent double pay
        $this->actingAs($this->ownerUser)
            ->post(route('owner.finance.payrolls.store'), [
                'start_date' => '2026-12-07',
                'end_date' => '2026-12-08',
                'payroll_cycle' => 'weekly',
            ])
            ->assertRedirect()
            ->assertSessionHas('error');

        $weeklyItem = PayrollItem::where('employee_id', $weeklyEmp->id)->firstOrFail();
        $this->assertEquals('weekly', $weeklyItem->payroll->payroll_cycle);
        // Weekly basic 480k + gross 1-day allowance 40k = 520k earnings; deduction = 70k (wage) + 35k (allowance) = 105k; net = 415k
        $this->assertEquals(480000, (int) $weeklyItem->basic_salary);
        $this->assertEquals(40000, (int) $weeklyItem->daily_allowance);
        $this->assertEquals(1, (int) $weeklyItem->half_day_count);
        $this->assertEquals(105000, (int) $weeklyItem->half_day_deduction_amount);
        $this->assertEquals(0, (int) $weeklyItem->late_penalty_amount);
        $this->assertEquals(415000, (int) $weeklyItem->net_salary);

        $dailyItem = PayrollItem::where('employee_id', $dailyEmp->id)->firstOrFail();
        $this->assertEquals(10000, (int) $dailyItem->basic_salary);
        $this->assertEquals(5000, (int) $dailyItem->daily_allowance);
        $this->assertEquals(1, (int) $dailyItem->half_day_count);
        $this->assertEquals(0, (int) $dailyItem->half_day_deduction_amount);
        $this->assertEquals(0, (int) $dailyItem->late_penalty_amount);
        $this->assertEquals(15000, (int) $dailyItem->net_salary);

        // Verify Show.vue receives exact sub-half-day earnings breakdown for display under Potongan 1/2 Hari
        $this->actingAs($this->ownerUser)
            ->get(route('owner.finance.payrolls.items.show', [$weeklyItem->payroll_id, $weeklyItem->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('item.employee.payroll_cycle', 'weekly')
                ->where('attendanceSummary.half_day', 1)
                ->where('attendanceSummary.standard_half_day_count', 0)
                ->where('attendanceSummary.sub_half_day_count', 1)
                ->where('attendanceSummary.sub_half_day_work_minutes', 60)
                ->where('attendanceSummary.sub_half_day_earned_wage', 10000)
                ->where('attendanceSummary.sub_half_day_earned_allowance', 5000)
                ->where('attendanceSummary.sub_half_day_earned_total', 15000)
                ->where('attendanceSummary.half_day_wage_deduction', 70000)
                ->where('attendanceSummary.half_day_allowance_deduction', 35000)
                ->where('attendanceSummary.half_day_full_wage', 80000)
                ->where('attendanceSummary.half_day_earned_wage', 10000)
                ->where('attendanceSummary.half_day_full_allowance', 40000)
                ->where('attendanceSummary.half_day_earned_allowance', 5000)
                ->where('attendanceSummary.late', 0)
                ->where('attendanceSummary.early_leaving_days', 0)
                ->where('attendanceSummary.late_penalty_target', 'daily_allowance')
                ->where('attendanceSummary.alpha_penalty_type', 'prorate')
                ->where('attendanceSummary.alpha_penalty_nominal', 0)
                ->where('attendanceSummary.daily_wage_rate', 80000)
                ->where('remainingLoanAmount', 0)
                ->where('attendanceSummary.late_penalty_type', 'prorate')
                ->where('attendanceSummary.late_penalty_nominal', 25000)
                ->where('attendanceSummary.daily_allowance_rate', 40000)
            );
    }

    public function test_weekly_employee_with_short_day_and_late_arrival_is_prorated_without_double_penalty(): void
    {
        CompanyPayrollSetting::create([
            'company_id' => $this->company->id,
            'default_payroll_cycle' => 'weekly',
            'monthly_working_days' => 25,
            'weekly_working_days' => 6,
            'is_late_penalty_active' => true,
            'late_penalty_target' => 'salary_deduction',
            'is_half_day_enabled' => true,
            'half_day_threshold_percent' => 50,
            'half_day_allowance_mode' => 'half',
        ]);

        // Weekly employee with 6h shift: 300k/6 = 50k/day basic + 65.5k/day allowance, late tariff = 27k/h
        $sixHourShift = Shift::create([
            'company_id' => $this->company->id,
            'name' => 'Shift 6 Jam',
            'clock_in' => '10:00:00',
            'clock_out' => '16:00:00',
        ]);

        $emp = $this->createEmployee([
            'payroll_cycle' => 'weekly',
            'basic_salary' => 300000,
            'daily_allowance' => 65500,
            'late_penalty_nominal' => 27000,
        ]);

        // 5 full days (Dec 7..10, Dec 12) + 1 sub-half day (Dec 11: 29 mins work, 330 mins late)
        foreach (['2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-12'] as $fullDate) {
            WorkSchedule::create([
                'company_id' => $this->company->id,
                'employee_id' => $emp->id,
                'shift_id' => $sixHourShift->id,
                'date' => $fullDate,
                'is_day_off' => false,
                'attendance_type' => 'one',
            ]);
            Attendance::create([
                'company_id' => $this->company->id,
                'employee_id' => $emp->id,
                'shift_id' => $sixHourShift->id,
                'date' => $fullDate,
                'clock_in_time' => "{$fullDate} 10:00:00",
                'clock_out_time' => "{$fullDate} 16:00:00",
                'late_minutes' => 0,
                'early_leaving_minutes' => 0,
                'total_work_minutes' => 360,
                'total_violation_minutes' => 0,
                'attendance_status' => 'very_good',
            ]);
        }

        WorkSchedule::create([
            'company_id' => $this->company->id,
            'employee_id' => $emp->id,
            'shift_id' => $sixHourShift->id,
            'date' => '2026-12-11',
            'is_day_off' => false,
            'attendance_type' => 'one',
        ]);
        Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $emp->id,
            'shift_id' => $sixHourShift->id,
            'date' => '2026-12-11',
            'clock_in_time' => '2026-12-11 15:30:33',
            'clock_out_time' => '2026-12-11 16:03:37',
            'late_minutes' => 330,
            'early_leaving_minutes' => 0,
            'total_work_minutes' => 29,
            'total_violation_minutes' => 330,
            'attendance_status' => 'poor',
        ]);

        $this->actingAs($this->ownerUser)
            ->post(route('owner.finance.payrolls.store'), [
                'start_date' => '2026-12-07',
                'end_date' => '2026-12-12',
                'payroll_cycle' => 'weekly',
            ])
            ->assertRedirect();

        $item = PayrollItem::where('employee_id', $emp->id)->firstOrFail();

        // Full 6 present days gross allowance = 6 * 65,500 = 393,000
        $this->assertEquals(393000, (int) $item->daily_allowance);
        // Combined half-day deduction for Dec 11 = 45,972 (wage) + (393,000 - 332,776 = 60,224 allowance) = 106,196
        $this->assertEquals(106196, (int) $item->half_day_deduction_amount);
        // No extra late penalty stacked on top of sub-half-day prorata
        $this->assertEquals(0, (int) $item->late_penalty_amount);
        // 300,000 + 393,000 - 106,196 = 586,804 (same net payout!)
        $this->assertEquals(586804, (int) $item->net_salary);

        // Verify F4 single slip print endpoint works cleanly and rendered slip card distinguishes sub-half days
        $this->actingAs($this->ownerUser)
            ->get(route('owner.finance.payrolls.slip-single', [$item->payroll_id, $item->id]))
            ->assertOk();

        $pdfService = app(\App\Services\PayrollSlipPdfService::class);
        $payroll = \App\Models\Payroll::with([
            'items.employee.position',
            'items.employee.division',
            'items.employee.company',
            'items.reimbursements',
            'items.loanInstallment.loan',
        ])->findOrFail($item->payroll_id);

        // Compute exact metrics via PayrollAttendanceService (ensuring sub-half day omits TELAT MASUK / PULANG CEPAT)
        $worked = Attendance::with('shift')->where('employee_id', $emp->id)->get();
        $scheds = WorkSchedule::with('shift')->where('employee_id', $emp->id)->get()
            ->keyBy(fn ($ws) => \Carbon\Carbon::parse($ws->date)->format('Y-m-d'));
        $attendanceService = app(\App\Services\PayrollAttendanceService::class);
        $pdfMetrics = $attendanceService->summarizeAttendancesForPayroll($worked, $scheds, true, 50);
        $pdfAllowanceBreakdown = $attendanceService->calculateDailyAllowanceBreakdown($pdfMetrics, 65500, 'half');
        $pdfHalfDaySplit = $attendanceService->splitHalfDayDeduction(
            (int) $item->half_day_deduction_amount,
            (float) $item->daily_allowance,
            $pdfAllowanceBreakdown
        );

        $html = view('pdf.payroll-slip-f4-v2', [
            'payroll' => $payroll,
            'company' => $this->company,
            'bpjsTk' => $this->company->bpjsKetenagakerjaan()->firstOrCreate(['company_id' => $this->company->id]),
            'bpjsKes' => $this->company->bpjsKesehatan()->firstOrCreate(['company_id' => $this->company->id]),
            'remainingLoans' => [$item->id => 0],
            'attendanceSummaries' => [
                $emp->id => [
                    'present' => $pdfMetrics['present_days'],
                    'half_day_count' => $pdfMetrics['half_day_count'],
                    'standard_half_day_count' => $pdfMetrics['standard_half_day_count'],
                    'sub_half_day_count' => $pdfMetrics['sub_half_day_count'],
                    'sub_half_day_work_minutes' => $pdfMetrics['sub_half_day_work_minutes'],
                    'half_day_wage_deduction' => $pdfHalfDaySplit['wage_deduction'],
                    'half_day_allowance_deduction' => $pdfHalfDaySplit['allowance_deduction'],
                    'late' => $pdfMetrics['penalized_late_days'],
                    'early_leaving' => $pdfMetrics['full_day_early_leaving_days'],
                    'early_leaving_days' => $pdfMetrics['full_day_early_leaving_days'],
                ],
            ],
            'isSingleSlip' => true,
        ])->render();

        $this->assertStringContainsString('5 + 1/2 HARI', $html);
        $this->assertStringContainsString('TELAT MASUK : -<br>PULANG CEPAT : -', $html);
        $this->assertStringContainsString('Potongan Gaji 1/2 Hari', $html);
        $this->assertStringContainsString('45.972', $html);
        $this->assertStringContainsString('Potongan Tunj 1/2 Hari', $html);
        $this->assertStringContainsString('60.224', $html);
        $this->assertStringNotContainsString('(PRORATA)', $html);
        $this->assertStringNotContainsString('ABSEN KERJA : 6 HARI', $html);

        // Also verify early-leaving-only slip card shows Denda Pulang Cepat & PLG CEPAT : 1x
        $payroll->items->first()->late_penalty_amount = 57500;
        $earlyOnlyHtml = view('pdf.payroll-slip-f4-v2', [
            'payroll' => $payroll,
            'company' => $this->company,
            'bpjsTk' => $this->company->bpjsKetenagakerjaan()->firstOrCreate(['company_id' => $this->company->id]),
            'bpjsKes' => $this->company->bpjsKesehatan()->firstOrCreate(['company_id' => $this->company->id]),
            'remainingLoans' => [$item->id => 0],
            'attendanceSummaries' => [
                $emp->id => [
                    'present' => 6,
                    'half_day_count' => 0,
                    'standard_half_day_count' => 0,
                    'sub_half_day_count' => 0,
                    'sub_half_day_work_minutes' => 0,
                    'late' => 0,
                    'early_leaving' => 1,
                    'early_leaving_days' => 1,
                ],
            ],
            'isSingleSlip' => true,
        ])->render();

        $this->assertStringContainsString('TELAT MASUK : -<br>PULANG CEPAT : 1x', $earlyOnlyHtml);
        $this->assertStringContainsString('Denda Pulang Cepat', $earlyOnlyHtml);
    }

    public function test_sub_half_standard_half_and_full_day_early_leaving_buckets_work_together(): void
    {
        CompanyPayrollSetting::create([
            'company_id' => $this->company->id,
            'default_payroll_cycle' => 'weekly',
            'monthly_working_days' => 25,
            'weekly_working_days' => 6,
            'is_late_penalty_active' => true,
            'late_penalty_target' => 'salary_deduction',
            'is_half_day_enabled' => true,
            'half_day_threshold_percent' => 60, // <= 4.8h (288 mins) = half-day bucket; < 4h = prorata; > 4.8h = full day
            'half_day_allowance_mode' => 'half',
        ]);

        // Daily employee: 100k/day, penalty = 10k/hour
        $emp = $this->createEmployee([
            'payroll_cycle' => 'daily',
            'basic_salary' => 100000,
            'daily_allowance' => 40000,
            'late_penalty_nominal' => 10000,
        ]);

        // Day 1: 120 mins (< 4h = sub_half) -> prorated 120/480 = 25% of (100k + 40k) = 25k basic + 10k allowance = 35k, late_penalty = 0
        $this->recordWorkDay($emp, '2026-12-07', '09:00:00', '11:00:00', 120, 60, 300);
        // Day 2: Works 4.5 hours (270 mins, between 4h and 4.8h) on time -> standard half-day = 50k basic + 20k allowance, penalty = 0
        $this->recordWorkDay($emp, '2026-12-08', '08:00:00', '12:30:00', 270, 0, 210);
        // Day 3: Works 6 hours (360 mins > 288 mins threshold) leaving 2h early -> full day (100k + 40k) + 2h early penalty (20k)
        $this->recordWorkDay($emp, '2026-12-09', '08:00:00', '14:00:00', 360, 0, 120);

        $this->actingAs($this->ownerUser)
            ->post(route('owner.finance.payrolls.store'), [
                'start_date' => '2026-12-07',
                'end_date' => '2026-12-09',
                'payroll_cycle' => 'daily',
            ])
            ->assertRedirect();

        $item = PayrollItem::where('employee_id', $emp->id)->firstOrFail();

        // Basic: 25k (Day 1) + 50k (Day 2) + 100k (Day 3) = 175k
        $this->assertEquals(175000, (int) $item->basic_salary);
        // Allowance: 10k (Day 1) + 20k (Day 2) + 40k (Day 3) = 70k
        $this->assertEquals(70000, (int) $item->daily_allowance);
        $this->assertEquals(2, (int) $item->half_day_count);
        // Day 1 (0) + Day 2 (0) + Day 3 (20k) = 20k
        $this->assertEquals(20000, (int) $item->late_penalty_amount);
        // 175k + 70k - 20k = 225k
        $this->assertEquals(225000, (int) $item->net_salary);
    }

    public function test_daily_allowance_target_follows_employee_tariff_capped_at_daily_allowance(): void
    {
        CompanyPayrollSetting::create([
            'company_id' => $this->company->id,
            'default_payroll_cycle' => 'weekly',
            'monthly_working_days' => 25,
            'weekly_working_days' => 6,
            'is_late_penalty_active' => true,
            'late_penalty_target' => 'daily_allowance',
            'is_half_day_enabled' => true,
            'half_day_threshold_percent' => 50,
            'half_day_allowance_mode' => 'half',
        ]);

        // Employee A (like Feris): 57.5k allowance, prorate 10k/h -> 145 mins early = 24,167 (< 57,500)
        $empUnderCap = $this->createEmployee([
            'payroll_cycle' => 'weekly',
            'basic_salary' => 300000,
            'daily_allowance' => 57500,
            'late_penalty_type' => 'prorate',
            'late_penalty_nominal' => 10000,
        ]);

        // Employee B: 57.5k allowance, prorate 30k/h -> 145 mins early = 72,500 -> capped at 57,500 (basic salary safe!)
        $empOverCap = $this->createEmployee([
            'payroll_cycle' => 'weekly',
            'basic_salary' => 300000,
            'daily_allowance' => 57500,
            'late_penalty_type' => 'prorate',
            'late_penalty_nominal' => 30000,
        ]);

        // Both work 335 mins (> 50% of 8h = 240 mins) with 145 mins early leaving
        $this->recordWorkDay($empUnderCap, '2026-12-07', '08:00:00', '13:35:00', 335, 0, 145);
        $this->recordWorkDay($empOverCap, '2026-12-07', '08:00:00', '13:35:00', 335, 0, 145);

        $this->actingAs($this->ownerUser)
            ->post(route('owner.finance.payrolls.store'), [
                'start_date' => '2026-12-07',
                'end_date' => '2026-12-07',
                'payroll_cycle' => 'weekly',
            ])
            ->assertRedirect();

        $itemUnder = PayrollItem::where('employee_id', $empUnderCap->id)->firstOrFail();
        $itemOver = PayrollItem::where('employee_id', $empOverCap->id)->firstOrFail();

        $this->assertEquals(24167, (int) $itemUnder->late_penalty_amount);
        $this->assertEquals(57500, (int) $itemOver->late_penalty_amount);
        $this->assertEquals(300000, (int) $itemOver->net_salary); // basic salary stays completely untouched
    }

    public function test_salary_deduction_full_day_enforces_daily_anti_minus_cap(): void
    {
        CompanyPayrollSetting::create([
            'company_id' => $this->company->id,
            'default_payroll_cycle' => 'daily',
            'monthly_working_days' => 25,
            'weekly_working_days' => 6,
            'is_late_penalty_active' => true,
            'late_penalty_target' => 'salary_deduction',
            'is_half_day_enabled' => true,
            'half_day_threshold_percent' => 50,
            'half_day_allowance_mode' => 'half',
        ]);

        // Daily employee: 50k wage + 30k allowance = 80k/day max, penalty = 30k/hour
        $emp = $this->createEmployee([
            'payroll_cycle' => 'daily',
            'basic_salary' => 50000,
            'daily_allowance' => 30000,
            'late_penalty_type' => 'prorate',
            'late_penalty_nominal' => 30000,
        ]);

        // Day 1: Full day normal -> earns 80k
        $this->recordWorkDay($emp, '2026-12-07', '08:00:00', '16:00:00', 480, 0, 0);
        // Day 2: Works 241 mins (> 50%), late 120m + early 119m = 239m -> raw penalty 119,500 > 80k day cap!
        $this->recordWorkDay($emp, '2026-12-08', '10:00:00', '14:01:00', 241, 120, 119);

        $this->actingAs($this->ownerUser)
            ->post(route('owner.finance.payrolls.store'), [
                'start_date' => '2026-12-07',
                'end_date' => '2026-12-08',
                'payroll_cycle' => 'daily',
            ])
            ->assertRedirect();

        $item = PayrollItem::where('employee_id', $emp->id)->firstOrFail();

        $this->assertEquals(80000, (int) $item->late_penalty_amount);
        $this->assertEquals(80000, (int) $item->net_salary); // Day 1 remains intact
    }

    public function test_second_half_afternoon_attendance_on_any_shift_counts_as_half_day_without_double_late_penalty(): void
    {
        CompanyPayrollSetting::create([
            'company_id' => $this->company->id,
            'default_payroll_cycle' => 'weekly',
            'monthly_working_days' => 25,
            'weekly_working_days' => 6,
            'is_late_penalty_active' => true,
            'late_penalty_target' => 'salary_deduction',
            'is_half_day_enabled' => true,
            'half_day_threshold_percent' => 50,
            'half_day_allowance_mode' => 'half',
        ]);

        // Test 1: 8-hour shift (08:00-16:00), employee works second half 12:00-16:00 (240 mins work, 240 mins late_minutes)
        $emp8h = $this->createEmployee([
            'payroll_cycle' => 'weekly',
            'basic_salary' => 600000, // 100k/day
            'daily_allowance' => 40000,
            'late_penalty_type' => 'prorate',
            'late_penalty_nominal' => 15000,
        ]);
        $this->recordWorkDay($emp8h, '2026-12-07', '12:00:00', '16:00:00', 240, 240, 0);

        // Test 2: 6-hour shift (10:00-16:00), employee works second half 13:00-16:00 (180 mins work, 180 mins late_minutes)
        $sixHourShift = Shift::create([
            'company_id' => $this->company->id,
            'name' => 'Shift 6 Jam',
            'clock_in' => '10:00:00',
            'clock_out' => '16:00:00',
        ]);
        $emp6h = $this->createEmployee([
            'payroll_cycle' => 'weekly',
            'basic_salary' => 600000, // 100k/day
            'daily_allowance' => 40000,
            'late_penalty_type' => 'prorate',
            'late_penalty_nominal' => 15000,
        ]);
        WorkSchedule::create([
            'company_id' => $this->company->id,
            'employee_id' => $emp6h->id,
            'shift_id' => $sixHourShift->id,
            'date' => '2026-12-07',
            'is_day_off' => false,
            'attendance_type' => 'one',
        ]);
        Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $emp6h->id,
            'shift_id' => $sixHourShift->id,
            'date' => '2026-12-07',
            'clock_in_time' => '2026-12-07 13:00:00',
            'clock_out_time' => '2026-12-07 16:00:00',
            'late_minutes' => 180,
            'early_leaving_minutes' => 0,
            'total_work_minutes' => 180,
            'total_violation_minutes' => 180,
            'attendance_status' => 'poor',
        ]);

        $this->actingAs($this->ownerUser)
            ->post(route('owner.finance.payrolls.store'), [
                'start_date' => '2026-12-07',
                'end_date' => '2026-12-07',
                'payroll_cycle' => 'weekly',
            ])
            ->assertRedirect();

        foreach ([$emp8h, $emp6h] as $emp) {
            $item = PayrollItem::where('employee_id', $emp->id)->firstOrFail();

            // Counted cleanly as standard half-day (50k wage + 20k allowance deduction = 70k), NO stacked late penalty
            $this->assertEquals(1, (int) $item->half_day_count);
            $this->assertEquals(70000, (int) $item->half_day_deduction_amount);
            $this->assertEquals(0, (int) $item->late_penalty_amount);
            $this->assertEquals(570000, (int) $item->net_salary);

            $this->actingAs($this->ownerUser)
                ->get(route('owner.finance.payrolls.items.show', [$item->payroll_id, $item->id]))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->where('attendanceSummary.half_day', 1)
                    ->where('attendanceSummary.standard_half_day_count', 1)
                    ->where('attendanceSummary.sub_half_day_count', 0)
                    ->where('attendanceSummary.late', 0)
                    ->where('attendanceSummary.early_leaving_days', 0)
                );
        }
    }

    public function test_new_joiner_is_not_charged_alpha_before_joined_at_and_open_attendances_are_detected(): void
    {
        CompanyPayrollSetting::create([
            'company_id' => $this->company->id,
            'default_payroll_cycle' => 'monthly',
            'monthly_working_days' => 25,
            'weekly_working_days' => 6,
            'is_late_penalty_active' => true,
            'late_penalty_target' => 'salary_deduction',
            'is_half_day_enabled' => true,
            'half_day_threshold_percent' => 50,
            'half_day_allowance_mode' => 'half',
        ]);

        // Employee joins mid-month on Dec 15, even though schedules exist since Dec 12
        $emp = $this->createEmployee([
            'name' => 'Karyawan Baru',
            'payroll_cycle' => 'monthly',
            'basic_salary' => 3100000,
            'daily_allowance' => 0,
            'joined_at' => '2026-12-15',
        ]);

        foreach (['2026-12-12', '2026-12-13', '2026-12-14'] as $preJoinDate) {
            WorkSchedule::create([
                'company_id' => $this->company->id,
                'employee_id' => $emp->id,
                'shift_id' => $this->shift->id,
                'date' => $preJoinDate,
                'is_day_off' => false,
                'attendance_type' => 'one',
            ]);
        }

        // Works Dec 15 but forgets to clock out (clock_out_time = null)
        WorkSchedule::create([
            'company_id' => $this->company->id,
            'employee_id' => $emp->id,
            'shift_id' => $this->shift->id,
            'date' => '2026-12-15',
            'is_day_off' => false,
            'attendance_type' => 'one',
        ]);
        Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $emp->id,
            'shift_id' => $this->shift->id,
            'date' => '2026-12-15',
            'clock_in_time' => '2026-12-15 08:00:00',
            'clock_out_time' => null,
            'late_minutes' => 0,
            'early_leaving_minutes' => 0,
            'total_work_minutes' => 0,
            'total_violation_minutes' => 0,
            'attendance_status' => 'clocked_in',
        ]);

        // Open attendance warning endpoint detects the missing clock-out before generation
        $this->actingAs($this->ownerUser)
            ->getJson(route('owner.finance.payrolls.open-attendances', [
                'payroll_cycle' => 'monthly',
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
            ]))
            ->assertOk()
            ->assertJsonPath('count', 1)
            ->assertJsonPath('items.0.employee_name', 'Karyawan Baru');

        $this->actingAs($this->ownerUser)
            ->post(route('owner.finance.payrolls.store'), [
                'start_date' => '2026-12-01',
                'end_date' => '2026-12-31',
                'payroll_cycle' => 'monthly',
            ])
            ->assertRedirect();

        $item = PayrollItem::where('employee_id', $emp->id)->firstOrFail();

        // Pre-join dates Dec 12..14 MUST NOT count as alpha! Only prorata new-join applies.
        $this->assertEquals(0, (int) $item->alpha_penalty_amount);

        $this->actingAs($this->ownerUser)
            ->get(route('owner.finance.payrolls.items.show', [$item->payroll_id, $item->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('attendanceSummary.absent', 0)
            );
    }
}
