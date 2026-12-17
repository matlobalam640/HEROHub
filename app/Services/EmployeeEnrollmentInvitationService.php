<?php

namespace App\Services;

use App\Mail\Membership\MemberNoticeMail;
use App\Models\Membership;
use App\Models\MembershipEnrollmentInvitation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class EmployeeEnrollmentInvitationService
{
    public const DEFAULT_TTL_DAYS = 14;

    /**
     * Issue a new private enrollment link for a company employee membership.
     * Previous open invitations for the same membership are revoked.
     */
    public function issue(Membership $membership, ?User $issuedBy = null, ?int $ttlDays = null): MembershipEnrollmentInvitation
    {
        abort_unless($membership->company_id, 422, 'Only company memberships can receive employee enrollment links.');
        abort_unless(
            $membership->status === Membership::STATUS_PENDING_ENROLLMENT
            && $membership->enrollment_submitted_at === null,
            422,
            'Enrollment link is only available while the membership awaits enrollment.'
        );

        $ttlDays ??= (int) config('heroportal.employee_enrollment_link_ttl_days', self::DEFAULT_TTL_DAYS);
        $ttlDays = max(1, $ttlDays);

        return DB::transaction(function () use ($membership, $issuedBy, $ttlDays) {
            MembershipEnrollmentInvitation::query()
                ->where('membership_id', $membership->id)
                ->whereNull('revoked_at')
                ->whereNull('consumed_at')
                ->update(['revoked_at' => now()]);

            return MembershipEnrollmentInvitation::query()->create([
                'membership_id' => $membership->id,
                'company_id' => $membership->company_id,
                'created_by_user_id' => $issuedBy?->id,
                'token' => Str::random(64),
                'expires_at' => now()->addDays($ttlDays),
            ]);
        });
    }

    /**
     * Issue (or refresh) a link and email it when the employee has an address.
     *
     * @return array{invitation: MembershipEnrollmentInvitation, emailed: bool}
     */
    public function issueAndNotify(Membership $membership, ?User $issuedBy = null): array
    {
        $invitation = $this->issue($membership, $issuedBy);
        $emailed = $this->sendInvitationEmail($invitation);

        return compact('invitation', 'emailed');
    }

    public function findOpenByToken(string $token): ?MembershipEnrollmentInvitation
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        $invitation = MembershipEnrollmentInvitation::query()
            ->with(['membership.plan', 'membership.members', 'membership.company', 'membership.coverageProfile', 'membership.dependents', 'company'])
            ->where('token', $token)
            ->first();

        if (! $invitation || ! $invitation->isOpen()) {
            return null;
        }

        $membership = $invitation->membership;
        if (! $membership || (int) $membership->company_id !== (int) $invitation->company_id) {
            return null;
        }

        return $invitation;
    }

    public function findByTokenIncludingConsumed(string $token): ?MembershipEnrollmentInvitation
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        return MembershipEnrollmentInvitation::query()
            ->with(['membership.plan', 'membership.members', 'membership.company', 'membership.coverageProfile', 'membership.dependents', 'company'])
            ->where('token', $token)
            ->first();
    }

    public function consume(MembershipEnrollmentInvitation $invitation): void
    {
        if ($invitation->consumed_at) {
            return;
        }

        $invitation->forceFill(['consumed_at' => now()])->save();
    }

    public function sendInvitationEmail(MembershipEnrollmentInvitation $invitation): bool
    {
        $invitation->loadMissing(['membership.plan', 'membership.members', 'company']);
        $membership = $invitation->membership;
        $primary = $membership?->members->firstWhere('is_primary', true) ?? $membership?->members->first();
        $email = strtolower(trim((string) ($primary?->email ?? '')));
        if ($email === '' || ! $membership) {
            return false;
        }

        $name = trim(($primary->first_name ?? '').' '.($primary->last_name ?? '')) ?: 'Member';

        Mail::to($email)->queue(new MemberNoticeMail(
            recipientName: $name,
            subjectLine: 'Complete your HERO enrollment — '.$invitation->company?->name,
            headline: 'Your employer assigned a HERO membership plan. Complete your enrollment form.',
            membershipNumber: $membership->membership_number,
            planName: $membership->plan?->name,
            detailLines: [
                'Employer: '.($invitation->company?->name ?? '—'),
                'Plan: '.($membership->plan?->name ?? '—'),
                'Membership #: '.$membership->membership_number,
                'This private link is only for you. Do not share it.',
                'Payment/sponsorship alone does not activate coverage.',
                'The 120-hour waiting period starts only after you submit this form.',
                'Link expires: '.$invitation->expires_at->format('M j, Y g:i A').' UTC',
            ],
            actionUrl: $invitation->enrollmentUrl(),
            actionLabel: 'Open enrollment form',
            footerNote: 'Questions about your plan or dependents? Contact your HR administrator — not the HERO portal billing desk.',
        ));

        $invitation->forceFill(['sent_at' => now()])->save();

        return true;
    }
}
