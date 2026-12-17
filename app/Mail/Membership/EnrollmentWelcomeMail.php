<?php

namespace App\Mail\Membership;

use App\Models\Membership;
use App\Services\MembershipLifecycleService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Bilingual enrollment confirmation (HERO Welcome design).
 * Employee (employer-managed) vs personal/family (member portal) variants.
 */
class EnrollmentWelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $recipientName;

    public string $audience;

    public bool $isActive;

    public string $statusLabelEn;

    public string $statusLabelFr;

    public ?string $memberName;

    public ?string $planName;

    public ?string $organizationName;

    public ?string $enrolledAt;

    public ?string $coverageStartsAt;

    public ?string $expiresAt;

    public ?string $billingLabel;

    public ?string $renewalAt;

    /** @var list<string> */
    public array $dependents;

    public ?string $portalUrl;

    public ?string $whatsappUrl;

    public string $dispatchShortCode;

    public string $dispatchNatcom;

    public string $dispatchDigicel;

    public function __construct(
        public Membership $membership,
        string $recipientName,
    ) {
        $membership->loadMissing(['plan', 'members', 'dependents', 'company', 'accountUser']);

        $this->recipientName = $recipientName !== '' ? $recipientName : 'Member';
        $this->audience = $membership->company_id && ! $membership->account_user_id
            ? 'employee'
            : 'personal';
        $this->isActive = $membership->status === Membership::STATUS_ACTIVE;
        $this->statusLabelEn = $this->isActive ? 'Coverage active' : 'Pending';
        $this->statusLabelFr = $this->isActive ? 'Couverture active' : 'En attente';

        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
        $this->memberName = trim(($primary?->first_name ?? '').' '.($primary?->last_name ?? '')) ?: null;
        $this->planName = $membership->plan?->name;
        $this->organizationName = $membership->company?->name;

        $this->enrolledAt = $membership->enrollment_submitted_at?->format('Y-m-d · H:i');
        $start = $membership->activation_scheduled_at ?? $membership->coverage_starts_on;
        $this->coverageStartsAt = $start?->format('Y-m-d · H:i');
        $this->expiresAt = $membership->coverage_ends_on?->copy()->endOfDay()->format('Y-m-d · H:i')
            ?? $membership->coverage_ends_on?->format('Y-m-d');

        $interval = strtolower((string) ($membership->payment_billing_interval ?: $membership->plan?->billing_interval ?: ''));
        $this->billingLabel = match ($interval) {
            'yearly', 'annual', 'year' => 'Annual / Annuel',
            'monthly', 'month' => 'Monthly / Mensuel',
            'onetime', 'one_time' => 'One-time / Unique',
            default => $interval !== '' ? ucfirst($interval) : null,
        };
        $this->renewalAt = $membership->coverage_ends_on?->format('Y-m-d');

        $this->dependents = $membership->dependents
            ->filter(fn ($dep) => ($dep->relationship ?? '') !== 'visitor')
            ->map(fn ($dep) => trim($dep->first_name.' '.$dep->last_name))
            ->filter()
            ->values()
            ->all();

        $this->portalUrl = $this->audience === 'personal'
            ? route('customer.membership', [], true)
            : null;
        $this->whatsappUrl = MembershipLifecycleService::memberWhatsappGroupUrl();
        $this->dispatchShortCode = MembershipLifecycleService::dispatchShortCode();
        $this->dispatchNatcom = MembershipLifecycleService::dispatchNatcom();
        $this->dispatchDigicel = MembershipLifecycleService::dispatchDigicel();
    }

    public function envelope(): Envelope
    {
        $first = explode(' ', $this->recipientName)[0] ?: 'Member';

        return new Envelope(
            subject: 'Enrollment confirmed / Inscription confirmée — Welcome to HERO, '.$first.'!',
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'mail.membership.enrollment-welcome',
            text: 'mail.membership.enrollment-welcome-plain',
        );
    }
}
