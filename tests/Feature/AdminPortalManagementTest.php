<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\SubscriptionTransaction;
use App\Models\User;
use App\Services\SubscriptionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AdminPortalManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_can_create_and_update_company_with_separate_company_email(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post('/admin/companies', [
                'name' => 'Budi Santoso',
                'email' => 'owner.budi@example.com',
                'password' => 'password123',
                'company_name' => 'PT Maju Jaya Tech',
                'company_email' => 'info@majujayatech.com',
                'phone' => '021-889900',
                'province' => 'DKI Jakarta',
                'city' => 'Kota Adm. Jakarta Selatan',
                'business_type' => 'Teknologi Informasi',
            ])
            ->assertRedirect(route('admin.companies.index'))
            ->assertSessionHas('success');

        $company = Company::where('email', 'info@majujayatech.com')->firstOrFail();
        $owner = User::where('email', 'owner.budi@example.com')->firstOrFail();

        $this->assertEquals($owner->id, $company->user_id);
        $this->assertEquals('Teknologi Informasi', $company->business_type);
        $this->assertEquals('Kota Adm. Jakarta Selatan', $company->city);

        $this->actingAs($admin)
            ->put("/admin/companies/{$company->id}", [
                'name' => 'Budi Santoso Updated',
                'email' => 'owner.budi2@example.com',
                'password' => '',
                'company_name' => 'PT Maju Jaya Tech',
                'company_email' => 'cs@majujayatech.com',
                'phone' => '021-889911',
                'province' => 'Jawa Barat',
                'city' => 'Kota Bandung',
                'business_type' => 'Konsultan & Jasa Profesional',
            ])
            ->assertRedirect(route('admin.companies.index'))
            ->assertSessionHas('success');

        $this->assertEquals('cs@majujayatech.com', $company->fresh()->email);
        $this->assertEquals('Kota Bandung', $company->fresh()->city);
        $this->assertEquals('owner.budi2@example.com', $owner->fresh()->email);
    }

    public function test_super_admin_can_update_profile_and_password(): void
    {
        $admin = User::factory()->create([
            'role' => 'admin',
            'password' => Hash::make('oldpassword123'),
        ]);

        $this->actingAs($admin)
            ->get('/admin/profile/edit')
            ->assertOk();

        $this->actingAs($admin)
            ->post('/admin/profile', [
                'name' => 'Admin Baru',
                'email' => 'superadmin.baru@example.com',
            ])
            ->assertRedirect(route('admin.profile.edit'))
            ->assertSessionHas('success');

        $this->assertEquals('Admin Baru', $admin->fresh()->name);
        $this->assertEquals('superadmin.baru@example.com', $admin->fresh()->email);

        $this->actingAs($admin)
            ->get('/admin/profile/password')
            ->assertOk();

        $this->actingAs($admin)
            ->put('/admin/profile/password', [
                'current_password' => 'oldpassword123',
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])
            ->assertRedirect(route('admin.profile.password'))
            ->assertSessionHas('success');

        $this->assertTrue(Hash::check('newpassword123', $admin->fresh()->password));
    }

    public function test_super_admin_can_view_transactions_and_sync_xendit(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['role' => 'owner']);
        $company = Company::create([
            'user_id' => $owner->id,
            'name_company' => 'PT Sync Xendit',
            'email' => 'sync@xendit.test',
            'phone' => '021-555000',
            'province' => 'DKI Jakarta',
            'city' => 'Kota Adm. Jakarta Selatan',
            'business_type' => 'Teknologi Informasi',
        ]);

        /** @var SubscriptionService $subService */
        $subService = app(SubscriptionService::class);
        $tx1 = $subService->createDraftTransaction($company, $owner, 1, 0, 'tester');
        $tx1->update(['xendit_invoice_id' => 'inv_redirect_sync_1']);

        $this->actingAs($admin)
            ->get('/admin/transactions')
            ->assertOk();

        $this->actingAs($admin)
            ->get("/admin/transactions/{$tx1->id}")
            ->assertOk();

        $this->mock(\App\Services\XenditService::class, function ($mock) use ($tx1) {
            $mock->shouldReceive('getInvoice')
                ->with('inv_redirect_sync_1')
                ->once()
                ->andReturn([
                    'id' => 'inv_redirect_sync_1',
                    'external_id' => $tx1->external_id,
                    'status' => 'PAID',
                    'amount' => $tx1->total_amount,
                    'paid_amount' => $tx1->total_amount,
                    'payment_method' => 'EWALLET',
                    'payment_channel' => 'OVO',
                    'paid_at' => now()->toIso8601String(),
                ]);
        });

        $this->get('/payments/status?status=success&external_id=' . $tx1->external_id)
            ->assertOk();

        $this->assertEquals('paid', $tx1->fresh()->status);
        $this->assertEquals('EWALLET', $tx1->fresh()->payment_method);
        $this->assertEquals('active', $subService->getSummary($company->fresh())['status']);

        // Also test Admin Transaction 1-click sync route
        $tx2 = $subService->createDraftTransaction($company->fresh(), $owner, 2, 0, 'tester');
        $tx2->update(['xendit_invoice_id' => 'inv_admin_sync_2']);

        $this->mock(\App\Services\XenditService::class, function ($mock) use ($tx2) {
            $mock->shouldReceive('getInvoice')
                ->with('inv_admin_sync_2')
                ->once()
                ->andReturn([
                    'id' => 'inv_admin_sync_2',
                    'external_id' => $tx2->external_id,
                    'status' => 'PAID',
                    'amount' => $tx2->total_amount,
                    'paid_amount' => $tx2->total_amount,
                    'payment_method' => 'BANK_TRANSFER',
                    'payment_channel' => 'BCA',
                    'paid_at' => now()->toIso8601String(),
                ]);
        });

        $this->actingAs($admin)
            ->post("/admin/transactions/{$tx2->id}/sync")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertEquals('paid', $tx2->fresh()->status);
        $this->assertEquals('BCA', $tx2->fresh()->payment_channel);
    }
}
