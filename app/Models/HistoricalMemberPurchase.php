<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistoricalMemberPurchase extends Model
{
    protected $fillable = [
        'historical_member_id',
        'transaction_on',
        'product_full_name',
        'plan_code',
        'category',
        'description',
        'quantity',
        'sales_price',
        'amount',
        'balance',
        'sales_rep',
        'fingerprint',
    ];

    protected $casts = [
        'transaction_on' => 'date',
        'quantity' => 'decimal:2',
        'sales_price' => 'decimal:2',
        'amount' => 'decimal:2',
        'balance' => 'decimal:2',
    ];

    public function historicalMember(): BelongsTo
    {
        return $this->belongsTo(HistoricalMember::class);
    }
}
