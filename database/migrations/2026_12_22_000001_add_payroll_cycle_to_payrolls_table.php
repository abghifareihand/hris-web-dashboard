<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('payrolls', 'payroll_cycle')) {
            Schema::table('payrolls', function (Blueprint $table) {
                $table->enum('payroll_cycle', ['monthly', 'weekly', 'daily'])
                    ->nullable()
                    ->after('code');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('payrolls', 'payroll_cycle')) {
            Schema::table('payrolls', function (Blueprint $table) {
                $table->dropColumn('payroll_cycle');
            });
        }
    }
};
