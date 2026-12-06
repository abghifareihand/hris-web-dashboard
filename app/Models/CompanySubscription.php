<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanySubscription extends Model
{
    public const STATUS_TRIAL = 'trial';
    public const STATUS_ACTIVE = 'active';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_FREE = 'free';

    protected $fillable = [
        'company_id',
        'plan_id',
        'status',
        'trial_used',
        'extra_employees',
        'subscription_months',
        'starts_at',
        'ends_at',
        'downgraded_at',
    ];

    protected $casts = [
        'trial_used' => 'boolean',
        'extra_employees' => 'integer',
        'subscription_months' => 'integer',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'downgraded_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    /**
     * Resolve effective status factoring in expiry timestamp.
     */
    public function getEffectiveStatusAttribute(): string
    {
        if (in_array($this->status, [self::STATUS_TRIAL, self::STATUS_ACTIVE], true)) {
            if ($this->ends_at && $this->ends_at->isPast()) {
                return self::STATUS_EXPIRED;
            }
        }

        return $this->status;
    }

    public function hasActivePaidOrTrial(): bool
    {
        return in_array($this->effective_status, [self::STATUS_TRIAL, self::STATUS_ACTIVE], true);
    }

    public function isExpired(): bool
    {
        return $this->effective_status === self::STATUS_EXPIRED;
    }

    public function isFree(): bool
    {
        return $this->effective_status === self::STATUS_FREE;
    }
}
