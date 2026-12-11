<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NewsletterCampaign extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const AUDIENCE_ALL_MEMBERS = 'all_members';

    public const AUDIENCE_ACTIVE_ALL = 'active_all';

    public const AUDIENCE_ACTIVE_RETAIL_LOCAL = 'active_retail_local';

    public const AUDIENCE_ACTIVE_RETAIL_VIP = 'active_retail_vip';

    public const AUDIENCE_ACTIVE_SMALL_BUSINESS = 'active_small_business';

    public const AUDIENCE_ACTIVE_CORPORATE = 'active_corporate';

    public const AUDIENCE_INACTIVE_ALL = 'inactive_all';

    public const AUDIENCE_HISTORICAL_ALL = 'historical_all';

    public const AUDIENCE_HISTORICAL_PREVIOUS_PLAN = 'historical_previous_plan';

    public const AUDIENCE_MANUAL_SELECTION = 'manual_selection';

    protected $fillable = [
        'name',
        'subject',
        'locale',
        'template_key',
        'audience',
        'previous_plan_code',
        'html_body',
        'status',
        'recipient_count',
        'sent_count',
        'failed_count',
        'skipped_unsubscribed',
        'created_by',
        'test_sent_at',
        'sent_at',
        'last_error',
    ];

    protected $casts = [
        'test_sent_at' => 'datetime',
        'sent_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(NewsletterCampaignRecipient::class);
    }

    public static function audienceOptions(): array
    {
        return [
            self::AUDIENCE_ALL_MEMBERS => 'All members (portal + historical, with email)',
            self::AUDIENCE_ACTIVE_ALL => 'All active members',
            self::AUDIENCE_ACTIVE_RETAIL_LOCAL => 'Active Retail – Local',
            self::AUDIENCE_ACTIVE_RETAIL_VIP => 'Active Retail – VIP',
            self::AUDIENCE_ACTIVE_SMALL_BUSINESS => 'Active Small Business',
            self::AUDIENCE_ACTIVE_CORPORATE => 'Active Corporate',
            self::AUDIENCE_INACTIVE_ALL => 'All inactive members (portal inactive/expired + historical)',
            self::AUDIENCE_HISTORICAL_ALL => 'Historical members (all with email)',
            self::AUDIENCE_HISTORICAL_PREVIOUS_PLAN => 'Historical – previous membership type (plan code)',
            self::AUDIENCE_MANUAL_SELECTION => 'Selected historical members',
        ];
    }

    public function audienceLabel(): string
    {
        if ($this->audience === self::AUDIENCE_MANUAL_SELECTION) {
            $count = $this->recipient_count ?: $this->recipients()->count();

            return 'Selected historical members ('.$count.')';
        }

        $label = self::audienceOptions()[$this->audience] ?? $this->audience;
        if ($this->audience === self::AUDIENCE_HISTORICAL_PREVIOUS_PLAN && $this->previous_plan_code) {
            $label .= ' · '.$this->previous_plan_code;
        }

        return $label;
    }

    public function usesManualRecipients(): bool
    {
        return $this->audience === self::AUDIENCE_MANUAL_SELECTION;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SENDING => 'Sending',
            self::STATUS_SENT => 'Sent',
            self::STATUS_FAILED => 'Failed',
            default => 'Draft',
        };
    }
}
