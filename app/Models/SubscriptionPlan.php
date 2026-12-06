<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    protected $fillable = [
        'slug',
        'name',
        'badge',
        'description',
        'price',
        'extra_employee_price',
        'duration_days',
        'max_employees',
        'max_branches',
        'max_divisions',
        'max_positions',
        'max_shifts',
        'features',
        'is_popular',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'price' => 'integer',
        'extra_employee_price' => 'integer',
        'duration_days' => 'integer',
        'max_employees' => 'integer',
        'max_branches' => 'integer',
        'max_divisions' => 'integer',
        'max_positions' => 'integer',
        'max_shifts' => 'integer',
        'features' => 'array',
        'is_popular' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function subscriptions(): HasMany
    {
        return $this->hasMany(CompanySubscription::class, 'plan_id');
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(SubscriptionTransaction::class, 'plan_id');
    }
}
