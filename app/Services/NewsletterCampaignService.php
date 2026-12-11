<?php

namespace App\Services;

use App\Mail\Newsletter\NewsletterCampaignMail;
use App\Models\NewsletterCampaign;
use App\Models\NewsletterCampaignRecipient;
use App\Models\NewsletterUnsubscribe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class NewsletterCampaignService
{
    public function __construct(
        private readonly NewsletterAudienceService $audiences,
        private readonly NewsletterTemplateService $templates,
    ) {}

    public function resolveHtml(NewsletterCampaign $campaign): string
    {
        $html = filled($campaign->html_body)
            ? (string) $campaign->html_body
            : $this->templates->loadHtml($campaign->template_key, $campaign->locale);

        // Drafts may still store data:image URIs or logo placeholders — rewrite for email clients.
        return $this->templates->absolutizeImages($html);
    }

    /**
     * @return array{count: int, sample: list<array{email: string, name: ?string, source: string}>}
     */
    public function previewAudience(string $audience, ?string $previousPlanCode = null): array
    {
        $rows = $this->audiences->resolve($audience, $previousPlanCode);

        return [
            'count' => count($rows),
            'sample' => array_slice($rows, 0, 12),
        ];
    }

    public function sendTest(NewsletterCampaign $campaign, string $testEmail): void
    {
        $html = $this->templates->injectUnsubscribe(
            $this->resolveHtml($campaign),
            $testEmail
        );

        Mail::to($testEmail)->send(new NewsletterCampaignMail(
            subjectLine: '[TEST] '.$campaign->subject,
            htmlBody: $html,
        ));

        $campaign->forceFill(['test_sent_at' => now()])->save();
    }

    /**
     * @param  list<array{email: string, name: ?string, source: string}>  $rows
     */
    public function createDraftFromSelection(
        string $name,
        array $rows,
        int $createdBy,
        string $locale = 'en',
        string $templateKey = 'welcome_back',
    ): NewsletterCampaign {
        $locale = str_starts_with(strtolower($locale), 'fr') ? 'fr' : 'en';
        $deduped = [];
        foreach ($rows as $row) {
            $email = Str::lower(trim((string) ($row['email'] ?? '')));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            if (isset($deduped[$email])) {
                continue;
            }
            $deduped[$email] = [
                'email' => $email,
                'name' => $row['name'] ?? null,
                'source' => $row['source'] ?? 'historical',
            ];
        }

        if ($deduped === []) {
            throw new \InvalidArgumentException('No valid email addresses in the selection.');
        }

        return DB::transaction(function () use ($name, $deduped, $createdBy, $locale, $templateKey) {
            $campaign = NewsletterCampaign::query()->create([
                'name' => $name,
                'subject' => $this->templates->defaultSubject($templateKey, $locale),
                'locale' => $locale,
                'template_key' => $templateKey,
                'audience' => NewsletterCampaign::AUDIENCE_MANUAL_SELECTION,
                'html_body' => $this->templates->loadHtml($templateKey, $locale),
                'status' => NewsletterCampaign::STATUS_DRAFT,
                'recipient_count' => count($deduped),
                'created_by' => $createdBy,
            ]);

            foreach (array_chunk(array_values($deduped), 200) as $chunk) {
                $insert = [];
                foreach ($chunk as $row) {
                    $insert[] = [
                        'newsletter_campaign_id' => $campaign->id,
                        'email' => $row['email'],
                        'name' => $row['name'],
                        'source' => $row['source'],
                        'status' => 'pending',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
                NewsletterCampaignRecipient::query()->insert($insert);
            }

            return $campaign;
        });
    }

    public function applyTemplate(
        NewsletterCampaign $campaign,
        string $templateKey,
        string $locale,
        ?string $subject = null,
        ?string $name = null,
        ?string $htmlBody = null,
        bool $reloadFromFile = true,
    ): NewsletterCampaign {
        $locale = str_starts_with(strtolower($locale), 'fr') ? 'fr' : 'en';

        if ($reloadFromFile) {
            $html = $this->templates->loadHtml($templateKey, $locale);
            $resolvedSubject = filled($subject)
                ? $subject
                : $this->templates->defaultSubject($templateKey, $locale);
        } else {
            $html = $htmlBody ?? (string) $campaign->html_body;
            if ($html === '') {
                $html = $this->templates->loadHtml($templateKey, $locale);
            }
            $resolvedSubject = filled($subject)
                ? $subject
                : ($campaign->subject ?: $this->templates->defaultSubject($templateKey, $locale));
        }

        $campaign->forceFill([
            'template_key' => $templateKey,
            'locale' => $locale,
            'subject' => $resolvedSubject,
            'name' => $name ?: $campaign->name,
            'html_body' => $html,
        ])->save();

        return $campaign->fresh();
    }

    public function send(NewsletterCampaign $campaign): NewsletterCampaign
    {
        if (in_array($campaign->status, [NewsletterCampaign::STATUS_SENDING, NewsletterCampaign::STATUS_SENT], true)) {
            throw new \RuntimeException('This campaign has already been sent or is sending.');
        }

        $htmlBase = $this->resolveHtml($campaign);

        if ($campaign->usesManualRecipients()) {
            $count = $campaign->recipients()->count();
            if ($count === 0) {
                throw new \RuntimeException('This campaign has no selected recipients.');
            }

            $campaign->recipients()->where('status', '!=', 'pending')->update([
                'status' => 'pending',
                'error' => null,
                'sent_at' => null,
            ]);

            $campaign->forceFill([
                'status' => NewsletterCampaign::STATUS_SENDING,
                'recipient_count' => $count,
                'sent_count' => 0,
                'failed_count' => 0,
                'skipped_unsubscribed' => 0,
                'last_error' => null,
            ])->save();
        } else {
            $recipients = $this->audiences->resolve($campaign->audience, $campaign->previous_plan_code);

            DB::transaction(function () use ($campaign, $recipients) {
                $campaign->recipients()->delete();
                $campaign->forceFill([
                    'status' => NewsletterCampaign::STATUS_SENDING,
                    'recipient_count' => count($recipients),
                    'sent_count' => 0,
                    'failed_count' => 0,
                    'skipped_unsubscribed' => 0,
                    'last_error' => null,
                ])->save();

                foreach (array_chunk($recipients, 200) as $chunk) {
                    $rows = [];
                    foreach ($chunk as $row) {
                        $rows[] = [
                            'newsletter_campaign_id' => $campaign->id,
                            'email' => $row['email'],
                            'name' => $row['name'],
                            'source' => $row['source'],
                            'status' => 'pending',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ];
                    }
                    NewsletterCampaignRecipient::query()->insert($rows);
                }
            });
        }

        $sent = 0;
        $failed = 0;

        $campaign->recipients()->orderBy('id')->chunkById(50, function ($chunk) use ($campaign, $htmlBase, &$sent, &$failed) {
            foreach ($chunk as $recipient) {
                /** @var NewsletterCampaignRecipient $recipient */
                if (NewsletterUnsubscribe::query()->where('email', $recipient->email)->exists()) {
                    $recipient->forceFill(['status' => 'skipped', 'error' => 'unsubscribed'])->save();
                    $campaign->increment('skipped_unsubscribed');

                    continue;
                }

                try {
                    $html = $this->templates->injectUnsubscribe($htmlBase, $recipient->email);
                    Mail::to($recipient->email)->send(new NewsletterCampaignMail(
                        subjectLine: $campaign->subject,
                        htmlBody: $html,
                    ));
                    $recipient->forceFill([
                        'status' => 'sent',
                        'sent_at' => now(),
                        'error' => null,
                    ])->save();
                    $sent++;
                    $campaign->increment('sent_count');
                } catch (\Throwable $e) {
                    $recipient->forceFill([
                        'status' => 'failed',
                        'error' => Str::limit($e->getMessage(), 500),
                    ])->save();
                    $failed++;
                    $campaign->increment('failed_count');
                }
            }
        });

        $campaign->forceFill([
            'status' => $failed > 0 && $sent === 0
                ? NewsletterCampaign::STATUS_FAILED
                : NewsletterCampaign::STATUS_SENT,
            'sent_at' => now(),
            'last_error' => $failed > 0 ? "{$failed} recipient(s) failed." : null,
        ])->save();

        return $campaign->fresh();
    }

    public function unsubscribe(string $email, ?string $reason = null): void
    {
        $email = Str::lower(trim($email));
        NewsletterUnsubscribe::query()->updateOrCreate(
            ['email' => $email],
            [
                'reason' => $reason,
                'unsubscribed_at' => now(),
            ]
        );
    }
}
