<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Division;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PresenceToleranceTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;
    protected Division $division;
    protected Branch $branch;
    protected Shift $shift;
    protected Employee $employee;
    protected User $empUser;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $owner = User::factory()->create(['role' => 'owner']);
        $this->company = Company::create([
            'user_id' => $owner->id,
            'name_company' => 'PT Tolerance Test',
            'email' => 'owner@tolerance.test',
            'phone' => '081234567890',
            'province' => 'Jawa Tengah',
            'city' => 'Kudus',
            'business_type' => 'Teknologi',
        ]);

        AttendanceSetting::create([
            'company_id' => $this->company->id,
            'late_tolerance_minutes' => 15,
            'early_clock_in_minutes' => 60,
            'camera_mode' => 'both',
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
            'is_attendance_schedule' => true,
            'is_attendance_radius' => false,
        ]);

        $position = Position::create([
            'company_id' => $this->company->id,
            'name' => 'Staff',
            'permissions' => Position::defaultPermissions(),
        ]);

        $this->shift = Shift::create([
            'company_id' => $this->company->id,
            'name' => 'Normal',
            'clock_in' => '08:00:00',
            'clock_out' => '16:00:00',
        ]);

        $this->empUser = User::factory()->create(['role' => 'employee']);
        $this->employee = Employee::create([
            'user_id' => $this->empUser->id,
            'company_id' => $this->company->id,
            'branch_id' => $this->branch->id,
            'division_id' => $this->division->id,
            'position_id' => $position->id,
            'name' => $this->empUser->name,
            'email' => $this->empUser->email,
            'payroll_cycle' => 'weekly',
            'basic_salary' => 300000,
            'is_active' => true,
        ]);

        WorkSchedule::create([
            'company_id' => $this->company->id,
            'employee_id' => $this->employee->id,
            'shift_id' => $this->shift->id,
            'date' => '2026-12-22',
            'is_day_off' => false,
            'attendance_type' => 'none',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_clock_in_and_clock_out_within_tolerance_have_zero_violation(): void
    {
        Sanctum::actingAs($this->empUser);

        // Clock-in 10 mins after shift start (within 15m tolerance)
        Carbon::setTestNow(Carbon::parse('2026-12-22 08:10:00', 'Asia/Jakarta'));
        $this->postJson('/api/employee/presence', [
            'latitude' => -6.8,
            'longitude' => 110.8,
            'photo' => UploadedFile::fake()->image('in.jpg'),
        ])->assertOk();

        // Clock-out 10 mins before shift end (within 15m tolerance)
        Carbon::setTestNow(Carbon::parse('2026-12-22 15:50:00', 'Asia/Jakarta'));
        $this->postJson('/api/employee/presence', [
            'latitude' => -6.8,
            'longitude' => 110.8,
            'photo' => UploadedFile::fake()->image('out.jpg'),
        ])->assertOk();

        $att = Attendance::where('employee_id', $this->employee->id)->firstOrFail();
        $this->assertEquals(0, (int) $att->late_minutes);
        $this->assertEquals(0, (int) $att->early_leaving_minutes);
        $this->assertEquals(0, (int) $att->total_violation_minutes);
        $this->assertEquals('very_good', $att->attendance_status);
    }

    public function test_clock_out_beyond_tolerance_records_early_leaving_minutes(): void
    {
        Sanctum::actingAs($this->empUser);

        Carbon::setTestNow(Carbon::parse('2026-12-22 08:00:00', 'Asia/Jakarta'));
        $this->postJson('/api/employee/presence', [
            'latitude' => -6.8,
            'longitude' => 110.8,
            'photo' => UploadedFile::fake()->image('in.jpg'),
        ])->assertOk();

        // Clock-out 20 mins before shift end (exceeds 15m tolerance)
        Carbon::setTestNow(Carbon::parse('2026-12-22 15:40:00', 'Asia/Jakarta'));
        $this->postJson('/api/employee/presence', [
            'latitude' => -6.8,
            'longitude' => 110.8,
            'photo' => UploadedFile::fake()->image('out.jpg'),
        ])->assertOk();

        $att = Attendance::where('employee_id', $this->employee->id)->firstOrFail();
        $this->assertEquals(0, (int) $att->late_minutes);
        $this->assertEquals(20, (int) $att->early_leaving_minutes);
        $this->assertEquals(20, (int) $att->total_violation_minutes);
    }
}
