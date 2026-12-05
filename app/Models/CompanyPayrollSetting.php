<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyPayrollSetting extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'default_payroll_cycle',
        'monthly_working_days',
        'weekly_working_days',
        'is_late_penalty_active',
        'late_penalty_target',
        'is_half_day_enabled',
        'half_day_threshold_percent',
        'half_day_allowance_mode',
        'notes',
    ];

    protected $casts = [
        'monthly_working_days' => 'integer',
        'weekly_working_days' => 'integer',
        'is_late_penalty_active' => 'boolean',
        'late_penalty_target' => 'string',
        'is_half_day_enabled' => 'boolean',
        'half_day_threshold_percent' => 'integer',
        'half_day_allowance_mode' => 'string',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
