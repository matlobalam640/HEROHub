<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyPayment extends Model
{
    public const STATUS_PAID = 'paid';

    public const STATUS_DUE = 'due';

    public const PROVIDER_USA_PAYMENTS = 'usa_payments';

    public const PROVIDER_WIRE = 'wire';

    public const PROVIDER_RECURRING = 'recurring';

    public const PROVIDER_EXTERNAL = 'external';

    protected $fillable = [
        'company_id',
        'invoice_number',
        'description',
        'employee_count',
        'billing_interval',
        'subtotal',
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
    ];

    protected $casts = [
        'employee_count' => 'integer',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
        'due_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isDue(): bool
    {
        return $this->status === self::STATUS_DUE;
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    public function hasReceipt(): bool
    {
        return filled($this->receipt_path);
    }
}
