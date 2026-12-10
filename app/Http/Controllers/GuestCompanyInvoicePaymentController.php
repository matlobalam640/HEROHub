<?php

namespace App\Http\Controllers;

use App\Models\CompanyPayment;
use App\Services\CompanyInvoicePaymentService;
use App\Services\UsaPaymentsMembershipCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GuestCompanyInvoicePaymentController extends Controller
{
    public function __construct(
        private readonly CompanyInvoicePaymentService $invoicePayments,
    ) {}

    public function show(string $token): View|RedirectResponse
    {
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $payment = $this->invoicePayments->findPayableByToken($token);
        if (! $payment) {
            $paid = CompanyPayment::query()
                ->with('company')
                ->where('payment_link_token', $token)
                ->where('status', CompanyPayment::STATUS_PAID)
                ->first();

            if ($paid) {
                return view('company.pay-already-paid', [
                    'payment' => $paid,
                    'company' => $paid->company,
                ]);
            }

            return view('company.pay-expired');
        }

        $company = $payment->company;
        abort_unless($company !== null, 404);

        $owner = $company->ownerUser;
        $nameParts = preg_split('/\s+/', trim((string) ($owner?->name ?? '')), 2) ?: [];

        return view('company.pay', [
            'company' => $company,
            'payment' => $payment,
            'token' => $token,
            'taxLabel' => \App\Support\TcaTax::taxLineLabel(),
            'prefill' => [
                'first_name' => $nameParts[0] ?? '',
                'last_name' => $nameParts[1] ?? '',
                'email' => $company->billing_email ?: $owner?->email,
                'phone' => $company->phone,
            ],
            'tokenizationKey' => config('usa_payments.tokenization_key'),
            'collectJsUrl' => config('usa_payments.collect_js_url'),
        ]);
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $payment = $this->invoicePayments->findPayableByToken($token);
        if (! $payment) {
            return redirect()
                ->route('company.pay.show', ['token' => $token])
                ->withErrors(['payment' => 'This payment link is no longer valid.']);
        }

        $company = $payment->company;
        abort_unless($company !== null, 404);

        $validated = $request->validate([
            'payment_token' => ['required', 'string', 'max:500'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'country' => ['required', 'string', 'max:80'],
            'state' => ['required', 'string', 'max:80'],
            'street' => ['required', 'string', 'max:160'],
            'city' => ['required', 'string', 'max:80'],
            'zip_code' => ['required', 'string', 'max:20'],
        ]);

        $this->invoicePayments->payWithCard(
            company: $company,
            payer: $company->ownerUser,
            payment: $payment,
            paymentToken: $validated['payment_token'],
            billingAddress: $validated,
        );

        return redirect()
            ->route('company.pay.success', ['invoiceNumber' => $payment->invoice_number])
            ->with('status', 'Payment received for invoice '.$payment->invoice_number.'.');
    }

    public function success(string $invoiceNumber): View
    {
        $payment = CompanyPayment::query()
            ->with('company')
            ->where('invoice_number', $invoiceNumber)
            ->where('status', CompanyPayment::STATUS_PAID)
            ->firstOrFail();

        return view('company.pay-success', [
            'payment' => $payment,
            'company' => $payment->company,
        ]);
    }
}
