<?php

namespace App\Http\Controllers\Business;

use App\Http\Controllers\Business\Concerns\ResolvesBusinessCompany;
use App\Http\Controllers\Controller;
use App\Services\BusinessPlanCheckoutService;
use App\Services\CompanyEmployeeDraftService;
use App\Services\UsaPaymentsMembershipCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlanCheckoutController extends Controller
{
    use ResolvesBusinessCompany;

    public function __construct(
        private readonly BusinessPlanCheckoutService $checkoutService,
        private readonly CompanyEmployeeDraftService $draftService,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is linked to your account.']);
        }

        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503, 'USA Payments is not configured.');

        try {
            $cart = $this->draftService->assertCartReady($company);
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()
                ->route('business.employees.create')
                ->withErrors($e->errors());
        }

        $owner = $request->user();

        return view('business.plan-checkout', [
            'company' => $company,
            'cart' => $cart,
            'owner' => $owner,
            'tokenizationKey' => config('usa_payments.tokenization_key'),
            'collectJsUrl' => config('usa_payments.collect_js_url'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is linked to your account.']);
        }

        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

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

        $result = $this->checkoutService->processCartCheckout(
            company: $company,
            owner: $request->user(),
            paymentToken: $validated['payment_token'],
            billingAddress: $validated,
        );

        return redirect()
            ->route('business.employees.index')
            ->with(
                'status',
                'Payment successful. '.$result['provisioned'].' employee(s) activated'
                .($result['invited'] > 0 ? ', '.$result['invited'].' invite(s) sent.' : '.')
            );
    }
}
