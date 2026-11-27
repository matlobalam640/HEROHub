<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyEmployeeDraft extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROVISIONED = 'provisioned';

    public const STATUS_CANCELLED = 'cancelled';

    public const PAYMENT_NEEDS_COLLECT = 'needs_collect';

    public const PAYMENT_ALREADY_PAID = 'already_paid';

    protected $fillable = [
        'company_id',
        'plan_id',
        'billing_interval',
        'first_name',
        'last_name',
        'email',
        'phone',
        'position',
        'duty_station',
        'date_of_birth',
        'arrival_date',
        'payment_decision',
        'invoice_reference',
        'payment_source',
        'status',
        'membership_id',
        'created_by_user_id',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'arrival_date' => 'date',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }
}
