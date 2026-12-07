<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Division;
use App\Models\Employee;
use App\Models\PlatformSetting;
use App\Models\Position;
use App\Models\Shift;
use App\Models\SubscriptionPlan;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Services\XenditService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Mockery;
use Tests\TestCase;

class SubscriptionPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;
    protected User $ownerUser;
    protected User $employeeUser;
    protected Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.xendit.secret_key' => 'xnd_development_test_secret',
            'services.xendit.callback_token' => 'test_callback_token_123',
        ]);

        $this->ownerUser = User::factory()->create([
            'role' => 'owner',
            'password' => Hash::make('password123'),
        ]);

        $this->company = Company::create([
            'user_id' => $this->ownerUser->id,
            'name_company' => 'PT Xendit Test',
            'email' => 'ptxendit@example.com',
            'phone' => '08123456789',
            'province' => 'DKI Jakarta',
            'city' => 'Jakarta Selatan',
            'business_type' => 'Teknologi',
        ]);

        $branch = Branch::create([
            'company_id' => $this->company->id,
            'name' => 'Pusat',
            'code' => 'PST',
            'timezone' => 'WIB',
            'radius' => 100,
            'latitude' => -6.2,
            'longitude' => 106.8,
            'address' => 'Jakarta',
        ]);

        $division = Division::create([
            'company_id' => $this->company->id,
            'name' => 'Operasional',
        ]);

        $position = Position::create([
            'company_id' => $this->company->id,
            'name' => 'Staff Operasional',
            'permissions' => Position::defaultPermissions(),
        ]);

        $this->employeeUser = User::factory()->create([
            'role' => 'employee',
            'password' => Hash::make('password123'),
        ]);

        $this->employee = Employee::create([
            'user_id' => $this->employeeUser->id,
            'company_id' => $this->company->id,
            'name' => $this->employeeUser->name,
            'email' => $this->employeeUser->email,
            'branch_id' => $branch->id,
            'division_id' => $division->id,
            'position_id' => $position->id,
            'payroll_cycle' => 'monthly',
            'basic_salary' => 5000000,
        ]);
    }

    public function test_new_company_automatically_starts_with_30_day_trial_and_login_includes_subscription_summary(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => $this->ownerUser->email,
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('subscription.status', 'trial')
            ->assertJsonPath('subscription.is_paid_or_trial', true)
            ->assertJsonPath('subscription.pricing.base_price', 30000)
            ->assertJsonPath('subscription.pricing.extra_employee_price', 2000)
            ->assertJsonPath('subscription.pricing.admin_fee', 10000);

        $this->assertDatabaseHas('company_subscriptions', [
            'company_id' => $this->company->id,
            'status' => 'trial',
        ]);

        $this->assertDatabaseHas('subscription_transactions', [
            'company_id' => $this->company->id,
            'type' => 'trial',
            'status' => 'paid',
            'total_amount' => 0,
        ]);
    }

    public function test_owner_can_preview_create_pay_cancel_and_activate_subscription_via_xendit_webhook_idempotently(): void
    {
        PlatformSetting::setValue('payment_admin_fee', 10000);
        Sanctum::actingAs($this->ownerUser);

        // 1. Preview 1 month + 1 extra employee => 30k + 2k + 10k admin fee = 42k
        $previewRes = $this->postJson('/api/owner/subscription/preview', [
            'months' => 1,
            'extra_employees' => 1,
        ]);

        $previewRes->assertStatus(200)
            ->assertJsonPath('data.base_amount', 30000)
            ->assertJsonPath('data.extra_amount', 2000)
            ->assertJsonPath('data.subtotal', 32000)
            ->assertJsonPath('data.admin_fee', 10000)
            ->assertJsonPath('data.total_amount', 42000);

        // 2. Create draft invoice
        $draftRes = $this->postJson('/api/owner/subscription/invoices', [
            'months' => 1,
            'extra_employees' => 1,
            'app_version' => '1.2.5',
        ]);

        $draftRes->assertStatus(201)
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.total_amount', 42000)
            ->assertJsonPath('data.app_version', '1.2.5');

        $txId = $draftRes->json('data.id');
        $externalId = $draftRes->json('data.external_id');

        $utcExpiry = now()->utc()->addDay()->setTime(13, 42, 0);
        $expectedLocalExpiry = $utcExpiry->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i:s');

        // 3. Mock XenditService for pay endpoint
        $xenditMock = Mockery::mock(XenditService::class)->makePartial();
        $xenditMock->shouldReceive('createInvoice')
            ->once()
            ->withArgs(fn ($args) => $args['external_id'] === $externalId && (int) $args['amount'] === 42000)
            ->andReturn([
                'id' => 'xen_inv_12345',
                'external_id' => $externalId,
                'invoice_url' => 'https://checkout-staging.xendit.co/web/xen_inv_12345',
                'expiry_date' => $utcExpiry->format('Y-m-d\TH:i:s.000\Z'),
                'status' => 'PENDING',
            ]);
        $this->app->instance(XenditService::class, $xenditMock);

        $payRes = $this->postJson("/api/owner/subscription/invoices/{$txId}/pay");
        $payRes->assertStatus(200)
            ->assertJsonPath('data.checkout_url', 'https://checkout-staging.xendit.co/web/xen_inv_12345');

        $this->assertEquals(
            $expectedLocalExpiry,
            SubscriptionTransaction::findOrFail($txId)->expires_at->format('Y-m-d H:i:s')
        );

        // 4. Invalid webhook token rejected
        $this->postJson('/api/webhooks/xendit/invoice', [
            'external_id' => $externalId,
            'status' => 'PAID',
        ], [
            'x-callback-token' => 'wrong_token',
        ])->assertStatus(401);

        // 5. Valid webhook activates Premium + 1 extra employee (31 max quota) and converts UTC paid_at to Asia/Jakarta
        $utcPaidAt = now()->utc()->setTime(13, 42, 0);
        $expectedLocalPaidAt = $utcPaidAt->copy()->timezone(config('app.timezone'))->format('Y-m-d H:i:s');

        $webhookPayload = [
            'id' => 'xen_inv_12345',
            'external_id' => $externalId,
            'status' => 'PAID',
            'amount' => 42000,
            'paid_amount' => 42000,
            'payment_method' => 'QRIS',
            'payment_channel' => 'QRIS',
            'paid_at' => $utcPaidAt->format('Y-m-d\TH:i:s.000\Z'),
        ];

        $this->postJson('/api/webhooks/xendit/invoice', $webhookPayload, [
            'x-callback-token' => 'test_callback_token_123',
        ])->assertStatus(200)
            ->assertJsonPath('data.status', 'paid');

        $this->assertEquals(
            $expectedLocalPaidAt,
            SubscriptionTransaction::findOrFail($txId)->paid_at->format('Y-m-d H:i:s')
        );

        $subscription = $this->company->subscription()->first()->fresh();
        $this->assertEquals('active', $subscription->status);
        $this->assertEquals(1, $subscription->extra_employees);
        $this->assertEquals(1, $subscription->subscription_months);
        $firstEndsAt = $subscription->ends_at->toIso8601String();

        // 6. Duplicate PAID webhook is idempotent (does not extend ends_at again)
        $this->postJson('/api/webhooks/xendit/invoice', $webhookPayload, [
            'x-callback-token' => 'test_callback_token_123',
        ])->assertStatus(200);

        $subscription->refresh();
        $this->assertEquals(1, $subscription->subscription_months);
        $this->assertEquals($firstEndsAt, $subscription->ends_at->toIso8601String());

        // 7. Also verify pending bill cancellation works
        $secondDraft = $this->postJson('/api/owner/subscription/invoices', [
            'months' => 2,
            'extra_employees' => 0,
        ])->assertStatus(201);

        $secondId = $secondDraft->json('data.id');
        $this->postJson("/api/owner/subscription/invoices/{$secondId}/cancel")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'cancelled');

        // Cancelled bills are hidden from Owner's mobile Riwayat Tagihan list
        $overviewAfterCancel = $this->getJson('/api/owner/subscription')->assertStatus(200);
        $txIdsAfterCancel = collect($overviewAfterCancel->json('data.transactions'))->pluck('id')->all();
        $this->assertNotContains($secondId, $txIdsAfterCancel);
    }

    public function test_expired_subscription_blocks_owner_and_employee_operational_apis_until_downgrade_free(): void
    {
        // Create 2 shifts while still in trial (exceeds Free limit of 1)
        Shift::create([
            'company_id' => $this->company->id,
            'name' => 'Pagi',
            'clock_in' => '08:00:00',
            'clock_out' => '16:00:00',
        ]);
        $nightShift = Shift::create([
            'company_id' => $this->company->id,
            'name' => 'Malam',
            'clock_in' => '17:00:00',
            'clock_out' => '00:00:00',
        ]);

        // Force expire subscription
        $this->company->subscription()->update([
            'status' => 'trial',
            'ends_at' => now()->subDay(),
        ]);

        // Employee blocked by expired state
        Sanctum::actingAs($this->employeeUser);
        $this->getJson('/api/employee/attendances')
            ->assertStatus(403)
            ->assertJsonPath('code', 'SUBSCRIPTION_EXPIRED');

        // Owner operational route blocked by expired state
        Sanctum::actingAs($this->ownerUser);
        $this->getJson('/api/owner/employees')
            ->assertStatus(403)
            ->assertJsonPath('code', 'SUBSCRIPTION_EXPIRED');

        // Owner can view downgrade preview
        $this->getJson('/api/owner/subscription/downgrade-preview')
            ->assertStatus(200)
            ->assertJsonPath('data.can_continue_free', false);

        // Owner fails downgrade while shifts count = 2
        $this->postJson('/api/owner/subscription/downgrade-free')
            ->assertStatus(422)
            ->assertJsonPath('code', 'FREE_QUOTA_EXCEEDED');

        // Delete excess shift via downgrade cleanup endpoint
        $this->deleteJson("/api/owner/subscription/downgrade-items/shifts/{$nightShift->id}")
            ->assertStatus(200);

        // Now downgrade succeeds
        $this->postJson('/api/owner/subscription/downgrade-free')
            ->assertStatus(200)
            ->assertJsonPath('data.summary.status', 'free');

        // Employee can now access basic operational APIs again
        Sanctum::actingAs($this->employeeUser);
        $this->getJson('/api/employee/attendances')->assertStatus(200);
    }

    public function test_free_mode_enforces_quotas_feature_locks_and_keeps_loans_reimbursements_open(): void
    {
        $freePlan = SubscriptionPlan::where('slug', 'free')->firstOrFail();
        $this->company->subscription()->update([
            'plan_id' => $freePlan->id,
            'status' => 'free',
        ]);

        Sanctum::actingAs($this->ownerUser);

        // Already has 1 branch -> creating 2nd branch hits QUOTA_EXCEEDED
        $this->postJson('/api/owner/branches', [
            'name' => 'Cabang Kedua',
            'code' => 'CB2',
            'timezone' => 'WIB',
            'radius' => 100,
            'latitude' => -6.2,
            'longitude' => 106.8,
            'address' => 'Bandung',
        ])->assertStatus(403)
            ->assertJsonPath('code', 'QUOTA_EXCEEDED')
            ->assertJsonPath('resource', 'branches');

        // Locked Premium features on Owner
        $this->getJson('/api/owner/payrolls')
            ->assertStatus(403)
            ->assertJsonPath('code', 'PREMIUM_REQUIRED')
            ->assertJsonPath('feature', 'payrolls');

        $this->getJson('/api/owner/announcements')
            ->assertStatus(403)
            ->assertJsonPath('code', 'PREMIUM_REQUIRED')
            ->assertJsonPath('feature', 'announcements');

        // Loans & Reimbursements remain open in Free mode
        $this->getJson('/api/owner/loans')->assertStatus(200);
        $this->getJson('/api/owner/reimbursements')->assertStatus(200);

        // Employee checks in Free mode
        Sanctum::actingAs($this->employeeUser);
        $this->getJson('/api/employee/payrolls')
            ->assertStatus(403)
            ->assertJsonPath('code', 'PREMIUM_REQUIRED');

        $this->getJson('/api/employee/thr')
            ->assertStatus(403)
            ->assertJsonPath('code', 'PREMIUM_REQUIRED');

        $this->getJson('/api/employee/announcements')
            ->assertStatus(403)
            ->assertJsonPath('code', 'PREMIUM_REQUIRED');

        $this->getJson('/api/employee/loans')->assertStatus(200);
        $this->getJson('/api/employee/reimbursements')->assertStatus(200);
    }

    public function test_web_dashboard_blocks_free_and_expired_companies_and_allows_trial_or_active(): void
    {
        // Trial allows Owner & Employee Web Dashboard access
        $this->actingAs($this->ownerUser)
            ->get('/dashboard')
            ->assertStatus(200);

        $this->actingAs($this->employeeUser)
            ->get('/dashboard')
            ->assertStatus(200);

        auth()->logout();

        // Free blocks web login & web access for both Owner and Employee
        $freePlan = SubscriptionPlan::where('slug', 'free')->firstOrFail();
        $this->company->subscription()->update([
            'plan_id' => $freePlan->id,
            'status' => 'free',
        ]);

        $loginRes = $this->post('/login', [
            'email' => $this->ownerUser->email,
            'password' => 'password123',
        ]);
        $loginRes->assertSessionHasErrors('email');
        $this->assertGuest();

        $empLoginRes = $this->post('/login', [
            'email' => $this->employeeUser->email,
            'password' => 'password123',
        ]);
        $empLoginRes->assertSessionHasErrors('email');
        $this->assertGuest();

        // Even an already-logged-in session gets logged out by web.subscription middleware
        $this->actingAs($this->ownerUser)
            ->get('/dashboard')
            ->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_super_admin_can_update_dynamic_admin_fee_and_plan_configuration(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $premiumPlan = SubscriptionPlan::where('slug', 'premium')->firstOrFail();

        $this->actingAs($admin)
            ->post('/admin/settings', [
                'support_email' => 'cs@absensigaji.com',
                'support_phone' => '08111111111',
                'trial_days' => 30,
                'payment_admin_fee' => 5000,
                'payment_tax_percent' => 11,
            ])
            ->assertSessionHas('success');

        $this->assertEquals(5000, PlatformSetting::getInt('payment_admin_fee'));
        $this->assertEquals('11', PlatformSetting::getValue('payment_tax_percent'));

        $this->actingAs($admin)
            ->put("/admin/plans/{$premiumPlan->id}", [
                'name' => 'Premium',
                'badge' => 'Terlaris',
                'description' => 'Updated desc',
                'price' => 35000,
                'extra_employee_price' => 2500,
                'max_employees' => 30,
                'max_branches' => null,
                'max_divisions' => null,
                'max_positions' => null,
                'max_shifts' => null,
                'is_active' => true,
            ])
            ->assertSessionHas('success');

        $this->assertEquals(35000, $premiumPlan->fresh()->price);
    }

    public function test_super_admin_can_create_xendit_test_invoice_and_simulate_payment(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $xenditMock = Mockery::mock(XenditService::class)->makePartial();
        $xenditMock->shouldReceive('createInvoice')
            ->once()
            ->andReturn([
                'id' => 'xen_admin_test_999',
                'external_id' => 'SUB-ADMIN-TEST',
                'invoice_url' => 'https://checkout-staging.xendit.co/web/xen_admin_test_999',
                'expiry_date' => now()->addDay()->toIso8601String(),
                'status' => 'PENDING',
            ]);
        $xenditMock->shouldReceive('getInvoice')
            ->once()
            ->with('xen_admin_test_999')
            ->andReturn([
                'id' => 'xen_admin_test_999',
                'status' => 'PENDING',
                'available_banks' => [['bank_code' => 'BCA']],
                'available_qr_codes' => [['qr_code_type' => 'QRIS']],
            ]);
        $this->app->instance(XenditService::class, $xenditMock);

        $this->actingAs($admin)
            ->get('/admin/payment-tester')
            ->assertStatus(200);

        $this->actingAs($admin)
            ->post('/admin/payment-tester/invoices', [
                'company_id' => $this->company->id,
                'months' => 1,
                'extra_employees' => 2,
            ])
            ->assertRedirect(route('admin.payment-tester.index'))
            ->assertSessionHas('xendit_preview');

        $tx = SubscriptionTransaction::where('company_id', $this->company->id)
            ->where('xendit_invoice_id', 'xen_admin_test_999')
            ->firstOrFail();

        $this->assertEquals(44000, $tx->total_amount);

        $this->actingAs($admin)
            ->post("/admin/payment-tester/invoices/{$tx->id}/simulate-paid")
            ->assertRedirect(route('admin.payment-tester.index'));

        $this->assertEquals('paid', $tx->fresh()->status);
        $this->assertEquals('active', $this->company->subscription()->first()->fresh()->status);
        $this->assertEquals(2, $this->company->subscription()->first()->fresh()->extra_employees);

        // Delete test invoice from tester
        $this->actingAs($admin)
            ->delete("/admin/payment-tester/invoices/{$tx->id}")
            ->assertRedirect(route('admin.payment-tester.index'));

        $this->assertDatabaseMissing('subscription_transactions', ['id' => $tx->id]);
    }

    public function test_super_admin_can_configure_payment_categories_and_channels_with_validation(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // Valid configuration: only Transfer Bank (BCA, MANDIRI) & QRIS active
        $this->actingAs($admin)
            ->post('/admin/settings', [
                'support_email' => 'cs@absensigaji.com',
                'support_phone' => '08111111111',
                'trial_days' => 30,
                'payment_admin_fee' => 10000,
                'payment_tax_percent' => 0,
                'payment_categories' => [
                    'bank_transfer' => ['enabled' => true, 'channels' => ['BCA', 'MANDIRI']],
                    'credit_card' => ['enabled' => false, 'channels' => ['CREDIT_CARD']],
                    'retail_outlet' => ['enabled' => false, 'channels' => ['ALFAMART']],
                    'ewallet' => ['enabled' => false, 'channels' => ['OVO']],
                    'qris' => ['enabled' => true, 'channels' => ['QRIS']],
                    'direct_debit' => ['enabled' => false, 'channels' => ['DD_BRI']],
                ],
            ])
            ->assertSessionHas('success');

        /** @var XenditService $xendit */
        $xendit = app(XenditService::class);
        $this->assertEquals(['BCA', 'MANDIRI', 'QRIS'], $xendit->getActivePaymentMethods());

        // Invalid: enabled category with empty channels must be rejected
        $this->actingAs($admin)
            ->post('/admin/settings', [
                'support_email' => 'cs@absensigaji.com',
                'support_phone' => '08111111111',
                'trial_days' => 30,
                'payment_admin_fee' => 10000,
                'payment_tax_percent' => 0,
                'payment_categories' => [
                    'bank_transfer' => ['enabled' => true, 'channels' => []],
                    'qris' => ['enabled' => true, 'channels' => ['QRIS']],
                ],
            ])
            ->assertSessionHasErrors('payment_categories.bank_transfer');

        // Invalid: all categories disabled (0 total active methods) must be rejected
        $this->actingAs($admin)
            ->post('/admin/settings', [
                'support_email' => 'cs@absensigaji.com',
                'support_phone' => '08111111111',
                'trial_days' => 30,
                'payment_admin_fee' => 10000,
                'payment_tax_percent' => 0,
                'payment_categories' => [
                    'bank_transfer' => ['enabled' => false, 'channels' => ['BCA']],
                    'credit_card' => ['enabled' => false, 'channels' => ['CREDIT_CARD']],
                    'retail_outlet' => ['enabled' => false, 'channels' => ['ALFAMART']],
                    'ewallet' => ['enabled' => false, 'channels' => ['OVO']],
                    'qris' => ['enabled' => false, 'channels' => ['QRIS']],
                    'direct_debit' => ['enabled' => false, 'channels' => ['DD_BRI']],
                ],
            ])
            ->assertSessionHasErrors('payment_categories');
    }

    public function test_webhook_rejects_underpaid_or_missing_amount_payload(): void
    {
        Sanctum::actingAs($this->ownerUser);

        $draftRes = $this->postJson('/api/owner/subscription/invoices', [
            'months' => 1,
            'extra_employees' => 1,
        ])->assertStatus(201);

        $txId = $draftRes->json('data.id');
        $externalId = $draftRes->json('data.external_id');

        // Missing amount/paid_amount rejected
        $this->postJson('/api/webhooks/xendit/invoice', [
            'id' => 'xen_missing_amt',
            'external_id' => $externalId,
            'status' => 'PAID',
        ], [
            'x-callback-token' => 'test_callback_token_123',
        ])->assertStatus(422);

        // Underpaid payload rejected
        $this->postJson('/api/webhooks/xendit/invoice', [
            'id' => 'xen_underpaid',
            'external_id' => $externalId,
            'status' => 'PAID',
            'amount' => 42000,
            'paid_amount' => 1000,
        ], [
            'x-callback-token' => 'test_callback_token_123',
        ])->assertStatus(422);

        $this->assertEquals('pending', SubscriptionTransaction::findOrFail($txId)->status);
        $this->assertEquals('trial', $this->company->subscription()->first()->fresh()->status);
    }

    public function test_extra_quota_invoice_cannot_be_paid_or_grant_free_days_after_expiry(): void
    {
        $premiumPlan = SubscriptionPlan::where('slug', 'premium')->firstOrFail();

        $this->company->subscription()->update([
            'plan_id' => $premiumPlan->id,
            'status' => 'active',
            'starts_at' => now()->subDays(25),
            'ends_at' => now()->addDays(5),
        ]);

        Sanctum::actingAs($this->ownerUser);

        $draftRes = $this->postJson('/api/owner/subscription/invoices', [
            'months' => 0,
            'extra_employees' => 2,
        ])->assertStatus(201);

        $txId = $draftRes->json('data.id');
        $externalId = $draftRes->json('data.external_id');
        $totalAmount = (int) $draftRes->json('data.total_amount');

        // Now subscription expires before the add-on invoice is paid
        $expiredEndsAt = now()->subHour();
        $this->company->subscription()->update([
            'ends_at' => $expiredEndsAt,
        ]);

        // Paying via API pay endpoint is blocked
        $this->postJson("/api/owner/subscription/invoices/{$txId}/pay")
            ->assertStatus(422);

        // Even if a previously created checkout link receives a PAID webhook after expiry, it must NOT grant 30 active days
        $this->postJson('/api/webhooks/xendit/invoice', [
            'id' => 'xen_stale_extra',
            'external_id' => $externalId,
            'status' => 'PAID',
            'amount' => $totalAmount,
            'paid_amount' => $totalAmount,
            'paid_at' => now()->toIso8601String(),
        ], [
            'x-callback-token' => 'test_callback_token_123',
        ])->assertStatus(200);

        $subscription = $this->company->subscription()->first()->fresh();
        $this->assertTrue($subscription->ends_at->isPast());
        $this->assertEquals('expired', $subscription->effective_status);
    }

    public function test_web_organization_creation_enforces_configured_plan_quotas(): void
    {
        $premiumPlan = SubscriptionPlan::where('slug', 'premium')->firstOrFail();
        $premiumPlan->update([
            'max_branches' => 1,
            'max_divisions' => 1,
            'max_positions' => 1,
            'max_shifts' => 1,
        ]);

        Shift::create([
            'company_id' => $this->company->id,
            'name' => 'Pagi',
            'clock_in' => '08:00:00',
            'clock_out' => '16:00:00',
        ]);

        $this->actingAs($this->ownerUser);

        $this->post(route('owner.management.company.branches.store'), [
            'name' => 'Cabang Kedua',
            'code' => 'CB2',
            'timezone' => 'WIB',
            'radius' => 100,
            'latitude' => -6.2,
            'longitude' => 106.8,
            'address' => 'Bandung',
        ])->assertSessionHas('error');

        $this->post(route('owner.management.company.divisions.store'), [
            'name' => 'Divisi Kedua',
        ])->assertSessionHas('error');

        $this->post(route('owner.management.company.positions.store'), [
            'name' => 'Jabatan Kedua',
        ])->assertSessionHas('error');

        $this->post(route('owner.management.schedules.shifts.store'), [
            'name' => 'Shift Kedua',
            'clock_in' => '16:00',
            'clock_out' => '23:00',
        ])->assertSessionHas('error');

        $this->assertEquals(1, Branch::where('company_id', $this->company->id)->count());
        $this->assertEquals(1, Division::where('company_id', $this->company->id)->count());
        $this->assertEquals(1, Position::where('company_id', $this->company->id)->count());
        $this->assertEquals(1, Shift::where('company_id', $this->company->id)->count());
    }
}
