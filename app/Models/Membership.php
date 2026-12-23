<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Membership extends Model
{
    use HasFactory;

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_PENDING_ENROLLMENT = 'pending_enrollment';

    public const STATUS_PENDING_ACTIVATION = 'pending_activation';

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'membership_number',
        'plan_id',
        'account_user_id',
        'company_id',
        'partner_id',
        'household_order_id',
        'coverage_starts_on',
        'coverage_ends_on',
        'auto_renew',
        'status',
        'paid_at',
        'enrollment_submitted_at',
        'activation_scheduled_at',
        'activated_at',
        'enrollment_reminder_sent_at',
        'enrollment_reminder_count',
        'activation_email_sent_at',
        // tax_exempt* is admin-only — set via forceFill, never mass-assigned from customer forms
        'billing_provider',
        'billing_customer_id',
        'billing_subscription_id',
        'billing_subscription_created_at',
        'billing_next_billing_at',
        'billing_last_billing_at',
        'billing_auto_collect',
        'enrollment_payment_method',
        'payment_base_amount',
        'payment_discount_amount',
        'payment_tax_amount',
        'payment_total_amount',
        'payment_billing_interval',
        'payment_link_token',
        'payment_link_expires_at',
    ];

    protected $casts = [
        'coverage_starts_on' => 'date',
        'coverage_ends_on' => 'date',
        'auto_renew' => 'boolean',
        'tax_exempt' => 'boolean',
        'tax_exempt_set_at' => 'datetime',
        'billing_subscription_created_at' => 'datetime',
        'billing_next_billing_at' => 'date',
        'billing_last_billing_at' => 'date',
        'billing_auto_collect' => 'boolean',
        'payment_base_amount' => 'decimal:2',
        'payment_discount_amount' => 'decimal:2',
        'payment_tax_amount' => 'decimal:2',
        'payment_total_amount' => 'decimal:2',
        'payment_link_expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'enrollment_submitted_at' => 'datetime',
        'activation_scheduled_at' => 'datetime',
        'activated_at' => 'datetime',
        'enrollment_reminder_sent_at' => 'datetime',
        'activation_email_sent_at' => 'datetime',
    ];

    public function isBenefitEligible(): bool
    {
        return app(\App\Services\MembershipLifecycleService::class)->isBenefitEligible($this);
    }

    public function statusLabel(): string
    {
        return app(\App\Services\MembershipLifecycleService::class)->statusLabel((string) $this->status);
    }

    public function enrollmentFormStatus(): string
    {
        if ($this->enrollment_submitted_at) {
            return 'Submitted';
        }

        $hasDraft = $this->relationLoaded('coverageProfile')
            ? $this->coverageProfile !== null
            : $this->coverageProfile()->exists();

        return $hasDraft ? 'Draft' : 'Not started';
    }

    public function canCancelSubscription(): bool
    {
        if (in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_EXPIRED], true)) {
            return false;
        }

        return (bool) $this->auto_renew || filled($this->billing_subscription_id);
    }

    public function canCancelMembership(): bool
    {
        return ! in_array($this->status, [self::STATUS_CANCELLED, self::STATUS_EXPIRED], true);
    }

    public function planIsEditable(): bool
    {
        return ! in_array($this->status, [
            self::STATUS_ACTIVE,
            self::STATUS_CANCELLED,
            self::STATUS_EXPIRED,
        ], true);
    }

    protected function membershipNumber(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value) => is_string($value) && $value !== '' ? strtoupper($value) : $value,
        );
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function accountUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'account_user_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function householdOrder(): BelongsTo
    {
        return $this->belongsTo(HouseholdOrder::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function primaryMember(): HasOne
    {
        return $this->hasOne(Member::class)->where('is_primary', true);
    }

    public function dependents(): HasMany
    {
        return $this->hasMany(MemberDependent::class);
    }

    public function coverageProfile(): HasOne
    {
        return $this->hasOne(MembershipCoverageProfile::class);
    }

    public function enrollmentInvitations(): HasMany
    {
        return $this->hasMany(MembershipEnrollmentInvitation::class);
    }

    public function isAwaitingEmailPayment(): bool
    {
        return $this->enrollment_payment_method === 'email_link'
            && $this->paid_at === null
            && filled($this->payment_link_token);
    }

    public function paymentLinkIsExpired(): bool
    {
        return $this->payment_link_expires_at !== null && $this->payment_link_expires_at->isPast();
    }

    /**
     * Absolute guest walk-in payment URL previously emailed (null if no token).
     */
    public function paymentUrl(): ?string
    {
        $token = trim((string) ($this->payment_link_token ?? ''));
        if ($token === '') {
            return null;
        }

        return route('walk-in.pay.show', ['token' => $token], true);
    }
}
