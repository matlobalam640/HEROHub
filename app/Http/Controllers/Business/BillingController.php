<?php

namespace App\Http\Controllers\Business;

use App\Http\Controllers\Business\Concerns\ResolvesBusinessCompany;
use App\Http\Controllers\Controller;
use App\Services\CompanyBillingService;
use App\Services\UsaPayments\UsaPaymentsSubscriptionService;
use App\Services\UsaPaymentsMembershipCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BillingController extends Controller
{
    use ResolvesBusinessCompany;

    public function __construct(
        private CompanyBillingService $billingService
    ) {}

    public function edit(Request $request): View|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

        $this->billingService->recalculate($company);
        $company->refresh();

        $owner = $request->user();
        $nameParts = preg_split('/\s+/', trim((string) ($owner?->name ?? '')), 2) ?: [];

        return view('business.billing.edit', [
            'company' => $company,
            'owner' => $owner,
            'defaultFirstName' => $company->billing_contact_first_name ?: ($nameParts[0] ?? ''),
            'defaultLastName' => $company->billing_contact_last_name ?: ($nameParts[1] ?? ''),
            'usaPaymentsEnabled' => UsaPaymentsMembershipCheckoutService::isEnabled(),
            'tokenizationKey' => config('usa_payments.tokenization_key'),
            'collectJsUrl' => config('usa_payments.collect_js_url'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }

        $validated = $request->validate([
            'billing_email' => ['required', 'email', 'max:255'],
            'billing_contact_first_name' => ['required', 'string', 'max:80'],
            'billing_contact_last_name' => ['required', 'string', 'max:80'],
            'billing_phone' => ['required', 'string', 'max:40'],
            'country' => ['required', 'string', 'max:80'],
            'billing_state' => ['required', 'string', 'max:80'],
            'city' => ['required', 'string', 'max:80'],
            'address_line1' => ['required', 'string', 'max:160'],
            'postal_code' => ['required', 'string', 'max:20'],
            'billing_per_employee_override' => ['nullable', 'numeric', 'min:0'],
            'payment_token' => ['nullable', 'string', 'max:500'],
            'card_last4' => ['nullable', 'string', 'max:4'],
            'card_exp' => ['nullable', 'string', 'max:7'],
            'card_brand' => ['nullable', 'string', 'max:40'],
        ]);

        $company->forceFill([
            'billing_email' => strtolower(trim($validated['billing_email'])),
            'billing_contact_first_name' => trim($validated['billing_contact_first_name']),
            'billing_contact_last_name' => trim($validated['billing_contact_last_name']),
            'billing_phone' => trim($validated['billing_phone']),
            'country' => trim($validated['country']),
            'billing_state' => trim($validated['billing_state']),
            'city' => trim($validated['city']),
            'address_line1' => trim($validated['address_line1']),
            'postal_code' => trim($validated['postal_code']),
            'billing_per_employee_override' => isset($validated['billing_per_employee_override']) && $validated['billing_per_employee_override'] !== '' && $validated['billing_per_employee_override'] !== null
                ? $validated['billing_per_employee_override']
                : null,
        ])->save();

        $token = trim((string) ($validated['payment_token'] ?? ''));
        if ($token !== '') {
            $this->saveCompanyCard($company, $token, $validated);
        }

        $this->billingService->recalculate($company->fresh());

        $status = 'Billing information saved.';
        if ($token !== '') {
            $status = 'Billing information and card details saved.';
        }

        return redirect()->route('business.billing.edit')->with('status', $status);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function saveCompanyCard($company, string $paymentToken, array $validated): void
    {
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $subscriptionId = trim((string) ($company->billing_subscription_id ?? ''));
        if ($subscriptionId !== '' && ($company->billing_provider ?? null) === 'usa_payments') {
            $response = app(UsaPaymentsSubscriptionService::class)
                ->updateSubscriptionPaymentMethod($subscriptionId, $paymentToken);
            $parsed = $response->getParsedResponse();

            if (! $response->isApproved()) {
                Log::warning('Company billing card update declined.', [
                    'company_id' => $company->id,
                    'subscription_id' => $subscriptionId,
                    'response_code' => $parsed['response_code'] ?? null,
                ]);

                throw ValidationException::withMessages([
                    'payment' => $parsed['response_code_text'] ?: 'Could not update the card on file. Please check the details and try again.',
                ]);
            }
        }

        $last4 = preg_replace('/\D+/', '', (string) ($validated['card_last4'] ?? '')) ?: null;
        if ($last4 !== null) {
            $last4 = substr($last4, -4);
        }

        $company->forceFill([
            'billing_provider' => $company->billing_provider ?: 'usa_payments',
            'billing_card_last4' => $last4,
            'billing_card_exp' => trim((string) ($validated['card_exp'] ?? '')) ?: null,
            'billing_card_brand' => trim((string) ($validated['card_brand'] ?? '')) ?: null,
            'billing_card_updated_at' => now(),
        ])->save();
    }
}
