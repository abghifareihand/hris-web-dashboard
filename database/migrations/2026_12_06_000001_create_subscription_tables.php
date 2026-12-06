<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('badge')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price')->default(0);
            $table->unsignedBigInteger('extra_employee_price')->default(0);
            $table->unsignedInteger('duration_days')->default(30);
            $table->unsignedInteger('max_employees')->nullable();
            $table->unsignedInteger('max_branches')->nullable();
            $table->unsignedInteger('max_divisions')->nullable();
            $table->unsignedInteger('max_positions')->nullable();
            $table->unsignedInteger('max_shifts')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_popular')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('company_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('status', 30)->default('trial')->index(); // trial, active, expired, free
            $table->boolean('trial_used')->default(true);
            $table->unsignedInteger('extra_employees')->default(0);
            $table->unsignedInteger('subscription_months')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->timestamp('downgraded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('subscription_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number')->unique();
            $table->string('external_id')->unique()->nullable();
            $table->string('xendit_invoice_id')->nullable()->index();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->nullable()->constrained('subscription_plans')->nullOnDelete();
            $table->string('type', 30)->default('subscription'); // trial, subscription, renewal, extra_quota
            $table->string('description');
            $table->string('plan_name');
            $table->unsignedInteger('months')->default(1);
            $table->unsignedInteger('extra_employees')->default(0);
            $table->unsignedInteger('extra_months')->default(1);
            $table->unsignedBigInteger('base_amount')->default(0);
            $table->unsignedBigInteger('extra_amount')->default(0);
            $table->unsignedBigInteger('subtotal')->default(0);
            $table->unsignedBigInteger('discount_amount')->default(0);
            $table->unsignedBigInteger('admin_fee')->default(0);
            $table->decimal('tax_percent', 5, 2)->default(0);
            $table->unsignedBigInteger('tax_amount')->default(0);
            $table->unsignedBigInteger('total_amount')->default(0);
            $table->string('status', 30)->default('pending')->index(); // pending, paid, expired, cancelled, failed
            $table->string('payment_method')->nullable();
            $table->string('payment_channel')->nullable();
            $table->text('checkout_url')->nullable();
            $table->string('app_version')->nullable();
            $table->timestamp('period_starts_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->json('webhook_payload')->nullable();
            $table->timestamps();
        });

        $now = now();

        DB::table('platform_settings')->insert([
            ['key' => 'support_email', 'value' => 'support@absensigaji.com', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'support_phone', 'value' => '+62 812-3456-7890', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'trial_days', 'value' => '30', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'payment_admin_fee', 'value' => '10000', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'payment_tax_percent', 'value' => '0', 'created_at' => $now, 'updated_at' => $now],
            ['key' => 'xendit_payment_methods_config', 'value' => json_encode(\App\Services\XenditService::defaultCategoriesConfig()), 'created_at' => $now, 'updated_at' => $now],
        ]);

        $freePlanId = DB::table('subscription_plans')->insertGetId([
            'slug' => 'free',
            'name' => 'Free',
            'badge' => 'Gratis Selamanya',
            'description' => 'Paket dasar dengan batas kuota untuk operasional absensi sederhana di aplikasi mobile.',
            'price' => 0,
            'extra_employee_price' => 0,
            'duration_days' => 0,
            'max_employees' => 5,
            'max_branches' => 1,
            'max_divisions' => 2,
            'max_positions' => 2,
            'max_shifts' => 1,
            'features' => json_encode([
                'Maksimal 5 Karyawan',
                '1 Cabang Perusahaan',
                '2 Divisi & 2 Jabatan',
                '1 Shift Kerja',
                'Absensi GPS & Foto Selfie',
                'Cuti, Lembur, Kasbon & Reimbursement',
                'Tampilan Maps Basic',
            ]),
            'is_popular' => false,
            'is_active' => true,
            'sort_order' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $premiumPlanId = DB::table('subscription_plans')->insertGetId([
            'slug' => 'premium',
            'name' => 'Premium',
            'badge' => 'Paling Populer',
            'description' => 'Paket lengkap untuk perusahaan: akses penuh Web Dashboard, Payroll otomatis, PPh 21, BPJS, dan cabang tanpa batas.',
            'price' => 30000,
            'extra_employee_price' => 2000,
            'duration_days' => 30,
            'max_employees' => 30,
            'max_branches' => null,
            'max_divisions' => null,
            'max_positions' => null,
            'max_shifts' => null,
            'features' => json_encode([
                '30 Karyawan (Extra @Rp 2.000/akun)',
                'Unlimited Cabang Perusahaan',
                'Unlimited Divisi, Jabatan & Shift Kerja',
                'Akses Penuh Web Dashboard (Owner & Karyawan)',
                'Penggajian Karyawan, PPh 21 TER, BPJS & THR',
                'Pengumuman Perusahaan',
                'Radius Lokasi Absensi & Maps Terupdate',
            ]),
            'is_popular' => true,
            'is_active' => true,
            'sort_order' => 2,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Backfill active 30-day trial for any existing companies
        $companies = DB::table('companies')->select('id', 'user_id')->get();
        foreach ($companies as $company) {
            DB::table('company_subscriptions')->insert([
                'company_id' => $company->id,
                'plan_id' => $premiumPlanId,
                'status' => 'trial',
                'trial_used' => true,
                'extra_employees' => 0,
                'subscription_months' => 0,
                'starts_at' => $now,
                'ends_at' => $now->copy()->addDays(30),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('subscription_transactions')->insert([
                'invoice_number' => 'INV000000' . str_pad((string) $company->id, 6, '0', STR_PAD_LEFT),
                'external_id' => 'TRIAL-' . $company->id . '-' . $now->format('YmdHis'),
                'company_id' => $company->id,
                'user_id' => $company->user_id,
                'plan_id' => $premiumPlanId,
                'type' => 'trial',
                'description' => 'Trial Premium',
                'plan_name' => 'Trial Premium',
                'months' => 1,
                'extra_employees' => 0,
                'extra_months' => 1,
                'base_amount' => 0,
                'extra_amount' => 0,
                'subtotal' => 0,
                'discount_amount' => 0,
                'admin_fee' => 0,
                'tax_percent' => 0,
                'tax_amount' => 0,
                'total_amount' => 0,
                'status' => 'paid',
                'payment_method' => 'TRIAL',
                'payment_channel' => 'TRIAL',
                'period_starts_at' => $now,
                'period_ends_at' => $now->copy()->addDays(30),
                'paid_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_transactions');
        Schema::dropIfExists('company_subscriptions');
        Schema::dropIfExists('subscription_plans');
        Schema::dropIfExists('platform_settings');
    }
};
