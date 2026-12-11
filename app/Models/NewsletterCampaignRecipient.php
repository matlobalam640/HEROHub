<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class NewsletterCampaignRecipient extends Model
{
    protected $fillable = [
        'newsletter_campaign_id',
        'email',
        'name',
        'source',
        'status',
        'error',
        'sent_at',
    ];

    protected $casts = [
        'sent_at' => 'datetime',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(NewsletterCampaign::class, 'newsletter_campaign_id');
    }

    /**
     * Lowercased emails that have successfully received at least one campaign send.
     *
     * @param  iterable<int, string|null>  $emails
     * @return array<string, true>
     */
    public static function sentEmailLookup(iterable $emails): array
    {
        $normalized = Collection::make($emails)
            ->map(fn ($email) => Str::lower(trim((string) $email)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($normalized === []) {
            return [];
        }

        return static::query()
            ->where('status', 'sent')
            ->whereIn('email', $normalized)
            ->distinct()
            ->pluck('email')
            ->mapWithKeys(fn ($email) => [Str::lower((string) $email) => true])
            ->all();
    }
}
