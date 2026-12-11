<?php

namespace App\Services;

use App\Models\HistoricalMember;
use App\Models\Membership;
use App\Models\NewsletterCampaign;
use App\Models\NewsletterUnsubscribe;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class NewsletterAudienceService
{
    /**
     * @return list<array{email: string, name: ?string, source: string}>
     */
    public function resolve(string $audience, ?string $previousPlanCode = null): array
    {
        $rows = match ($audience) {
            NewsletterCampaign::AUDIENCE_ACTIVE_ALL => $this->fromActiveMemberships(),
            NewsletterCampaign::AUDIENCE_ACTIVE_RETAIL_LOCAL => $this->fromActiveMemberships(fn ($q) => $q->where('category', 'retail')->where('tier', 'local')),
            NewsletterCampaign::AUDIENCE_ACTIVE_RETAIL_VIP => $this->fromActiveMemberships(fn ($q) => $q->where('category', 'retail')->where('tier', 'vip')),
            NewsletterCampaign::AUDIENCE_ACTIVE_SMALL_BUSINESS => $this->fromActiveMemberships(fn ($q) => $q->where('category', 'business')),
            NewsletterCampaign::AUDIENCE_ACTIVE_CORPORATE => $this->fromActiveMemberships(fn ($q) => $q->where('category', 'corporate')),
            NewsletterCampaign::AUDIENCE_INACTIVE_ALL => $this->merge(
                $this->fromInactiveMemberships(),
                $this->fromHistorical()
            ),
            NewsletterCampaign::AUDIENCE_HISTORICAL_ALL => $this->fromHistorical(),
            NewsletterCampaign::AUDIENCE_HISTORICAL_PREVIOUS_PLAN => $this->fromHistorical($previousPlanCode),
            NewsletterCampaign::AUDIENCE_ALL_MEMBERS => $this->merge(
                $this->fromActiveMemberships(),
                $this->fromInactiveMemberships(),
                $this->fromHistorical()
            ),
            default => [],
        };

        return $this->dedupeAndExcludeUnsubscribed($rows);
    }

    public function count(string $audience, ?string $previousPlanCode = null): int
    {
        return count($this->resolve($audience, $previousPlanCode));
    }

    /**
     * @param  callable(\Illuminate\Database\Eloquent\Builder): mixed|null  $planConstraint
     * @return list<array{email: string, name: ?string, source: string}>
     */
    private function fromActiveMemberships(?callable $planConstraint = null): array
    {
        return $this->fromMemberships([Membership::STATUS_ACTIVE], $planConstraint);
    }

    /**
     * @return list<array{email: string, name: ?string, source: string}>
     */
    private function fromInactiveMemberships(): array
    {
        return $this->fromMemberships([
            Membership::STATUS_INACTIVE,
            Membership::STATUS_EXPIRED,
            Membership::STATUS_CANCELLED,
        ]);
    }

    /**
     * @param  list<string>  $statuses
     * @param  callable(\Illuminate\Database\Eloquent\Builder): mixed|null  $planConstraint
     * @return list<array{email: string, name: ?string, source: string}>
     */
    private function fromMemberships(array $statuses, ?callable $planConstraint = null): array
    {
        $query = Membership::query()
            ->with(['accountUser', 'members'])
            ->whereIn('status', $statuses)
            ->whereHas('accountUser', function ($q) {
                $q->whereNotNull('email')->where('email', '!=', '');
            });

        if ($planConstraint) {
            $query->whereHas('plan', $planConstraint);
        }

        $out = [];
        foreach ($query->cursor() as $membership) {
            /** @var Membership $membership */
            $user = $membership->accountUser;
            if ($user?->email) {
                $out[] = [
                    'email' => Str::lower(trim($user->email)),
                    'name' => $user->name,
                    'source' => 'portal',
                ];
            }
            foreach ($membership->members as $member) {
                $email = Str::lower(trim((string) ($member->email ?? '')));
                if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $out[] = [
                        'email' => $email,
                        'name' => trim(($member->first_name ?? '').' '.($member->last_name ?? '')) ?: null,
                        'source' => 'portal',
                    ];
                }
            }
        }

        return $out;
    }

    /**
     * @return list<array{email: string, name: ?string, source: string}>
     */
    private function fromHistorical(?string $planCode = null): array
    {
        $query = HistoricalMember::query()
            ->whereNotNull('email')
            ->where('email', '!=', '');

        if (filled($planCode)) {
            $query->where(function ($q) use ($planCode) {
                $q->where('last_plan_code', $planCode)
                    ->orWhereJsonContains('previous_plan_codes', $planCode);
            });
        }

        $out = [];
        foreach ($query->cursor() as $member) {
            /** @var HistoricalMember $member */
            $email = Str::lower(trim((string) $member->email));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            $out[] = [
                'email' => $email,
                'name' => $member->full_name,
                'source' => 'historical',
            ];
        }

        return $out;
    }

    /**
     * @param  list<array{email: string, name: ?string, source: string}>  ...$groups
     * @return list<array{email: string, name: ?string, source: string}>
     */
    private function merge(array ...$groups): array
    {
        $merged = [];
        foreach ($groups as $group) {
            foreach ($group as $row) {
                $merged[] = $row;
            }
        }

        return $merged;
    }

    /**
     * @param  list<array{email: string, name: ?string, source: string}>  $rows
     * @return list<array{email: string, name: ?string, source: string}>
     */
    private function dedupeAndExcludeUnsubscribed(array $rows): array
    {
        $unsubscribed = NewsletterUnsubscribe::query()
            ->pluck('email')
            ->map(fn ($e) => Str::lower(trim((string) $e)))
            ->filter()
            ->all();
        $blocked = array_fill_keys($unsubscribed, true);

        $byEmail = [];
        foreach ($rows as $row) {
            $email = Str::lower(trim((string) ($row['email'] ?? '')));
            if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }
            if (isset($blocked[$email])) {
                continue;
            }
            if (! isset($byEmail[$email])) {
                $byEmail[$email] = [
                    'email' => $email,
                    'name' => $row['name'] ?? null,
                    'source' => $row['source'] ?? 'portal',
                ];
            }
        }

        return array_values($byEmail);
    }

    /**
     * @return Collection<int, string>
     */
    public function historicalPlanCodes(): Collection
    {
        return HistoricalMember::query()
            ->whereNotNull('last_plan_code')
            ->where('last_plan_code', '!=', '')
            ->distinct()
            ->orderBy('last_plan_code')
            ->pluck('last_plan_code');
    }
}
