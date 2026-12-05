<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_payroll_settings', function (Blueprint $table) {
            $table->boolean('is_half_day_enabled')->default(false)->after('late_penalty_target');
            $table->unsignedTinyInteger('half_day_threshold_percent')->default(50)->after('is_half_day_enabled');
            $table->enum('half_day_allowance_mode', ['half', 'zero', 'full'])->default('half')->after('half_day_threshold_percent');
        });

        Schema::table('payroll_items', function (Blueprint $table) {
            $table->unsignedInteger('half_day_count')->default(0)->after('alpha_penalty_amount');
            $table->unsignedBigInteger('half_day_deduction_amount')->default(0)->after('half_day_count');
        });
    }

    public function down(): void
    {
        Schema::table('company_payroll_settings', function (Blueprint $table) {
            $table->dropColumn([
                'is_half_day_enabled',
                'half_day_threshold_percent',
                'half_day_allowance_mode',
            ]);
        });

        Schema::table('payroll_items', function (Blueprint $table) {
            $table->dropColumn([
                'half_day_count',
                'half_day_deduction_amount',
            ]);
        });
    }
};
