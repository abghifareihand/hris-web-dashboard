<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_payroll_settings', function (Blueprint $table) {
            $table->string('late_penalty_target', 50)->default('salary_deduction')->change();
        });
    }

    public function down(): void
    {
        Schema::table('company_payroll_settings', function (Blueprint $table) {
            $table->string('late_penalty_target', 50)->default('daily_allowance')->change();
        });
    }
};
