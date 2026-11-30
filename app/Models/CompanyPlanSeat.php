<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyPlanSeat extends Model
{
    protected $fillable = [
        'company_id',
        'plan_id',
        'billing_interval',
        'purchased_qty',
        'used_qty',
        'source_enrollment_request_id',
        'source_payment_id',
    ];

    protected $casts = [
        'purchased_qty' => 'integer',
        'used_qty' => 'integer',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function remaining(): int
    {
        return max(0, (int) $this->purchased_qty - (int) $this->used_qty);
    }
}
