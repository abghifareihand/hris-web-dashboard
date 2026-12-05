<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Division;
use App\Models\Employee;
use App\Models\LeaveCategory;
use App\Models\LeaveRequest;
use App\Models\Loan;
use App\Models\Payroll;
use App\Models\PayrollItem;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiRbacTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;
    protected Branch $branchA;
    protected Branch $branchB;
    protected Division $divisionA;
    protected Position $positionStaff;
    protected Position $positionManager;
    protected User $ownerUser;
    protected User $staffUser;
    protected Employee $staffEmp;

    protected function setUp(): void
    {
        parent::setUp();

        // 1. Setup Company & Owner
        $this->ownerUser = User::factory()->create([
            'role' => 'owner',
        ]);
        $this->company = Company::create([
            'user_id' => $this->ownerUser->id,
            'name_company' => 'PT Test RBAC',
            'email' => 'company@example.com',
            'phone' => '02112345678',
            'province' => 'DKI Jakarta',
            'city' => 'Jakarta Selatan',
            'business_type' => 'Teknologi Informasi',
        ]);
        $this->ownerUser->update(['company_id' => $this->company->id]);

        // 2. Setup Branches & Division
        $this->branchA = Branch::create(['company_id' => $this->company->id, 'name' => 'Cabang Jakarta']);
        $this->branchB = Branch::create(['company_id' => $this->company->id, 'name' => 'Cabang Bandung']);
        $this->divisionA = Division::create(['company_id' => $this->company->id, 'name' => 'Divisi HR']);

        // 3. Setup Position Manager with leaves view + edit only
        $this->positionManager = Position::create([
            'company_id' => $this->company->id,
            'name' => 'HR Manager',
            'permissions' => [
                'leaves' => ['view' => true, 'create' => false, 'edit' => true, 'delete' => false],
                'company_employees' => ['view' => true, 'create' => false, 'edit' => false, 'delete' => false],
            ],
        ]);
        $this->positionManager->branches()->attach($this->branchA->id);
        $this->positionManager->divisions()->attach($this->divisionA->id);

        // 4. Setup Manager User & Employee
        $managerUser = User::factory()->create(['role' => 'employee']);
        $this->staffEmp = Employee::create([
            'company_id' => $this->company->id,
            'user_id' => $managerUser->id,
            'branch_id' => $this->branchA->id,
            'division_id' => $this->divisionA->id,
            'position_id' => $this->positionManager->id,
            'name' => 'Manager HR',
            'email' => 'manager.hr@example.com',
            'phone' => '081234567890',
            'is_active' => true,
        ]);
        $this->staffUser = $managerUser;
    }

    public function test_unauthenticated_request_is_rejected()
    {
        $response = $this->getJson('/api/owner/payrolls');
        $response->assertStatus(401);
    }

    public function test_employee_without_permission_is_forbidden()
    {
        Sanctum::actingAs($this->staffUser);

        // Staff does NOT have payrolls permission
        $response = $this->getJson('/api/owner/payrolls');
        $response->assertStatus(403);
        $response->assertJson([
            'status' => false,
            'message' => 'Anda tidak memiliki izin melihat data untuk menu ini.',
        ]);
    }

    public function test_employee_with_permission_can_access()
    {
        Sanctum::actingAs($this->staffUser);

        // Staff HAS leaves view permission
        $response = $this->getJson('/api/owner/leaves');
        $response->assertStatus(200);
        $response->assertJson(['status' => true]);
    }

    public function test_employee_cannot_perform_unpermitted_action()
    {
        Sanctum::actingAs($this->staffUser);

        // Staff does NOT have leaves delete permission
        $response = $this->deleteJson('/api/owner/leaves/999');
        $response->assertStatus(403);
        $response->assertJson([
            'status' => false,
            'message' => 'Anda tidak memiliki izin menghapus data untuk menu ini.',
        ]);
    }

    public function test_post_on_resource_id_is_detected_as_edit_not_create()
    {
        Sanctum::actingAs($this->staffUser); // Staff only has company_employees: view=true, create=false, edit=false

        // POST /api/owner/employees/{id} is an UPDATE/EDIT action, not create
        $response = $this->postJson("/api/owner/employees/{$this->staffEmp->id}", [
            'name' => 'Updated Name',
        ]);
        $response->assertStatus(403);
        $response->assertJson([
            'status' => false,
            'message' => 'Anda tidak memiliki izin mengubah data untuk menu ini.',
        ]);
    }

    public function test_branch_data_scoping_on_mobile_api()
    {
        // Setup employee in Branch B (Bandung)
        $empBUser = User::factory()->create(['role' => 'employee']);
        $empB = Employee::create([
            'company_id' => $this->company->id,
            'user_id' => $empBUser->id,
            'branch_id' => $this->branchB->id,
            'division_id' => $this->divisionA->id,
            'name' => 'Karyawan Bandung',
            'email' => 'bandung@example.com',
            'phone' => '08987654321',
            'is_active' => true,
        ]);

        // Setup employee in Branch A (Jakarta)
        $empAUser = User::factory()->create(['role' => 'employee']);
        $empA = Employee::create([
            'company_id' => $this->company->id,
            'user_id' => $empAUser->id,
            'branch_id' => $this->branchA->id,
            'division_id' => $this->divisionA->id,
            'name' => 'Karyawan Jakarta',
            'email' => 'jakarta@example.com',
            'phone' => '08987654322',
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->staffUser); // Manager is only allowed Branch A

        // Call employees list API
        $response = $this->getJson('/api/owner/employees');
        $response->assertStatus(200);
        $response->assertStatus(200);

        $employeeNames = collect($response->json('data'))->pluck('name')->toArray();

        // Must contain Karyawan Jakarta and Manager HR
        $this->assertContains('Karyawan Jakarta', $employeeNames);
        // Must NOT contain Karyawan Bandung (filtered out by Branch Scoping)
        $this->assertNotContains('Karyawan Bandung', $employeeNames);

        // Direct show on Bandung employee must return 403 Forbidden
        $showResponse = $this->getJson("/api/owner/employees/{$empB->id}");
        $showResponse->assertStatus(403);
        $showResponse->assertJson([
            'status' => false,
            'message' => 'Anda tidak memiliki akses ke cabang/divisi karyawan ini.',
        ]);
    }

    public function test_auth_me_returns_permissions_and_scoping()
    {
        Sanctum::actingAs($this->staffUser);

        $response = $this->getJson('/api/auth/me');
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'status',
            'user' => [
                'id',
                'role',
                'permissions',
                'allowed_branches',
                'allowed_divisions',
            ]
        ]);

        $userData = $response->json('user');
        $this->assertEquals([$this->branchA->id], $userData['allowed_branches']);
        $this->assertEquals([$this->divisionA->id], $userData['allowed_divisions']);
        $this->assertTrue($userData['permissions']['leaves']['view']);
        $this->assertTrue($userData['permissions']['leaves']['edit']);
        $this->assertFalse($userData['permissions']['leaves']['delete']);
    }

    public function test_permissions_json_keys_are_strictly_ordered_view_create_edit_delete()
    {
        $this->assertCount(25, Position::CANONICAL_MENU_KEYS);
        $this->assertContains('payslips', Position::CANONICAL_MENU_KEYS);
        $this->assertContains('feedbacks', Position::CANONICAL_MENU_KEYS);
        $this->assertContains('agendas', Position::CANONICAL_MENU_KEYS);
        $this->assertContains('company_payrolls', Position::CANONICAL_MENU_KEYS);
        $this->assertContains('leave_balances', Position::CANONICAL_MENU_KEYS);

        Sanctum::actingAs($this->staffUser);

        $response = $this->getJson('/api/auth/me');
        $response->assertStatus(200);

        $permissions = $response->json('user.permissions');
        $this->assertNotEmpty($permissions);

        foreach ($permissions as $menuKey => $actions) {
            $keys = array_keys($actions);
            $this->assertSame(['view', 'create', 'edit', 'delete'], $keys, "Menu [{$menuKey}] action keys must be ordered as view, create, edit, delete.");
        }
    }

    public function test_leave_approval_respects_branch_scoping()
    {
        // Setup employee in Branch B (Bandung)
        $empBUser = User::factory()->create(['role' => 'employee']);
        $empB = Employee::create([
            'company_id' => $this->company->id,
            'user_id' => $empBUser->id,
            'branch_id' => $this->branchB->id,
            'division_id' => $this->divisionA->id,
            'name' => 'Karyawan Bandung',
            'email' => 'bandung2@example.com',
            'phone' => '08987654323',
            'is_active' => true,
        ]);

        $category = LeaveCategory::create([
            'company_id' => $this->company->id,
            'name' => 'Cuti Tahunan',
            'default_days' => 12,
            'is_paid' => true,
        ]);

        $leaveB = LeaveRequest::create([
            'company_id' => $this->company->id,
            'employee_id' => $empB->id,
            'leave_category_id' => $category->id,
            'start_date' => now()->addDays(2),
            'end_date' => now()->addDays(3),
            'days_count' => 2,
            'reason' => 'Urusan keluarga',
            'status' => 'pending',
        ]);

        Sanctum::actingAs($this->staffUser); // Manager HR only has Branch A

        // Attempting to approve leave of employee in Branch B must return 403
        $response = $this->postJson("/api/owner/leaves/{$leaveB->id}/approve");
        $response->assertStatus(403);
        $response->assertJson([
            'status' => false,
            'message' => 'Anda tidak memiliki hak akses untuk karyawan ini.',
        ]);
    }

    public function test_payslips_permission_guards_employee_payrolls_endpoint()
    {
        Sanctum::actingAs($this->staffUser);

        // Staff does NOT have payslips permission initially
        $response = $this->getJson('/api/employee/payrolls');
        $response->assertStatus(403);
        $response->assertJson([
            'status' => false,
            'message' => 'Anda tidak memiliki izin melihat data untuk menu ini.',
        ]);

        // Grant payslips view permission
        $this->positionManager->update([
            'permissions' => array_merge($this->positionManager->permissions, [
                'payslips' => ['view' => true, 'create' => false, 'edit' => false, 'delete' => false],
            ]),
        ]);
        $this->staffUser->unsetRelation('employee');

        $response = $this->getJson('/api/employee/payrolls');
        $response->assertStatus(200);
    }

    public function test_feedbacks_permission_guards_employee_and_owner_endpoints()
    {
        Sanctum::actingAs($this->staffUser);

        // Staff does NOT have feedbacks permission initially
        $response = $this->postJson('/api/employee/feedbacks', [
            'type' => 'saran',
            'title' => 'Ruang Istirahat',
            'content' => 'Mohon tambahkan dispenser air di lantai 2.',
        ]);
        $response->assertStatus(403);
        $response->assertJson([
            'status' => false,
            'message' => 'Anda tidak memiliki izin menambah data untuk menu ini.',
        ]);

        // Owner feedbacks endpoint is also forbidden for staff
        $response = $this->getJson('/api/owner/feedbacks');
        $response->assertStatus(403);

        // Grant feedbacks permission
        $this->positionManager->update([
            'permissions' => array_merge($this->positionManager->permissions, [
                'feedbacks' => ['view' => true, 'create' => true, 'edit' => false, 'delete' => false],
            ]),
        ]);
        $this->staffUser->unsetRelation('employee');

        // Now employee can create feedback
        $response = $this->postJson('/api/employee/feedbacks', [
            'target' => 'company',
            'criticism' => 'AC di lantai 2 kurang dingin.',
            'suggestion' => 'Mohon segera diservis atau dibersihkan.',
        ]);
        $response->assertStatus(201);
    }

    public function test_agendas_permission_guards_employee_and_owner_endpoints()
    {
        Sanctum::actingAs($this->staffUser);

        // Staff without agendas view cannot access /api/employee/agendas
        $response = $this->getJson('/api/employee/agendas');
        $response->assertStatus(403);

        // Grant agendas view & create
        $this->positionManager->update([
            'permissions' => array_merge($this->positionManager->permissions, [
                'agendas' => ['view' => true, 'create' => true, 'edit' => false, 'delete' => false],
            ]),
        ]);
        $this->staffUser->unsetRelation('employee');

        // Now employee can access agendas
        $response = $this->getJson('/api/employee/agendas');
        $response->assertStatus(200);

        // Employee can create an agenda
        $response = $this->postJson('/api/employee/agendas', [
            'title' => 'Meeting Klien A',
            'date' => now()->toDateString(),
            'start_time' => '09:00',
            'end_time' => '10:00',
            'notes' => 'Diskusi proposal',
        ]);
        $response->assertStatus(201);
    }

    public function test_payroll_api_exposes_half_day_deduction_breakdown()
    {
        $this->positionManager->update([
            'permissions' => array_merge($this->positionManager->permissions, [
                'payslips' => ['view' => true, 'create' => false, 'edit' => false, 'delete' => false],
            ]),
        ]);
        $this->staffUser->unsetRelation('employee');

        $payroll = Payroll::create([
            'company_id' => $this->company->id,
            'code' => 'PAY-HALF-001',
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-07',
            'status' => 'paid',
            'total_employees' => 1,
            'total_amount' => 875000,
        ]);

        $payrollItem = PayrollItem::create([
            'payroll_id' => $payroll->id,
            'employee_id' => $this->staffEmp->id,
            'basic_salary' => 1000000,
            'half_day_count' => 1,
            'half_day_deduction_amount' => 125000,
            'total_earnings' => 1000000,
            'total_deductions' => 125000,
            'net_salary' => 875000,
        ]);

        // 1. Owner batch list & bulk download + detail slip API
        Sanctum::actingAs($this->ownerUser);
        $listResponse = $this->getJson('/api/owner/payrolls');
        $listResponse->assertStatus(200);
        $this->assertStringEndsWith(
            "/api/owner/payrolls/{$payroll->id}/download",
            (string) $listResponse->json('data.0.download_url')
        );

        $bulkPdfResponse = $this->get("/api/owner/payrolls/{$payroll->id}/download");
        $bulkPdfResponse->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $bulkPdfResponse->headers->get('Content-Type'));

        $ownerResponse = $this->getJson("/api/owner/payrolls/{$payroll->id}/items/{$payrollItem->id}");
        $ownerResponse->assertStatus(200)
            ->assertJsonPath('data.deductions.half_day_count', 1)
            ->assertJsonPath('data.deductions.half_day_deduction_amount', 125000);

        // 2. Employee payslips API
        Sanctum::actingAs($this->staffUser);
        $empResponse = $this->getJson('/api/employee/payrolls');
        $empResponse->assertStatus(200)
            ->assertJsonPath('data.0.deductions.half_day_count', 1)
            ->assertJsonPath('data.0.deductions.half_day_deduction_amount', 125000);
    }

    public function test_owner_loan_settle_all_and_cancel_endpoints_and_permissions()
    {
        $loanToSettle = Loan::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->staffEmp->id,
            'date' => '2026-12-01',
            'amount' => 300000,
            'tenor' => 3,
            'description' => 'Pinjaman A',
            'status' => 'approved',
        ]);
        $loanToSettle->generateInstallments();
        $firstInst = $loanToSettle->installments()->orderBy('due_date')->first();
        $firstInst->update(['status' => 'paid']);

        $loanToCancel = Loan::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->staffEmp->id,
            'date' => '2026-12-02',
            'amount' => 200000,
            'tenor' => 2,
            'description' => 'Pinjaman B',
            'status' => 'approved',
        ]);
        $loanToCancel->generateInstallments();

        // 1. Permission check: staff with loans.edit=false gets 403
        Sanctum::actingAs($this->staffUser);
        $this->postJson("/api/owner/loans/{$loanToSettle->id}/settle-all")->assertStatus(403);
        $this->postJson("/api/owner/loans/{$loanToCancel->id}/cancel")->assertStatus(403);

        // 2. Owner cannot cancel a loan that already has a paid installment
        Sanctum::actingAs($this->ownerUser);
        $this->postJson("/api/owner/loans/{$loanToSettle->id}/cancel")
            ->assertStatus(422)
            ->assertJsonPath('status', false);

        // 3. Owner settles all remaining installments (2 x 100k = 200k) -> returns status & message only
        $settleResponse = $this->postJson("/api/owner/loans/{$loanToSettle->id}/settle-all");
        $settleResponse->assertStatus(200)
            ->assertExactJson([
                'status' => true,
                'message' => 'Berhasil melunasi 2 sisa cicilan (Rp 200.000). Status pinjaman kini Lunas.',
            ]);
        $loanToSettle->refresh();
        $this->assertSame('paid', $loanToSettle->status);
        $this->assertSame(0, $loanToSettle->installments()->where('status', 'unpaid')->count());

        // 4. Manager with loans.edit=true (create=false) can cancel approved loan without paid installments (reason optional)
        $this->positionManager->update([
            'permissions' => array_merge($this->positionManager->permissions, [
                'loans' => ['view' => true, 'create' => false, 'edit' => true, 'delete' => false],
            ]),
        ]);
        $this->staffUser->unsetRelation('employee');

        Sanctum::actingAs($this->staffUser);
        $cancelResponse = $this->postJson("/api/owner/loans/{$loanToCancel->id}/cancel");
        $cancelResponse->assertStatus(200)
            ->assertExactJson([
                'status' => true,
                'message' => 'Pinjaman berhasil dibatalkan dan jadwal cicilan telah dibersihkan.',
            ]);
        $loanToCancel->refresh();
        $this->assertSame('cancelled', $loanToCancel->status);
        $this->assertSame(0, $loanToCancel->installments()->count());
    }
}
