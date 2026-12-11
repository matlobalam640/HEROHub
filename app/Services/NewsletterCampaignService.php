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
        if (filled($campaign->html_body)) {
            return (string) $campaign->html_body;
        }

        return $this->templates->loadHtml($campaign->template_key, $campaign->locale);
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

    public function send(NewsletterCampaign $campaign): NewsletterCampaign
    {
        if (in_array($campaign->status, [NewsletterCampaign::STATUS_SENDING, NewsletterCampaign::STATUS_SENT], true)) {
            throw new \RuntimeException('This campaign has already been sent or is sending.');
        }

        $recipients = $this->audiences->resolve($campaign->audience, $campaign->previous_plan_code);
        $htmlBase = $this->resolveHtml($campaign);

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
