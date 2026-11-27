<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyPayment extends Model
{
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
        'paid_at',
    ];

    protected $casts = [
        'employee_count' => 'integer',
        'subtotal' => 'decimal:2',
        'tax' => 'decimal:2',
        'amount' => 'decimal:2',
        'paid_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
