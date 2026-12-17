<?php

namespace App\Services;

use App\Mail\Membership\EnrollmentWelcomeMail;
use App\Mail\Membership\MemberNoticeMail;
use App\Mail\Membership\UserMembershipEventMail;
use App\Models\Membership;
use App\Models\User;
use App\Support\CoverageProfileRequirement;
use App\Support\PortalInvite;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;

class MembershipLifecycleService
{
    public const WAITING_HOURS = 120;

    public const DISPATCH_NATCOM = '+509 3333 4376';

    public const DISPATCH_DIGICEL = '+509 4922 4376';

    public const DISPATCH_SHORT_CODE = '*476';

    public static function dispatchNatcom(): string
    {
        return (string) config('heroportal.dispatch.natcom', self::DISPATCH_NATCOM);
    }

    public static function dispatchDigicel(): string
    {
        return (string) config('heroportal.dispatch.digicel', self::DISPATCH_DIGICEL);
    }

    public static function dispatchShortCode(): string
    {
        return (string) config('heroportal.dispatch.short_code', self::DISPATCH_SHORT_CODE);
    }

    public static function memberWhatsappGroupUrl(): ?string
    {
        $url = trim((string) config('heroportal.member_whatsapp_group_url', ''));

        return $url !== '' ? $url : null;
    }

    /**
     * Mark a membership paid without activating coverage.
     * Renewals of already-enrolled / active memberships keep their lifecycle status.
     */
    public function markPaid(Membership $membership, ?CarbonInterface $paidAt = null): Membership
    {
        $paidAt ??= now();
        $membership->loadMissing('plan');

        if ($this->hasStartedEnrollmentLifecycle($membership)) {
            $membership->forceFill([
                'paid_at' => $membership->paid_at ?? $paidAt,
            ])->save();

            return $membership->fresh(['plan']);
        }

        $membership->forceFill([
            'status' => Membership::STATUS_PENDING_ENROLLMENT,
            'paid_at' => $membership->paid_at ?? $paidAt,
            'coverage_starts_on' => null,
            'coverage_ends_on' => null,
            'activated_at' => null,
            'activation_scheduled_at' => null,
            'enrollment_submitted_at' => null,
        ])->save();

        return $membership->fresh(['plan']);
    }

    /**
     * Called after coverage/enrollment form is complete.
     */
    public function markEnrollmentSubmitted(Membership $membership, ?CarbonInterface $preferredStart = null): Membership
    {
        $membership->loadMissing(['plan', 'accountUser', 'members', 'dependents', 'coverageProfile', 'company']);

        if (! CoverageProfileRequirement::isComplete($membership)) {
            return $membership;
        }

        // Do not re-open an already active membership's wait clock on later profile edits.
        if (in_array($membership->status, [
            Membership::STATUS_ACTIVE,
            Membership::STATUS_EXPIRED,
            Membership::STATUS_CANCELLED,
        ], true) && $membership->enrollment_submitted_at) {
            return $membership;
        }

        $enrolledAt = $membership->enrollment_submitted_at ?? now();
        $waitEndsAt = Carbon::parse($enrolledAt)->copy()->addHours(self::WAITING_HOURS);

        $preferred = $preferredStart
            ? Carbon::parse($preferredStart)
            : $this->preferredStartFromProfile($membership);

        // Spec v2: scheduled start = latest of (submission+120h, contract start, requested start).
        $coverageStart = $this->resolveScheduledCoverageStart($membership, $waitEndsAt, $preferred);

        $plan = $membership->plan;
        $interval = (string) ($membership->payment_billing_interval ?: $plan?->billing_interval ?: 'yearly');
        $coverageEnd = $plan
            ? $plan->coverageEndDateFrom($coverageStart, $interval)
            : $coverageStart->copy()->addYear();

        $now = now();
        $requestedOrContractLater = $coverageStart->greaterThan($waitEndsAt)
            && $waitEndsAt->lessThanOrEqualTo($now)
            && $coverageStart->greaterThan($now);

        if ($coverageStart->lessThanOrEqualTo($now)) {
            $status = Membership::STATUS_ACTIVE;
            $activatedAt = $now;
        } elseif ($requestedOrContractLater) {
            $status = Membership::STATUS_SCHEDULED;
            $activatedAt = null;
        } else {
            $status = Membership::STATUS_PENDING_ACTIVATION;
            $activatedAt = null;
        }

        $wasFirstSubmission = $membership->enrollment_submitted_at === null;

        $membership->forceFill([
            'status' => $status,
            'enrollment_submitted_at' => $enrolledAt,
            'activation_scheduled_at' => $coverageStart,
            'coverage_starts_on' => $coverageStart->toDateString(),
            'coverage_ends_on' => Carbon::parse($coverageEnd)->toDateString(),
            'activated_at' => $status === Membership::STATUS_ACTIVE
                ? ($membership->activated_at ?? $activatedAt)
                : null,
        ])->save();

        $fresh = $membership->fresh(['plan', 'accountUser', 'members', 'dependents', 'company']);

        if ($wasFirstSubmission) {
            $this->sendEnrollmentConfirmationEmail($fresh);
        }

        if ($fresh->status === Membership::STATUS_ACTIVE && ! $fresh->activation_email_sent_at) {
            $this->sendActivationEmail($fresh);
        }

        return $fresh;
    }

    /**
     * Promote pending_activation / scheduled memberships whose start time has arrived.
     *
     * @return int Number activated
     */
    public function activateDueMemberships(): int
    {
        $now = now();
        $count = 0;

        Membership::query()
            ->with(['plan', 'accountUser', 'members', 'dependents'])
            ->whereIn('status', [
                Membership::STATUS_PENDING_ACTIVATION,
                Membership::STATUS_SCHEDULED,
            ])
            ->whereNotNull('activation_scheduled_at')
            ->where('activation_scheduled_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(100, function ($rows) use (&$count, $now) {
                foreach ($rows as $membership) {
                    $membership->forceFill([
                        'status' => Membership::STATUS_ACTIVE,
                        'activated_at' => $membership->activated_at ?? $now,
                        'coverage_starts_on' => $membership->coverage_starts_on
                            ?? $membership->activation_scheduled_at?->toDateString(),
                    ])->save();

                    $fresh = $membership->fresh(['plan', 'accountUser', 'members', 'dependents']);
                    if (! $fresh->activation_email_sent_at) {
                        $this->sendActivationEmail($fresh);
                    }
                    $count++;
                }
            });

        return $count;
    }

    /**
     * Move scheduled memberships that finished the 120h wait but still wait on a future start date.
     */
    public function promotePendingActivationToScheduled(): int
    {
        $now = now();
        $count = 0;

        Membership::query()
            ->where('status', Membership::STATUS_PENDING_ACTIVATION)
            ->whereNotNull('enrollment_submitted_at')
            ->whereNotNull('activation_scheduled_at')
            ->where('activation_scheduled_at', '>', $now)
            ->whereRaw('DATE_ADD(enrollment_submitted_at, INTERVAL ? HOUR) <= ?', [self::WAITING_HOURS, $now])
            ->orderBy('id')
            ->chunkById(100, function ($rows) use (&$count) {
                foreach ($rows as $membership) {
                    $waitEnds = Carbon::parse($membership->enrollment_submitted_at)->addHours(self::WAITING_HOURS);
                    if ($waitEnds->lessThanOrEqualTo(now())
                        && $membership->activation_scheduled_at
                        && $membership->activation_scheduled_at->greaterThan(now())
                    ) {
                        $membership->forceFill([
                            'status' => Membership::STATUS_SCHEDULED,
                        ])->save();
                        $count++;
                    }
                }
            });

        return $count;
    }

    /**
     * Reminder cadence for paid-but-not-enrolled members.
     *
     * @return int Emails sent
     */
    public function sendIncompleteEnrollmentReminders(): int
    {
        $sent = 0;
        $now = now();

        Membership::query()
            ->with(['plan', 'accountUser'])
            ->where('status', Membership::STATUS_PENDING_ENROLLMENT)
            ->whereNotNull('paid_at')
            ->whereNotNull('account_user_id')
            ->orderBy('id')
            ->chunkById(100, function ($rows) use (&$sent, $now) {
                foreach ($rows as $membership) {
                    $user = $membership->accountUser;
                    if (! $user?->email) {
                        continue;
                    }

                    $hoursSincePaid = Carbon::parse($membership->paid_at)->diffInHours($now);
                    $count = (int) $membership->enrollment_reminder_count;
                    $shouldSend = false;

                    if ($count === 0 && $hoursSincePaid >= 0) {
                        // Immediate / first reminder on next cron after pay (invite already sent).
                        // Use 1h grace so invite and reminder are not back-to-back in the same minute.
                        $shouldSend = $hoursSincePaid >= 1;
                    } elseif ($count === 1 && $hoursSincePaid >= 24) {
                        $shouldSend = true;
                    } elseif ($count === 2 && $hoursSincePaid >= 72) {
                        $shouldSend = true;
                    } elseif ($count >= 3) {
                        $last = $membership->enrollment_reminder_sent_at;
                        $shouldSend = ! $last || Carbon::parse($last)->diffInHours($now) >= 168;
                    }

                    if (! $shouldSend) {
                        continue;
                    }

                    $this->sendIncompleteEnrollmentReminder($membership, $user);
                    $membership->forceFill([
                        'enrollment_reminder_count' => $count + 1,
                        'enrollment_reminder_sent_at' => $now,
                    ])->save();
                    $sent++;
                }
            });

        return $sent;
    }

    public function isBenefitEligible(Membership $membership): bool
    {
        if ($membership->status !== Membership::STATUS_ACTIVE) {
            return false;
        }

        $today = now()->startOfDay();
        if ($membership->coverage_starts_on && $membership->coverage_starts_on->greaterThan($today)) {
            return false;
        }
        if ($membership->coverage_ends_on && $membership->coverage_ends_on->lessThan($today)) {
            return false;
        }

        return true;
    }

    public function statusLabel(string $status): string
    {
        return match ($status) {
            Membership::STATUS_PENDING_ENROLLMENT => 'Pending Enrollment',
            Membership::STATUS_PENDING_ACTIVATION => 'Pending Activation',
            Membership::STATUS_SCHEDULED => 'Scheduled',
            Membership::STATUS_ACTIVE => 'Active',
            Membership::STATUS_EXPIRED => 'Expired',
            Membership::STATUS_CANCELLED => 'Cancelled',
            Membership::STATUS_INACTIVE => 'Inactive',
            default => ucfirst(str_replace('_', ' ', $status)),
        };
    }

    public function waitingPeriodEndsAt(Membership $membership): ?Carbon
    {
        if (! $membership->enrollment_submitted_at) {
            return null;
        }

        return Carbon::parse($membership->enrollment_submitted_at)->copy()->addHours(self::WAITING_HOURS);
    }

    /**
     * Portal-admin explanation for why a membership is not Active yet after form submit.
     *
     * @return array{
     *     title: string,
     *     summary: string,
     *     enrollment_submitted_at: ?string,
     *     wait_ends_at: ?string,
     *     preferred_start: ?string,
     *     coverage_starts_at: ?string,
     *     activates_label: string,
     *     waiting_hours: int
     * }|null
     */
    public function adminActivationStatusNotice(Membership $membership): ?array
    {
        if (! in_array($membership->status, [
            Membership::STATUS_PENDING_ACTIVATION,
            Membership::STATUS_SCHEDULED,
        ], true)) {
            return null;
        }

        $membership->loadMissing('coverageProfile');

        $waitEndsAt = $this->waitingPeriodEndsAt($membership);
        $preferred = $this->preferredStartFromProfile($membership);
        $coverageStart = $membership->activation_scheduled_at
            ?? $membership->coverage_starts_on
            ?? $waitEndsAt;

        $format = static function (?CarbonInterface $date): ?string {
            if (! $date) {
                return null;
            }

            return Carbon::parse($date)->timezone(config('app.timezone'))->format('M j, Y g:i A T');
        };

        $preferredLabel = $preferred
            ? Carbon::parse($preferred)->timezone(config('app.timezone'))->format('M j, Y')
            : null;

        $coverageLabel = $coverageStart
            ? (
                $membership->coverage_starts_on && ! $membership->activation_scheduled_at
                    ? Carbon::parse($membership->coverage_starts_on)->timezone(config('app.timezone'))->format('M j, Y')
                    : $format(Carbon::parse($coverageStart))
            )
            : null;

        if ($membership->status === Membership::STATUS_SCHEDULED) {
            $summary = 'The '.self::WAITING_HOURS.'-hour waiting period is complete. Coverage stays Scheduled until the preferred start date.';
            $title = 'Scheduled — waiting for preferred start';
            $activatesLabel = $coverageLabel ? 'Activates '.$coverageLabel : 'Activation date pending';
        } else {
            $summary = 'Paid and the coverage form are submitted. Coverage stays Pending Activation until the '
                .self::WAITING_HOURS.'-hour (5-day) waiting period ends'
                .($preferred && $preferredLabel ? ', or the preferred start date if that is later' : '')
                .'.';
            $title = 'Pending activation — waiting period in progress';
            $activatesLabel = $coverageLabel ? 'Activates '.$coverageLabel : 'Activation date pending';
        }

        return [
            'title' => $title,
            'summary' => $summary,
            'enrollment_submitted_at' => $format($membership->enrollment_submitted_at),
            'wait_ends_at' => $format($waitEndsAt),
            'preferred_start' => $preferredLabel,
            'coverage_starts_at' => $coverageLabel,
            'activates_label' => $activatesLabel,
            'waiting_hours' => self::WAITING_HOURS,
        ];
    }

    public function hasStartedEnrollmentLifecycle(Membership $membership): bool
    {
        if ($membership->enrollment_submitted_at) {
            return true;
        }

        return in_array($membership->status, [
            Membership::STATUS_PENDING_ACTIVATION,
            Membership::STATUS_SCHEDULED,
            Membership::STATUS_ACTIVE,
        ], true);
    }

    public function coverageFormUrl(): string
    {
        return route('customer.membership.coverage', [], true);
    }

    /**
     * Invite copy for post-payment (not yet enrolled).
     */
    public function sendPaidPendingEnrollmentInvite(User $user, Membership $membership, bool $issueNewPassword = true): void
    {
        $membership->loadMissing('plan');

        PortalInvite::sendCredentialsInvite(
            user: $user,
            subject: 'Payment received — complete your HERO enrollment',
            headline: 'Payment successful! Complete your membership enrollment now.',
            detailLines: [
                'Membership #: '.$membership->membership_number,
                'Plan: '.($membership->plan?->name ?? '—'),
                'Status: '.$this->statusLabel(Membership::STATUS_PENDING_ENROLLMENT),
                'IMPORTANT: Payment alone does not activate coverage.',
                'Your 5-day (120-hour) waiting period starts only after you complete the enrollment form.',
                'Emergency services and medical evacuations are not covered until coverage is ACTIVE.',
            ],
            issueNewPassword: $issueNewPassword,
            actionLabel: 'Complete enrollment',
            footerNote: 'After signing in, open Coverage information and submit the form for every covered person.',
        );
    }

    /**
     * Invite after a multi-plan household package is paid — one login, separate enrollment per plan.
     *
     * @param  \Illuminate\Support\Collection<int, Membership>|iterable<Membership>  $memberships
     */
    public function sendHouseholdPendingEnrollmentInvite(User $user, iterable $memberships, bool $issueNewPassword = true): void
    {
        $memberships = collect($memberships)->values();
        if ($memberships->isEmpty()) {
            return;
        }

        $memberships->each(function (Membership $membership): void {
            $membership->loadMissing('plan');
        });
        $planLines = $memberships
            ->map(fn (Membership $m) => '• '.($m->plan?->name ?? 'Plan').' ('.$m->membership_number.') — '.$m->plan?->code)
            ->all();

        PortalInvite::sendCredentialsInvite(
            user: $user,
            subject: 'Payment received — complete enrollment for each household plan',
            headline: 'Your household package is paid. Complete a separate enrollment form for each plan.',
            detailLines: array_values(array_filter([
                'Plans in this package ('.$memberships->count().'):',
                ...$planLines,
                'IMPORTANT: Payment alone does not activate coverage.',
                'Open My membership → Household package, then Complete enrollment on each plan.',
                'Your waiting period starts only after that plan’s enrollment form is submitted.',
            ])),
            issueNewPassword: $issueNewPassword,
            actionLabel: 'Complete enrollments',
            footerNote: 'Each plan has its own coverage form. Finish every form so all memberships can activate.',
        );
    }

    private function preferredStartFromProfile(Membership $membership): ?Carbon
    {
        $membership->loadMissing('coverageProfile');
        $date = $membership->coverageProfile?->preferred_coverage_start_date;
        if (! $date) {
            return null;
        }

        return Carbon::parse($date)->startOfDay();
    }

    /**
     * Spec v2: latest of submission+120h, contract start, and organizer-requested start.
     */
    public function resolveScheduledCoverageStart(
        Membership $membership,
        ?CarbonInterface $waitEndsAt = null,
        ?CarbonInterface $preferredStart = null,
    ): Carbon {
        $waitEndsAt ??= $this->waitingPeriodEndsAt($membership) ?? now()->addHours(self::WAITING_HOURS);
        $preferredStart ??= $this->preferredStartFromProfile($membership);
        $contractStart = $this->contractStartFor($membership);

        $coverageStart = Carbon::parse($waitEndsAt)->copy();
        foreach ([$preferredStart, $contractStart] as $candidate) {
            if ($candidate && Carbon::parse($candidate)->greaterThan($coverageStart)) {
                $coverageStart = Carbon::parse($candidate)->copy();
            }
        }

        return $coverageStart;
    }

    /**
     * Contract / sponsorship start when known (company activation). Empty dates are ignored.
     */
    public function contractStartFor(Membership $membership): ?Carbon
    {
        $membership->loadMissing('company');
        $activatedAt = $membership->company?->activated_at;
        if (! $activatedAt) {
            return null;
        }

        return Carbon::parse($activatedAt);
    }

    /**
     * Organizer (owner/HR) may push a later start while coverage is still pending.
     * Never shortens the 120-hour wait. Form recipients must not call this.
     */
    public function updateRequestedCoverageStart(Membership $membership, ?CarbonInterface $requestedStart): Membership
    {
        if (! in_array($membership->status, [
            Membership::STATUS_PENDING_ENROLLMENT,
            Membership::STATUS_PENDING_ACTIVATION,
            Membership::STATUS_SCHEDULED,
        ], true)) {
            abort(422, 'Coverage start can only be changed while enrollment or activation is pending.');
        }

        $preferredDate = $requestedStart
            ? Carbon::parse($requestedStart)->toDateString()
            : null;

        \App\Models\MembershipCoverageProfile::query()->updateOrCreate(
            ['membership_id' => $membership->id],
            ['preferred_coverage_start_date' => $preferredDate]
        );

        $fresh = $membership->fresh(['plan', 'accountUser', 'members', 'dependents', 'coverageProfile', 'company']);
        if (! $fresh->enrollment_submitted_at) {
            return $fresh;
        }

        $waitEndsAt = $this->waitingPeriodEndsAt($fresh);
        abort_unless($waitEndsAt, 422, 'Waiting period cannot be calculated without a submission timestamp.');

        $preferred = $preferredDate ? Carbon::parse($preferredDate)->startOfDay() : null;
        $coverageStart = $this->resolveScheduledCoverageStart($fresh, $waitEndsAt, $preferred);
        $plan = $fresh->plan;
        $interval = (string) ($fresh->payment_billing_interval ?: $plan?->billing_interval ?: 'yearly');
        $coverageEnd = $plan
            ? $plan->coverageEndDateFrom($coverageStart, $interval)
            : $coverageStart->copy()->addYear();

        $now = now();
        $requestedOrContractLater = $coverageStart->greaterThan($waitEndsAt)
            && $waitEndsAt->lessThanOrEqualTo($now)
            && $coverageStart->greaterThan($now);

        if ($coverageStart->lessThanOrEqualTo($now)) {
            $status = Membership::STATUS_ACTIVE;
            $activatedAt = $fresh->activated_at ?? $now;
        } elseif ($requestedOrContractLater) {
            $status = Membership::STATUS_SCHEDULED;
            $activatedAt = null;
        } else {
            $status = Membership::STATUS_PENDING_ACTIVATION;
            $activatedAt = null;
        }

        $fresh->forceFill([
            'status' => $status,
            'activation_scheduled_at' => $coverageStart,
            'coverage_starts_on' => $coverageStart->toDateString(),
            'coverage_ends_on' => Carbon::parse($coverageEnd)->toDateString(),
            'activated_at' => $status === Membership::STATUS_ACTIVE ? $activatedAt : null,
        ])->save();

        $updated = $fresh->fresh(['plan', 'accountUser', 'members', 'dependents', 'coverageProfile', 'company']);
        if ($updated->status === Membership::STATUS_ACTIVE && ! $updated->activation_email_sent_at) {
            $this->sendActivationEmail($updated);
        }

        return $updated;
    }

    private function sendEnrollmentConfirmationEmail(Membership $membership): void
    {
        $membership->loadMissing(['plan', 'members', 'dependents', 'company', 'accountUser']);

        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
        $email = strtolower(trim((string) ($membership->accountUser?->email ?: $primary?->email ?: '')));
        if ($email === '') {
            return;
        }

        $recipientName = trim((string) ($membership->accountUser?->name ?: ''))
            ?: trim(($primary?->first_name ?? '').' '.($primary?->last_name ?? ''))
            ?: 'Member';

        Mail::to($email)->queue(new EnrollmentWelcomeMail(
            membership: $membership,
            recipientName: $recipientName,
        ));
    }

    public function sendActivationEmail(Membership $membership): void
    {
        $membership->loadMissing(['plan', 'members', 'dependents', 'company', 'accountUser']);
        $covered = $membership->members
            ->map(fn ($m) => trim($m->first_name.' '.$m->last_name))
            ->filter()
            ->values()
            ->all();
        foreach ($membership->dependents as $dep) {
            if (($dep->relationship ?? '') === 'visitor') {
                continue;
            }
            $covered[] = trim($dep->first_name.' '.$dep->last_name);
        }

        $detailLines = [
            'Coverage Start Date: '.($membership->coverage_starts_on?->format('M j, Y') ?? '—'),
            'Coverage Expiration Date: '.($membership->coverage_ends_on?->format('M j, Y') ?? '—'),
            'Covered Members: '.(count($covered) ? implode(', ', $covered) : '—'),
            'HERO 24/7 EMERGENCY DISPATCH',
            'Short code: '.self::dispatchShortCode(),
            'Natcom: '.self::dispatchNatcom(),
            'Digicel: '.self::dispatchDigicel(),
            'Please save these numbers and share them with all covered family members.',
            ...(self::memberWhatsappGroupUrl()
                ? ['WhatsApp security alerts: '.self::memberWhatsappGroupUrl()]
                : []),
        ];

        if ($membership->company_id && ! $membership->accountUser) {
            $this->queueMemberNotice(
                membership: $membership,
                subjectLine: 'Your HERO Client Rescue Membership Is Now ACTIVE!',
                headline: 'Your membership coverage is now officially ACTIVE!',
                detailLines: array_values(array_filter([
                    $membership->company?->name ? 'Organization: '.$membership->company->name : null,
                    ...$detailLines,
                ])),
                actionUrl: null,
                actionLabel: null,
                footerNote: 'In a medical emergency in Haiti, contact DISPATCH immediately. For plan changes, contact your HR administrator.',
                includeMemberWelcome: true,
            );

            $membership->forceFill([
                'activation_email_sent_at' => now(),
            ])->save();

            return;
        }

        $user = $membership->accountUser;
        if (! $user?->email) {
            return;
        }

        Mail::to($user->email)->queue(new UserMembershipEventMail(
            user: $user,
            subjectLine: 'Your HERO Client Rescue Membership Is Now ACTIVE!',
            headline: 'Your membership coverage is now officially ACTIVE!',
            membershipNumber: $membership->membership_number,
            planName: $membership->plan?->name,
            detailLines: $detailLines,
            actionUrl: route('customer.membership', [], true),
            actionLabel: 'Open membership portal',
            footerNote: 'In a medical emergency in Haiti, contact DISPATCH immediately.',
            includeMemberWelcome: true,
        ));

        $membership->forceFill([
            'activation_email_sent_at' => now(),
        ])->save();
    }

    /**
     * @param  array<int, string>  $detailLines
     */
    private function queueMemberNotice(
        Membership $membership,
        string $subjectLine,
        string $headline,
        array $detailLines,
        ?string $actionUrl,
        ?string $actionLabel,
        ?string $footerNote,
        bool $includeMemberWelcome = false,
    ): void {
        $membership->loadMissing('members');
        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
        $email = strtolower(trim((string) ($primary?->email ?? '')));
        if ($email === '') {
            return;
        }

        $name = trim(($primary->first_name ?? '').' '.($primary->last_name ?? '')) ?: 'Member';

        Mail::to($email)->queue(new MemberNoticeMail(
            recipientName: $name,
            subjectLine: $subjectLine,
            headline: $headline,
            membershipNumber: $membership->membership_number,
            planName: $membership->plan?->name,
            detailLines: $detailLines,
            actionUrl: $actionUrl,
            actionLabel: $actionLabel,
            footerNote: $footerNote,
            includeMemberWelcome: $includeMemberWelcome,
        ));
    }

    private function sendIncompleteEnrollmentReminder(Membership $membership, User $user): void
    {
        Mail::to($user->email)->queue(new UserMembershipEventMail(
            user: $user,
            subjectLine: 'Reminder: complete your HERO membership enrollment',
            headline: 'Your membership is not activated yet — complete enrollment',
            membershipNumber: $membership->membership_number,
            planName: $membership->plan?->name,
            detailLines: [
                'Status: '.$this->statusLabel(Membership::STATUS_PENDING_ENROLLMENT),
                'You have paid, but enrollment is incomplete.',
                'The mandatory 120-hour waiting period will NOT begin until enrollment is successfully completed.',
                'Payment alone does not activate coverage.',
            ],
            actionUrl: $this->coverageFormUrl(),
            actionLabel: 'Complete enrollment now',
            footerNote: 'Questions? Contact HERO Client Rescue support.',
        ));
    }
}
