<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HistoricalMember extends Model
{
    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_REACTIVATED = 'reactivated';

    public const CATEGORY_RETAIL_LOCAL = 'retail_local';

    public const CATEGORY_RETAIL_VIP = 'retail_vip';

    public const CATEGORY_SMALL_BUSINESS = 'small_business';

    public const CATEGORY_CORPORATE = 'corporate';

    public const CATEGORY_OTHER = 'other';

    public const CATEGORY_ADJUSTMENT = 'adjustment';

    protected $fillable = [
        'identity_key',
        'full_name',
        'email',
        'phone',
        'company_name',
        'sales_rep',
        'deleted_in_quickbooks',
        'status',
        'last_plan_code',
        'last_product',
        'last_category',
        'last_amount',
        'first_purchase_on',
        'last_purchase_on',
        'transaction_count',
        'membership_transaction_count',
        'previous_plan_codes',
        'categories_seen',
        'matched_user_id',
        'portal_match',
        'import_batch',
        'source',
        'notes',
    ];

    protected $casts = [
        'deleted_in_quickbooks' => 'boolean',
        'last_amount' => 'decimal:2',
        'first_purchase_on' => 'date',
        'last_purchase_on' => 'date',
        'previous_plan_codes' => 'array',
        'categories_seen' => 'array',
    ];

    public function purchases(): HasMany
    {
        return $this->hasMany(HistoricalMemberPurchase::class)->orderByDesc('transaction_on')->orderByDesc('id');
    }

    public function matchedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_user_id');
    }

    public function categoryLabel(): string
    {
        return match ($this->last_category) {
            self::CATEGORY_RETAIL_LOCAL => 'Retail – Local',
            self::CATEGORY_RETAIL_VIP => 'Retail – VIP',
            self::CATEGORY_SMALL_BUSINESS => 'Small Business',
            self::CATEGORY_CORPORATE => 'Corporate',
            self::CATEGORY_ADJUSTMENT => 'Adjustment only',
            default => 'Other',
        };
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_REACTIVATED => 'Reactivated',
            default => 'Inactive',
        };
    }

    public function hasPortalActiveMembership(): bool
    {
        if (! $this->matched_user_id) {
            return false;
        }

        return Membership::query()
            ->where('account_user_id', $this->matched_user_id)
            ->where('status', Membership::STATUS_ACTIVE)
            ->exists();
    }

    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function (Builder $inner) use ($like) {
                $inner->where('full_name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('phone', 'like', $like)
                    ->orWhere('company_name', 'like', $like)
                    ->orWhere('last_plan_code', 'like', $like)
                    ->orWhere('last_product', 'like', $like);
            });
        }

        $category = (string) ($filters['category'] ?? '');
        if ($category !== '' && $category !== 'all') {
            $query->where('last_category', $category);
        }

        $plan = trim((string) ($filters['plan_code'] ?? ''));
        if ($plan !== '') {
            $query->where(function (Builder $inner) use ($plan) {
                $inner->where('last_plan_code', $plan)
                    ->orWhereJsonContains('previous_plan_codes', $plan);
            });
        }

        $status = (string) ($filters['status'] ?? '');
        if ($status !== '' && $status !== 'all') {
            $query->where('status', $status);
        }

        $hasEmail = (string) ($filters['has_email'] ?? '');
        if ($hasEmail === 'yes') {
            $query->whereNotNull('email')->where('email', '!=', '');
        } elseif ($hasEmail === 'no') {
            $query->where(function (Builder $inner) {
                $inner->whereNull('email')->orWhere('email', '');
            });
        }

        return $query;
    }
}
