<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Division;
use App\Models\Employee;
use App\Models\Loan;
use App\Models\LoanInstallment;
use App\Models\Position;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LoanNotificationTest extends TestCase
{
    use RefreshDatabase;

    protected User $ownerUser;
    protected User $employeeUser;
    protected Company $company;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->ownerUser = User::factory()->create(['role' => 'owner']);
        $this->company = Company::create([
            'user_id' => $this->ownerUser->id,
            'name_company' => 'CV Media Test',
            'email' => 'owner@cvmedia.test',
            'phone' => '081234567890',
            'province' => 'Jawa Tengah',
            'city' => 'Kudus',
            'business_type' => 'Teknologi',
        ]);

        $branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Pusat',
            'code' => 'PST',
            'timezone' => 'WIB',
            'radius' => 100,
            'latitude' => -6.8,
            'longitude' => 110.8,
            'address' => 'Kudus',
        ]);

        $division = Division::create([
            'company_id' => $this->company->id,
            'name' => 'Operasional',
        ]);

        $position = Position::create([
            'company_id' => $this->company->id,
            'name' => 'Staff',
            'permissions' => Position::defaultPermissions(),
        ]);

        $this->employeeUser = User::factory()->create([
            'role' => 'employee',
            'name' => 'Budi Karyawan',
        ]);

        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'company_id' => $this->company->id,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'position_id' => $position->id,
            'name' => 'Budi Karyawan',
            'email' => $this->employeeUser->email,
            'payroll_cycle' => 'monthly',
            'basic_salary' => 3000000,
        ]);
    }

    protected function createLoanWithInstallments(string $status = 'approved', int $installmentsCount = 2): Loan
    {
        $loan = Loan::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'date' => now()->format('Y-m-d'),
            'amount' => 1000000,
            'tenor' => $installmentsCount,
            'description' => 'Pinjaman kebutuhan mendadak',
            'status' => $status,
        ]);

        if ($status === 'approved') {
            $perInstallment = (int) (1000000 / max(1, $installmentsCount));
            for ($i = 1; $i <= $installmentsCount; $i++) {
                LoanInstallment::create([
                    'loan_id' => $loan->id,
                    'due_date' => now()->addMonths($i)->format('Y-m-d'),
                    'amount' => $perInstallment,
                    'status' => 'unpaid',
                ]);
            }
        }

        return $loan;
    }

    public function test_web_owner_settle_all_notifies_owner_and_employee(): void
    {
        $loan = $this->createLoanWithInstallments('approved', 2);

        $this->actingAs($this->ownerUser)
            ->patch(route('owner.finance.loans.settle', $loan->id))
            ->assertRedirect();

        $this->assertEquals('paid', $loan->fresh()->status);

        $ownerNotif = $this->ownerUser->notifications()->latest()->first();
        $this->assertNotNull($ownerNotif);
        $this->assertEquals('Pelunasan Pinjaman', $ownerNotif->data['title']);
        $this->assertStringContainsString('Budi Karyawan', $ownerNotif->data['message']);
        $this->assertEquals(route('owner.finance.loans.show', $loan->id), $ownerNotif->data['link']);

        $empNotif = $this->employeeUser->notifications()->latest()->first();
        $this->assertNotNull($empNotif);
        $this->assertEquals('Pinjaman Lunas', $empNotif->data['title']);

        // Confirm it also appears on Owner header notification poll endpoint
        $this->actingAs($this->ownerUser)
            ->getJson(route('owner.notifications.poll'))
            ->assertOk()
            ->assertJsonPath('unreadNotificationsCount', 1)
            ->assertJsonPath('recentNotifications.0.title', 'Pelunasan Pinjaman');
    }

    public function test_api_owner_settle_all_notifies_owner_and_employee(): void
    {
        $loan = $this->createLoanWithInstallments('approved', 2);

        Sanctum::actingAs($this->ownerUser);
        $this->postJson("/api/owner/loans/{$loan->id}/settle-all")
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->assertEquals('paid', $loan->fresh()->status);
        $this->assertEquals('Pelunasan Pinjaman', $this->ownerUser->notifications()->latest()->first()?->data['title']);
        $this->assertEquals('Pinjaman Lunas', $this->employeeUser->notifications()->latest()->first()?->data['title']);
    }

    public function test_web_owner_cancel_notifies_owner_and_employee(): void
    {
        $loan = $this->createLoanWithInstallments('approved', 2);

        $this->actingAs($this->ownerUser)
            ->patch(route('owner.finance.loans.cancel', $loan->id), [
                'reason' => 'Batal diambil karyawan',
            ])
            ->assertRedirect();

        $this->assertEquals('cancelled', $loan->fresh()->status);

        $ownerNotif = $this->ownerUser->notifications()->latest()->first();
        $this->assertNotNull($ownerNotif);
        $this->assertEquals('Pembatalan Pinjaman', $ownerNotif->data['title']);
        $this->assertStringContainsString('Batal diambil karyawan', $ownerNotif->data['message']);

        $empNotif = $this->employeeUser->notifications()->latest()->first();
        $this->assertNotNull($empNotif);
        $this->assertEquals('Pinjaman Dibatalkan', $empNotif->data['title']);
    }

    public function test_api_employee_cancel_pending_loan_notifies_owner(): void
    {
        $loan = $this->createLoanWithInstallments('pending', 1);

        Sanctum::actingAs($this->employeeUser);
        $this->postJson("/api/employee/loans/{$loan->id}/cancel")
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->assertEquals('cancelled', $loan->fresh()->status);

        $ownerNotif = $this->ownerUser->notifications()->latest()->first();
        $this->assertNotNull($ownerNotif);
        $this->assertEquals('Pembatalan Pinjaman', $ownerNotif->data['title']);
        $this->assertStringContainsString('membatalkan pengajuan pinjaman', $ownerNotif->data['message']);
        $this->assertEquals(0, $this->employeeUser->notifications()->count());
    }

    public function test_final_installment_paid_via_update_installment_notifies_owner_of_settlement(): void
    {
        $loan = $this->createLoanWithInstallments('approved', 1);
        $installment = $loan->installments()->firstOrFail();

        $this->actingAs($this->ownerUser)
            ->patch(route('owner.finance.loans.update-installment', [$loan->id, $installment->id]))
            ->assertRedirect();

        $this->assertEquals('paid', $loan->fresh()->status);

        $ownerNotif = $this->ownerUser->notifications()->latest()->first();
        $this->assertNotNull($ownerNotif);
        $this->assertEquals('Pelunasan Pinjaman', $ownerNotif->data['title']);
    }
}
