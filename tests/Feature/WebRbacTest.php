<?php

namespace Tests\Feature;

use App\Mail\SendOtpMail;
use App\Models\Attendance;
use App\Models\Branch;
use App\Models\Company;
use App\Models\CompanyPayrollSetting;
use App\Models\Division;
use App\Models\Employee;
use App\Models\LeaveCategory;
use App\Models\Loan;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WebRbacTest extends TestCase
{
    use RefreshDatabase;

    protected User $ownerUser;
    protected Company $company;
    protected Branch $branch;
    protected Division $division;
    protected Position $position;
    protected User $employeeUser;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Owner & Company setup
        $this->ownerUser = User::factory()->create(['role' => 'owner']);
        $this->company = Company::create([
            'user_id' => $this->ownerUser->id,
            'name_company' => 'PT Frans Maju Bersama',
            'email' => 'company@example.com',
            'phone' => '02112345678',
            'province' => 'DKI Jakarta',
            'city' => 'Jakarta Selatan',
            'business_type' => 'Teknologi Informasi',
        ]);
        $this->ownerUser->update(['company_id' => $this->company->id]);

        $this->branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Kantor Pusat Jakarta',
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'radius' => 100,
        ]);

        $this->division = Division::create([
            'company_id' => $this->company->id,
            'name' => 'Human Resources',
        ]);

        // 2. Position with isolated Mobile & Web permissions
        // Web: leave_balances is OFF, employees is ON
        // Mobile: leave_balances is ON
        $permissions = [
            'mobile' => [
                'leave_balances' => ['view' => true, 'create' => false, 'edit' => true, 'delete' => false],
            ],
            'web' => [
                'leave_balances' => ['view' => false, 'create' => false, 'edit' => false, 'delete' => false],
                'employees' => ['view' => true, 'create' => false, 'edit' => false, 'delete' => false],
            ],
        ];

        $this->position = Position::create([
            'company_id' => $this->company->id,
            'name' => 'HR Staff',
            'permissions' => $permissions,
        ]);
        $this->position->branches()->sync([$this->branch->id]);
        $this->position->divisions()->sync([$this->division->id]);

        // 3. Employee User
        $this->employeeUser = User::factory()->create(['role' => 'employee']);
        $this->employee = Employee::create([
            'company_id' => $this->company->id,
            'user_id' => $this->employeeUser->id,
            'branch_id' => $this->branch->id,
            'division_id' => $this->division->id,
            'position_id' => $this->position->id,
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'phone' => '081234567890',
            'is_active' => true,
        ]);
    }

    public function test_mobile_and_web_permissions_are_completely_isolated()
    {
        // Mobile platform check: leave_balances is true
        $this->assertTrue(
            $this->employeeUser->hasPermission('leave_balances', 'view', 'mobile'),
            'Mobile must have leave_balances view permission.'
        );

        // Web platform check: leave_balances is false
        $this->assertFalse(
            $this->employeeUser->hasPermission('leave_balances', 'view', 'web'),
            'Web must NOT have leave_balances view permission when toggled off.'
        );

        // Web platform check: employees is true
        $this->assertTrue(
            $this->employeeUser->hasPermission('employees', 'view', 'web'),
            'Web must have employees view permission.'
        );

        // Both getCompany() and ->company attribute should resolve the employee's company
        $this->assertNotNull($this->employeeUser->getCompany());
        $this->assertEquals($this->company->id, $this->employeeUser->getCompany()->id);
        $this->assertNotNull($this->employeeUser->company);
        $this->assertEquals($this->company->id, $this->employeeUser->company->id);

        // Mobile effective permissions dictionary has 25 keys
        $mobileEffective = $this->employeeUser->getEffectivePermissions('mobile');
        $this->assertCount(25, $mobileEffective);
        $this->assertTrue($mobileEffective['leave_balances']['view']);

        // Web effective permissions dictionary has 21 clean keys
        $webEffective = $this->employeeUser->getEffectivePermissions('web');
        $this->assertCount(21, $webEffective);
        $this->assertFalse($webEffective['leave_balances']['view']);
        $this->assertTrue($webEffective['employees']['view']);
    }

    public function test_web_leave_balances_route_is_denied_when_turned_off_in_web()
    {
        $this->actingAs($this->employeeUser);

        // 1. Direct browser request redirects to dashboard with error flash
        $response = $this->get(route('owner.management.leaves.balance.index'));
        $response->assertRedirect(route('owner.dashboard'));
        $response->assertSessionHas('error');

        // 2. JSON / API client request returns 403 Forbidden
        $jsonResponse = $this->getJson(route('owner.management.leaves.balance.index'));
        $jsonResponse->assertStatus(403);
    }

    public function test_web_leave_balances_route_succeeds_when_turned_on_in_web()
    {
        // Turn ON leave_balances in Web
        $currentPerms = $this->position->permissions;
        $currentPerms['web']['leave_balances'] = ['view' => true, 'create' => false, 'edit' => true, 'delete' => false];
        $this->position->update(['permissions' => $currentPerms]);
        $this->employeeUser->unsetRelation('employee');

        // Create a leave category so balance query works
        LeaveCategory::create([
            'company_id' => $this->company->id,
            'name' => 'Cuti Tahunan',
            'default_quota' => 12,
        ]);

        $this->actingAs($this->employeeUser);

        // Employee should now access web leave balance index without 403
        $response = $this->get(route('owner.management.leaves.balance.index'));
        $response->assertStatus(200);
    }

    public function test_owner_can_access_dashboard_with_all_permissions()
    {
        $this->actingAs($this->ownerUser);

        $response = $this->get(route('owner.dashboard'));
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Owner/Dashboard/Index')
            ->where('isOwner', true)
            ->where('permissions.employees', true)
            ->where('permissions.payrolls', true)
        );
    }

    public function test_employee_can_access_dashboard_with_scoped_rbac_permissions()
    {
        $this->actingAs($this->employeeUser);

        $response = $this->get(route('owner.dashboard'));
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Owner/Dashboard/Index')
            ->where('isOwner', false)
            ->where('permissions.employees', true) // HR Staff has employees permission
            ->where('permissions.payrolls', false) // HR Staff has NO payroll permission
            ->where('formattedPayroll', null) // Financial data hidden!
        );
    }

    public function test_owner_can_view_attendance_detail_page()
    {
        $attendance = Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'date' => '2026-12-05',
            'clock_in_time' => '2026-12-05 08:05:00',
            'attendance_status' => 'present',
            'notes' => "Masuk: Tepat waktu\nPulang: Selesai",
        ]);

        $this->actingAs($this->ownerUser);

        $response = $this->get(route('owner.reports.attendances.show', $attendance->id));
        $response->assertStatus(200);
        $response->assertInertia(fn ($page) => $page
            ->component('Owner/Reports/Attendances/Show')
            ->where('attendance.id', $attendance->id)
            ->where('attendance.employee.id', $this->employee->id)
            ->where('attendance.employee.branch.id', $this->branch->id)
        );
    }

    public function test_owner_can_view_loan_detail_and_payroll_items()
    {
        $loan = Loan::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'date' => '2026-12-01',
            'amount' => 500000,
            'tenor' => 5,
            'status' => 'approved',
        ]);

        $payroll = Payroll::create([
            'company_id' => $this->company->id,
            'code' => 'PAY-TEST-001',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-07',
            'status' => 'process',
            'total_employees' => 1,
            'total_amount' => 1000000,
        ]);

        $payrollItem = PayrollItem::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $this->employee->id,
            'basic_salary' => 1000000,
            'net_salary' => 1000000,
        ]);

        $this->actingAs($this->ownerUser);

        $loanResponse = $this->get(route('owner.finance.loans.show', $loan->id));
        $loanResponse->assertStatus(200);
        $loanResponse->assertInertia(fn ($page) => $page
            ->component('Owner/Finance/Loans/Show')
            ->where('loan.id', $loan->id)
            ->where('loan.employee.company_id', $this->company->id)
        );

        $payrollResponse = $this->get(route('owner.finance.payrolls.show', $payroll->id));
        $payrollResponse->assertStatus(200);
        $payrollResponse->assertInertia(fn ($page) => $page
            ->component('Owner/Finance/Payrolls/Show')
            ->has('payroll.items', 1)
        );

        $itemResponse = $this->get(route('owner.finance.payrolls.items.show', [$payroll->id, $payrollItem->id]));
        $itemResponse->assertStatus(200);
        $itemResponse->assertInertia(fn ($page) => $page
            ->component('Owner/Finance/Payrolls/Items/Show')
            ->where('item.id', $payrollItem->id)
        );
    }

    public function test_weekly_payroll_alpha_prorate_divides_by_weekly_working_days()
    {
        $this->employee->update([
            'payroll_cycle' => 'weekly',
            'basic_salary' => 600000,
            'alpha_penalty_type' => 'prorate',
            'alpha_penalty_nominal' => 0,
            'taxable' => false,
        ]);

        // 1 explicit alpha day in the weekly period
        Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'date' => '2026-12-02',
            'attendance_status' => 'alpha',
        ]);

        $this->actingAs($this->ownerUser);

        $response = $this->post(route('owner.finance.payrolls.store'), [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-07',
            'payroll_cycle' => 'weekly',
        ]);

        $response->assertRedirect();
        $item = PayrollItem::where('employee_id', $this->employee->id)->latest('id')->first();
        $this->assertNotNull($item);
        // 600,000 / 6 weekly working days = 100,000 for 1 alpha day
        $this->assertEquals(100000, (int) $item->alpha_penalty_amount);
        $this->assertEquals(500000, (int) $item->net_salary);

        // Verify unified F4 6-grid slip PDF generation returns 200 PDF
        $pdfResponse = $this->get(route('owner.finance.payrolls.slips', $item->payroll_id));
        $pdfResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $pdfResponse->headers->get('content-type'));
    }

    public function test_daily_allowance_late_penalty_mode_records_transparent_late_penalty_amount()
    {
        CompanyPayrollSetting::updateOrCreate(
            ['company_id' => $this->company->id],
            [
                'default_payroll_cycle' => 'monthly',
                'monthly_working_days' => 25,
                'weekly_working_days' => 6,
                'is_late_penalty_active' => true,
                'late_penalty_target' => 'daily_allowance',
            ]
        );

        $this->employee->update([
            'payroll_cycle' => 'weekly',
            'basic_salary' => 600000,
            'daily_allowance' => 25000,
            'late_penalty_type' => 'flat',
            'late_penalty_nominal' => 30000,
            'taxable' => false,
        ]);

        // 1 present on-time + 1 present late = 2 present days, 1 late day
        Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'date' => '2026-12-08',
            'clock_in_time' => '2026-12-08 08:00:00',
            'late_minutes' => 0,
            'attendance_status' => 'present',
        ]);
        Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'date' => '2026-12-09',
            'clock_in_time' => '2026-12-09 08:20:00',
            'late_minutes' => 20,
            'attendance_status' => 'late',
        ]);

        $this->actingAs($this->ownerUser);

        $response = $this->post(route('owner.finance.payrolls.store'), [
            'start_date' => '2026-12-08',
            'end_date' => '2026-12-14',
            'payroll_cycle' => 'weekly',
        ]);

        $response->assertRedirect();
        $item = PayrollItem::where('employee_id', $this->employee->id)->latest('id')->first();
        $this->assertNotNull($item);
        // Full daily_allowance for 2 present days = 50,000, late penalty for 1 late day = 25,000
        $this->assertEquals(50000, (int) $item->daily_allowance);
        $this->assertEquals(25000, (int) $item->late_penalty_amount);
        // Net salary stays 600,000 + 50,000 - 25,000 = 625,000
        $this->assertEquals(625000, (int) $item->net_salary);
    }

    public function test_default_late_penalty_mode_uses_employee_flat_nominal()
    {
        $this->employee->update([
            'payroll_cycle' => 'weekly',
            'basic_salary' => 600000,
            'daily_allowance' => 25000,
            'late_penalty_type' => 'flat',
            'late_penalty_nominal' => 15000,
            'taxable' => false,
        ]);

        // 1 present on-time + 2 late days (including one with status='late' and 0 late_minutes edge case)
        Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'date' => '2026-12-15',
            'clock_in_time' => '2026-12-15 08:00:00',
            'late_minutes' => 0,
            'attendance_status' => 'present',
        ]);
        Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'date' => '2026-12-16',
            'clock_in_time' => '2026-12-16 08:15:00',
            'late_minutes' => 15,
            'attendance_status' => 'late',
        ]);
        Attendance::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'date' => '2026-12-17',
            'clock_in_time' => '2026-12-17 08:05:00',
            'late_minutes' => 0,
            'attendance_status' => 'late',
        ]);

        $this->actingAs($this->ownerUser);

        $response = $this->post(route('owner.finance.payrolls.store'), [
            'start_date' => '2026-12-15',
            'end_date' => '2026-12-21',
            'payroll_cycle' => 'weekly',
        ]);

        $response->assertRedirect();
        $item = PayrollItem::where('employee_id', $this->employee->id)->latest('id')->first();
        $this->assertNotNull($item);
        // Daily allowance = 3 * 25,000 = 75,000; Flat late penalty = 2 * 15,000 = 30,000 (not 50,000!)
        $this->assertEquals(75000, (int) $item->daily_allowance);
        $this->assertEquals(30000, (int) $item->late_penalty_amount);
        $this->assertEquals(645000, (int) $item->net_salary);
    }

    public function test_web_forgot_password_otp_flow_resets_password()
    {
        Mail::fake();

        // 1. Guest can view forgot-password page
        $this->get(route('password.request'))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page->component('ForgotPassword'));

        // 2. Rejects unknown email & admin email
        $adminUser = User::factory()->create(['role' => 'admin', 'email' => 'superadmin@example.com']);
        $this->post(route('password.send-otp'), ['email' => 'unknown@example.com'])
            ->assertSessionHasErrors('email');
        $this->post(route('password.send-otp'), ['email' => $adminUser->email])
            ->assertSessionHasErrors('email');
        Mail::assertNothingSent();

        // 3. Sends OTP to registered owner email and stores in cache
        $this->post(route('password.send-otp'), ['email' => $this->ownerUser->email])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $sentOtp = null;
        Mail::assertSent(SendOtpMail::class, function (SendOtpMail $mail) use (&$sentOtp) {
            $sentOtp = $mail->otp;
            return $mail->hasTo($this->ownerUser->email) && $mail->type === 'reset_password';
        });
        $this->assertNotNull($sentOtp);
        $this->assertSame(6, strlen($sentOtp));

        // 4. Rejects wrong OTP, accepts valid OTP
        $this->post(route('password.verify-otp'), [
            'email' => $this->ownerUser->email,
            'otp' => '000000',
        ])->assertSessionHasErrors('otp');

        $this->post(route('password.verify-otp'), [
            'email' => $this->ownerUser->email,
            'otp' => $sentOtp,
        ])->assertSessionHasNoErrors();

        // 5. Resets password, forgets OTP, redirects to login with flash
        $this->post(route('password.reset'), [
            'email' => $this->ownerUser->email,
            'otp' => $sentOtp,
            'password' => 'NewSecret123',
            'password_confirmation' => 'NewSecret123',
        ])
            ->assertRedirect(route('login'))
            ->assertSessionHas('success');

        $this->ownerUser->refresh();
        $this->assertTrue(Hash::check('NewSecret123', $this->ownerUser->password));
        $this->assertNull(Cache::get('otp_reset_password_' . strtolower($this->ownerUser->email)));
    }
}
