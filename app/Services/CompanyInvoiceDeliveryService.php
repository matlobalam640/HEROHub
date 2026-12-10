<?php

namespace App\Services;

use App\Mail\Company\CompanyInvoiceMail;
use App\Models\Company;
use App\Models\CompanyPayment;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class CompanyInvoiceDeliveryService
{
    /**
     * Email the company invoice PDF to HR / billing contact.
     *
     * @return array{recipient: string, user: User}
     */
    public function sendToCompany(Company $company, CompanyPayment $payment): array
    {
        $company->loadMissing('ownerUser');
        $user = $company->ownerUser;
        $recipient = $company->billing_email ?: $user?->email;

        if (! $user || ! filled($recipient)) {
            throw ValidationException::withMessages([
                'invoice' => 'This company has no HR or billing email to send the invoice to.',
            ]);
        }

        $enrollment = OrganizationEnrollmentRequest::query()
            ->where('invoice_number', $payment->invoice_number)
            ->first();

        $planSummary = collect($enrollment?->plan_quantities ?? [])
            ->map(fn ($line) => ($line['code'] ?? $line['name'] ?? 'Plan').' × '.(int) ($line['qty'] ?? 0))
            ->filter()
            ->implode(', ');

        $payUrl = null;
        if ($payment->isDue()) {
            $payUrl = app(CompanyInvoicePaymentService::class)->ensurePaymentLink($payment);
            $payment->refresh();
        }

        Mail::to($recipient)->queue(new CompanyInvoiceMail(
            user: $user,
            company: $company,
            payment: $payment,
            subjectLine: 'HERO invoice '.$payment->invoice_number.' — '.$company->name,
            headline: 'Your HERO company invoice is ready.',
            detailLines: array_values(array_filter([
                'Company: '.$company->name,
                'Invoice #: '.$payment->invoice_number,
                'Status: '.ucfirst((string) $payment->status),
                $payment->due_at ? 'Due date: '.$payment->due_at->toFormattedDateString() : null,
                'Amount due: $'.number_format((float) $payment->amount, 2).' '.($payment->currency ?: 'USD'),
                $planSummary !== '' ? 'Plans: '.$planSummary : null,
                'A PDF copy of this invoice is attached.',
            ])),
            actionUrl: $payUrl ?: route('business.payments.index', [], true),
            actionLabel: $payUrl ? 'Pay invoice online' : 'View invoices in portal',
            footerNote: $payUrl
                ? 'Use the button above to pay this invoice securely — no portal login required. You can also sign in to the company portal later to manage employees.'
                : 'Sign in to the company portal to review payment options or upload wire/ACH proof of payment.',
        ));

        return [
            'recipient' => $recipient,
            'user' => $user,
        ];
    }
}
