<?php

namespace App\Mail\Membership;

use App\Models\MembershipEnrollmentInvitation;
use App\Services\MembershipLifecycleService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Spec v2 bilingual private enrollment invitation (EN + FR).
 * Receiving this link grants no portal account access.
 */
class EnrollmentInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $recipientName;

    public ?string $organizationName;

    public ?string $planName;

    public ?string $membershipNumber;

    public string $actionUrl;

    public string $expiresAt;

    public int $waitingHours;

    public function __construct(
        public MembershipEnrollmentInvitation $invitation,
        string $recipientName,
    ) {
        $invitation->loadMissing(['membership.plan', 'company']);

        $this->recipientName = $recipientName !== '' ? $recipientName : 'Member';
        $this->organizationName = $invitation->company?->name;
        $this->planName = $invitation->membership?->plan?->name;
        $this->membershipNumber = $invitation->membership?->membership_number;
        $this->actionUrl = $invitation->enrollmentUrl();
        $this->expiresAt = $invitation->expires_at?->timezone('UTC')->format('M j, Y g:i A').' UTC';
        $this->waitingHours = MembershipLifecycleService::WAITING_HOURS;
    }

    public function envelope(): Envelope
    {
        $org = $this->organizationName ?: 'HERO';

        return new Envelope(
            subject: 'Complete your HERO enrollment / Complétez votre inscription HERO — '.$org,
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.membership.enrollment-invitation',
            text: 'mail.membership.enrollment-invitation-plain',
        );
    }
}
