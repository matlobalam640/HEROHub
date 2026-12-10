<?php

namespace App\Mail\Company;

use App\Models\Company;
use App\Models\CompanyPayment;
use App\Models\User;
use App\Support\InvoicePdfPresenter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CompanyInvoiceMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /**
     * @param  list<string>  $detailLines
     */
    public function __construct(
        public User $user,
        public Company $company,
        public CompanyPayment $payment,
        public string $subjectLine,
        public string $headline,
        public array $detailLines = [],
        public ?string $actionUrl = null,
        public ?string $actionLabel = null,
        public ?string $footerNote = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.membership.user-event',
            text: 'mail.membership.user-event-plain',
            with: [
                'user' => $this->user,
                'subject' => $this->subjectLine,
                'headline' => $this->headline,
                'membershipNumber' => null,
                'planName' => 'Company invoice '.$this->payment->invoice_number,
                'detailLines' => $this->detailLines,
                'actionUrl' => $this->actionUrl,
                'actionLabel' => $this->actionLabel,
                'footerNote' => $this->footerNote,
                'daysUntilRenewal' => null,
                'renewalDate' => null,
                'includeMemberWelcome' => false,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $pdf = Pdf::loadView('business.payments.invoice-pdf', [
            'company' => $this->company,
            'payment' => $this->payment,
            'brand' => InvoicePdfPresenter::brand(),
        ]);
        $pdf->setPaper('a4', 'portrait');
        $binary = $pdf->output();

        return [
            Attachment::fromData(
                fn () => $binary,
                'HERO-company-invoice-'.$this->payment->invoice_number.'.pdf',
            )->withMime('application/pdf'),
        ];
    }
}
