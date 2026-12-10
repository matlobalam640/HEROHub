<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrganizationEnrollmentRequest extends Model
{
    use HasFactory;

    public const SEGMENT_SMALL_BUSINESS = 'small_business';

    public const SEGMENT_CORPORATE = 'corporate';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_IN_REVIEW = 'in_review';

    public const STATUS_CONVERTED = 'converted';

    public const STATUS_DECLINED = 'declined';

    public const PAYMENT_PREFERENCE_CARD = 'card';

    public const PAYMENT_PREFERENCE_WIRE = 'wire';

    protected $fillable = [
        'reference',
        'segment',
        'status',
        'company_name',
        'industry',
        'contact_name',
        'contact_position',
        'contact_email',
        'contact_phone',
        'address',
        'employee_count',
        'billing_cycle',
        'notes',
        'plan_quantities',
        'subtotal',
        'tax_amount',
        'total_amount',
        'authorized',
        'payment_preference',
        'payment_token',
        'payment_status',
        'payment_provider',
        'payment_reference',
        'paid_at',
        'invoice_number',
        'partner_id',
        'assigned_by',
        'partner_assigned_at',
        'converted_company_id',
        'converted_by',
        'converted_at',
        'source',
        'ip_address',
        'user_agent',
    ];

    protected $casts = [
        'plan_quantities' => 'array',
        'authorized' => 'boolean',
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'partner_assigned_at' => 'datetime',
        'converted_at' => 'datetime',
        'paid_at' => 'datetime',
        'employee_count' => 'integer',
    ];

    public function isPaid(): bool
    {
        return $this->payment_status === 'paid';
    }

    public function isWireLead(): bool
    {
        return $this->payment_preference === self::PAYMENT_PREFERENCE_WIRE;
    }

    public function isCardCheckout(): bool
    {
        return $this->payment_preference === self::PAYMENT_PREFERENCE_CARD
            || ($this->payment_preference === null && $this->payment_status === 'unpaid');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function convertedCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'converted_company_id');
    }

    public function convertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_by');
    }

    public function segmentLabel(): string
    {
        return match ($this->segment) {
            self::SEGMENT_CORPORATE => 'Corporate',
            default => 'Small Business',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_IN_REVIEW => 'In review',
            self::STATUS_CONVERTED => 'Converted',
            self::STATUS_DECLINED => 'Declined',
            default => 'Submitted',
        };
    }

    public function planCategory(): string
    {
        return $this->segment === self::SEGMENT_CORPORATE ? 'corporate' : 'business';
    }
}
