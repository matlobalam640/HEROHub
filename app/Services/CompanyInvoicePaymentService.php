<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyPayment;
use App\Models\User;
use App\Services\UsaPayments\UsaPaymentsSubscriptionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CompanyInvoicePaymentService
{
    public const PAYMENT_LINK_TTL_DAYS = 30;

    public function __construct(
        private readonly UsaPaymentsSubscriptionService $gateway = new UsaPaymentsSubscriptionService(),
    ) {}

    public function findDueInvoice(Company $company, string $invoiceNumber): CompanyPayment
    {
        $payment = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->where('invoice_number', $invoiceNumber)
            ->firstOrFail();

        if (! $payment->isDue()) {
            throw ValidationException::withMessages([
                'invoice' => 'This invoice is already paid or is not payable.',
            ]);
        }

        return $payment;
    }

    public function issuePaymentLink(CompanyPayment $payment): string
    {
        if (! $payment->isDue()) {
            throw ValidationException::withMessages([
                'invoice' => 'Only due invoices can receive a payment link.',
            ]);
        }

        $expiresAt = $payment->due_at && $payment->due_at->isFuture()
            ? $payment->due_at->copy()
            : now()->addDays(self::PAYMENT_LINK_TTL_DAYS);

        $token = Str::random(64);
        $payment->forceFill([
            'payment_link_token' => $token,
            'payment_link_expires_at' => $expiresAt,
        ])->save();

        return route('company.pay.show', ['token' => $token], true);
    }

    /**
     * Ensure a due invoice has a guest payment URL (creates/refreshes token when missing or expired).
     */
    public function ensurePaymentLink(CompanyPayment $payment): ?string
    {
        if (! $payment->isDue()) {
            return null;
        }

        if ($payment->paymentUrl() && ! $payment->paymentLinkIsExpired()) {
            return $payment->paymentUrl();
        }

        return $this->issuePaymentLink($payment);
    }

    public function findPayableByToken(string $token): ?CompanyPayment
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        $payment = CompanyPayment::query()
            ->with(['company.ownerUser'])
            ->where('payment_link_token', $token)
            ->where('status', CompanyPayment::STATUS_DUE)
            ->first();

        if (! $payment) {
            return null;
        }

        if ($payment->paymentLinkIsExpired()) {
            return null;
        }

        return $payment;
    }

    /**
     * Charge a due company invoice with a one-time USA Payments card sale.
     *
     * @param  array<string, mixed>  $billingAddress
     */
    public function payWithCard(
        Company $company,
        ?User $payer,
        CompanyPayment $payment,
        string $paymentToken,
        array $billingAddress,
    ): CompanyPayment {
        if ((int) $payment->company_id !== (int) $company->id) {
            abort(404);
        }

        if (! $payment->isDue()) {
            throw ValidationException::withMessages([
                'invoice' => 'This invoice is already paid.',
            ]);
        }

        if (! UsaPaymentsMembershipCheckoutService::isEnabled()) {
            throw ValidationException::withMessages([
                'payment' => 'USA Payments is not configured.',
            ]);
        }

        $firstName = trim((string) ($billingAddress['first_name'] ?? ''));
        $lastName = trim((string) ($billingAddress['last_name'] ?? ''));
        $fallbackEmail = $payer?->email
            ?: $company->billing_email
            ?: $company->ownerUser?->email
            ?: '';
        $email = strtolower(trim((string) ($billingAddress['email'] ?? $fallbackEmail)));
        if ($firstName === '' || $lastName === '' || $email === '') {
            throw ValidationException::withMessages([
                'first_name' => 'Billing name and email are required.',
            ]);
        }

        $amount = (float) $payment->amount;
        $tax = (float) ($payment->tax ?? 0);

        $response = $this->gateway->sale(
            token: $paymentToken,
            email: $email,
            firstName: $firstName,
            lastName: $lastName,
            amount: $amount,
            tax: $tax,
            description: $company->name.' — invoice '.$payment->invoice_number,
            orderId: $payment->invoice_number,
        );

        $parsed = $response->getParsedResponse();
        if (! $response->isApproved()) {
            Log::warning('Company invoice USA Payments sale declined.', [
                'company_id' => $company->id,
                'invoice_number' => $payment->invoice_number,
                'response_code' => $parsed['response_code'] ?? null,
            ]);

            throw ValidationException::withMessages([
                'payment' => $parsed['response_code_text'] ?: 'Payment was declined. Please check your card details and try again.',
            ]);
        }

        $reference = trim((string) ($parsed['transactionid'] ?? $parsed['subscription_id'] ?? ''));
        if ($reference === '') {
            $reference = 'usa-inv-'.Str::uuid()->toString();
        }

        return DB::transaction(function () use ($payment, $reference) {
            $locked = CompanyPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isDue()) {
                throw ValidationException::withMessages([
                    'invoice' => 'This invoice was paid by another request.',
                ]);
            }

            $locked->forceFill([
                'status' => CompanyPayment::STATUS_PAID,
                'provider' => CompanyPayment::PROVIDER_USA_PAYMENTS,
                'provider_reference' => $reference,
                'paid_at' => now(),
                'payment_link_token' => null,
                'payment_link_expires_at' => null,
            ])->save();

            $paid = $locked->fresh();
            app(OrganizationEnrollmentRequestService::class)->syncLeadPaidFromInvoice($paid);
            app(CompanyEmployeeDraftService::class)->settlePaidCartInvoice($paid);

            return $paid->fresh();
        });
    }

    /**
     * HR marks a due invoice as paid via wire/ACH and uploads proof of payment.
     */
    public function markPaidWithReceipt(
        Company $company,
        CompanyPayment $payment,
        UploadedFile $receipt,
        ?string $reference = null,
        ?string $notes = null,
    ): CompanyPayment {
        if ((int) $payment->company_id !== (int) $company->id) {
            abort(404);
        }

        if (! $payment->isDue()) {
            throw ValidationException::withMessages([
                'invoice' => 'This invoice is already paid.',
            ]);
        }

        $path = $receipt->store('company-invoice-receipts/'.$company->id, 'local');

        try {
            return DB::transaction(function () use ($payment, $path, $reference, $notes) {
                $locked = CompanyPayment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if (! $locked->isDue()) {
                    throw ValidationException::withMessages([
                        'invoice' => 'This invoice was paid by another request.',
                    ]);
                }

                $locked->forceFill([
                    'status' => CompanyPayment::STATUS_PAID,
                    'provider' => CompanyPayment::PROVIDER_WIRE,
                    'provider_reference' => $reference ? Str::limit(trim($reference), 120, '') : null,
                    'receipt_path' => $path,
                    'payment_notes' => $notes ? Str::limit(trim($notes), 500, '') : null,
                    'paid_at' => now(),
                    'payment_link_token' => null,
                    'payment_link_expires_at' => null,
                ])->save();

                $paid = $locked->fresh();
                app(OrganizationEnrollmentRequestService::class)->syncLeadPaidFromInvoice($paid);
                app(CompanyEmployeeDraftService::class)->settlePaidCartInvoice($paid);

                return $paid->fresh();
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }
    }
}
