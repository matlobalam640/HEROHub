<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HouseholdOrderLine extends Model
{
    protected $fillable = [
        'household_order_id',
        'sort_order',
        'plan_id',
        'billing_interval',
        'qty',
        'auto_renew',
        'unit_price',
        'line_total',
        'covered_people',
        'membership_id',
    ];

    protected $casts = [
        'qty' => 'integer',
        'auto_renew' => 'boolean',
        'unit_price' => 'decimal:2',
        'line_total' => 'decimal:2',
        'covered_people' => 'array',
        'sort_order' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(HouseholdOrder::class, 'household_order_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function primaryPerson(): ?array
    {
        $people = $this->covered_people ?? [];
        foreach ($people as $person) {
            $role = strtolower((string) ($person['role'] ?? $person['relationship'] ?? ''));
            if (in_array($role, ['primary', 'member', ''], true) || ($person['is_primary'] ?? false)) {
                return $person;
            }
        }

        return $people[0] ?? null;
    }
}
