<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyPayment extends Model
{
    public const STATUS_PAID = 'paid';

    public const STATUS_DUE = 'due';

    public const STATUS_CANCELLED = 'cancelled';

    public const PROVIDER_USA_PAYMENTS = 'usa_payments';

    public const PROVIDER_WIRE = 'wire';

    public const PROVIDER_RECURRING = 'recurring';

    public const PROVIDER_EXTERNAL = 'external';

    public const PROVIDER_CART = 'cart';

    protected $fillable = [
        'company_id',
        'invoice_number',
        'description',
        'employee_count',
        'billing_interval',
        'subtotal',
        'discount',
        'tax',
        'amount',
        'currency',
        'status',
        'provider',
        'provider_reference',
        'receipt_path',
        'payment_notes',
        'paid_at',
        'due_at',
        'payment_link_token',
        'payment_link_expires_at',
    ];

    protected $casts = [
        'employee_count' => 'integer',
        'subtotal' => 'decimal:2',
        'discount' => 'decimal:2',
        'tax' => 'decimal:2',
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'due_at' => 'datetime',
        'payment_link_expires_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isDue(): bool
    {
        return $this->status === self::STATUS_DUE;
    }

    public function isCartInvoice(): bool
    {
        return $this->provider === self::PROVIDER_CART
            || str_starts_with((string) $this->invoice_number, 'BIZ-CART-');
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    public function hasReceipt(): bool
    {
        return filled($this->receipt_path);
    }

    public function paymentLinkIsExpired(): bool
    {
        return $this->payment_link_expires_at !== null && $this->payment_link_expires_at->isPast();
    }

    /**
     * Absolute guest company invoice payment URL (null if no token).
     */
    public function paymentUrl(): ?string
    {
        $token = trim((string) ($this->payment_link_token ?? ''));
        if ($token === '') {
            return null;
        }

        return route('company.pay.show', ['token' => $token], true);
    }
}
