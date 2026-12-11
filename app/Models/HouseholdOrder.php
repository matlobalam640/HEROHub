<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HouseholdOrder extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_AWAITING_PAYMENT = 'awaiting_payment';

    public const STATUS_PAID = 'paid';

    public const STATUS_CANCELLED = 'cancelled';

    public const PAYER_TYPE_INDIVIDUAL = 'individual';

    public const PAYER_TYPE_COMPANY = 'company';

    protected $fillable = [
        'reference',
        'status',
        'payer_first_name',
        'payer_last_name',
        'payer_email',
        'payer_phone',
        'payer_type',
        'payer_company_name',
        'company_id',
        'account_user_id',
        'payment_method',
        'payment_status',
        'payment_provider',
        'payment_reference',
        'payment_link_token',
        'payment_link_expires_at',
        'subtotal',
        'discount_amount',
        'tax_amount',
        'total_amount',
        'tax_exempt',
        'tax_exempt_set_at',
        'tax_exempt_set_by',
        'paid_at',
        'created_by',
        'notes',
    ];

    protected $casts = [
        'payment_link_expires_at' => 'datetime',
        'subtotal' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'tax_exempt' => 'boolean',
        'tax_exempt_set_at' => 'datetime',
        'paid_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(HouseholdOrderLine::class)->orderBy('sort_order')->orderBy('id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function accountUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payerFullName(): string
    {
        return trim($this->payer_first_name.' '.$this->payer_last_name);
    }

    public function isCompanyPayer(): bool
    {
        return $this->payer_type === self::PAYER_TYPE_COMPANY;
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function isAwaitingPayment(): bool
    {
        return $this->status === self::STATUS_AWAITING_PAYMENT && ! $this->paid_at;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID || $this->paid_at !== null;
    }

    /**
     * Staff may reopen the household builder for drafts and unpaid packages
     * that have not yet created memberships.
     */
    public function isStaffEditable(): bool
    {
        if ($this->isDraft()) {
            return true;
        }

        if (! $this->isAwaitingPayment()) {
            return false;
        }

        if ($this->relationLoaded('memberships')) {
            return $this->memberships->isEmpty();
        }

        return ! $this->memberships()->exists();
    }

    public function paymentLinkIsExpired(): bool
    {
        return $this->payment_link_expires_at !== null && $this->payment_link_expires_at->isPast();
    }

    /**
     * Absolute guest payment URL previously emailed (null if no token).
     */
    public function paymentUrl(): ?string
    {
        $token = trim((string) ($this->payment_link_token ?? ''));
        if ($token === '') {
            return null;
        }

        return route('household.pay.show', ['token' => $token], true);
    }
}
