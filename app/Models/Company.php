<?php

namespace App\Models;

use App\Services\BusinessEnrollmentService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'billing_email',
        // tax_exempt* is admin-only — set via forceFill, never mass-assigned from business portal forms
        'billing_contact_first_name',
        'billing_contact_last_name',
        'billing_phone',
        'phone',
        'country',
        'billing_state',
        'city',
        'address_line1',
        'address_line2',
        'postal_code',
        'owner_user_id',
        'partner_id',
        'partner_assigned_at',
        'enrollment_status',
        'activated_at',
        'seat_limit',
        'billing_provider',
        'billing_subscription_id',
        'billing_card_last4',
        'billing_card_exp',
        'billing_card_brand',
        'billing_card_updated_at',
        'subscribed_interval',
        'invited_at',
        'default_plan_id',
        'billing_per_employee_override',
        'cart_discount_amount',
        'billing_cached_active_employees',
        'billing_cached_monthly_total',
        'billing_calculated_at',
    ];

    protected $casts = [
        'billing_per_employee_override' => 'decimal:2',
        'cart_discount_amount' => 'decimal:2',
        'billing_cached_monthly_total' => 'decimal:2',
        'billing_calculated_at' => 'datetime',
        'billing_card_updated_at' => 'datetime',
        'activated_at' => 'datetime',
        'invited_at' => 'datetime',
        'partner_assigned_at' => 'datetime',
        'seat_limit' => 'integer',
        'tax_exempt' => 'boolean',
        'tax_exempt_set_at' => 'datetime',
    ];

    public function hasCardOnFile(): bool
    {
        return filled($this->billing_card_last4);
    }

    public function ownerUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function taxExemptSetBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tax_exempt_set_by');
    }

    public function defaultPlan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'default_plan_id');
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function employeeDrafts(): HasMany
    {
        return $this->hasMany(CompanyEmployeeDraft::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(CompanyPayment::class);
    }

    public function planSeats(): HasMany
    {
        return $this->hasMany(CompanyPlanSeat::class);
    }

    public function pendingEmployeeDrafts(): HasMany
    {
        return $this->employeeDrafts()->where('status', CompanyEmployeeDraft::STATUS_PENDING);
    }

    public function enrollmentProfile(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CompanyEnrollmentProfile::class);
    }

    public function isPendingPayment(): bool
    {
        return ($this->enrollment_status ?? BusinessEnrollmentService::STATUS_ACTIVE)
            === BusinessEnrollmentService::STATUS_PENDING_PAYMENT;
    }

    public function isEnrollmentActive(): bool
    {
        return ($this->enrollment_status ?? BusinessEnrollmentService::STATUS_ACTIVE)
            === BusinessEnrollmentService::STATUS_ACTIVE;
    }

    public function remainingSeats(): ?int
    {
        if ($this->seat_limit === null) {
            return null;
        }

        $used = $this->memberships()
            ->whereIn('status', ['active', 'inactive'])
            ->count();

        return max(0, (int) $this->seat_limit - $used);
    }

    public function canAddEmployees(int $count = 1): bool
    {
        if (! $this->isEnrollmentActive()) {
            return false;
        }

        if ($this->seat_limit === null) {
            return true;
        }

        return $this->remainingSeats() >= $count;
    }
}
