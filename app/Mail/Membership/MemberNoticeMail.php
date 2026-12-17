<?php

namespace App\Mail\Membership;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Enrollment / activation notice for loginless company employees (no portal User).
 */
class MemberNoticeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, string>  $detailLines
     */
    public function __construct(
        public string $recipientName,
        public string $subjectLine,
        public string $headline,
        public ?string $membershipNumber = null,
        public ?string $planName = null,
        public array $detailLines = [],
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
        public ?string $footerNote = null,
        public bool $includeMemberWelcome = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.membership.member-notice',
            text: 'mail.membership.member-notice-plain',
            with: [
                'recipientName' => $this->recipientName,
                'subject' => $this->subjectLine,
                'headline' => $this->headline,
                'membershipNumber' => $this->membershipNumber,
                'planName' => $this->planName,
                'detailLines' => $this->detailLines,
                'actionUrl' => $this->actionUrl,
                'actionLabel' => $this->actionLabel,
                'footerNote' => $this->footerNote,
                'includeMemberWelcome' => $this->includeMemberWelcome,
            ],
        );
    }
}
