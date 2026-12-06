<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionTransaction extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PAID = 'paid';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_CANCELLED = 'cancelled';
    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'invoice_number',
        'external_id',
        'xendit_invoice_id',
        'company_id',
        'user_id',
        'plan_id',
        'type',
        'description',
        'plan_name',
        'months',
        'extra_employees',
        'extra_months',
        'base_amount',
        'extra_amount',
        'subtotal',
        'discount_amount',
        'admin_fee',
        'tax_percent',
        'tax_amount',
        'total_amount',
        'status',
        'payment_method',
        'payment_channel',
        'checkout_url',
        'app_version',
        'period_starts_at',
        'period_ends_at',
        'expires_at',
        'paid_at',
        'cancelled_at',
        'webhook_payload',
    ];

    protected $casts = [
        'months' => 'integer',
        'extra_employees' => 'integer',
        'extra_months' => 'integer',
        'base_amount' => 'integer',
        'extra_amount' => 'integer',
        'subtotal' => 'integer',
        'discount_amount' => 'integer',
        'admin_fee' => 'integer',
        'tax_percent' => 'float',
        'tax_amount' => 'integer',
        'total_amount' => 'integer',
        'period_starts_at' => 'datetime',
        'period_ends_at' => 'datetime',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'cancelled_at' => 'datetime',
        'webhook_payload' => 'array',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }
}
