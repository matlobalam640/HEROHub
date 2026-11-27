<?php

namespace App\Http\Controllers;

use App\Services\OrganizationEnrollmentRequestService;
use App\Services\UsaPaymentsMembershipCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GuestOrganizationEnrollmentPaymentController extends Controller
{
    public function __construct(
        private readonly OrganizationEnrollmentRequestService $enrollmentService,
    ) {}

    public function show(string $token): View|RedirectResponse
    {
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $request = $this->enrollmentService->findPayableByToken($token);
        if (! $request) {
            $paid = \App\Models\OrganizationEnrollmentRequest::query()
                ->where('payment_token', $token)
                ->where('payment_status', 'paid')
                ->first();

            if ($paid) {
                return redirect()->route('public.organization-enrollment.thanks', $paid->reference);
            }

            return view('public.organization-enrollment-pay-expired');
        }

        $nameParts = preg_split('/\s+/', trim($request->contact_name), 2) ?: [];

        return view('public.organization-enrollment-pay', [
            'enrollment' => $request,
            'token' => $token,
            'taxLabel' => \App\Support\TcaTax::taxLineLabel(),
            'prefill' => [
                'first_name' => $nameParts[0] ?? '',
                'last_name' => $nameParts[1] ?? '',
                'email' => $request->contact_email,
                'phone' => $request->contact_phone,
                'company' => $request->company_name,
                'industry' => $request->industry,
            ],
        ]);
    }

    public function submit(Request $httpRequest, string $token): RedirectResponse
    {
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $enrollment = $this->enrollmentService->findPayableByToken($token);
        if (! $enrollment) {
            return redirect()
                ->route('public.organization-enrollment.pay.show', ['token' => $token])
                ->withErrors(['payment' => 'This payment link is no longer valid.']);
        }

        $validated = $httpRequest->validate([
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

        $result = $this->enrollmentService->completePayment(
            $enrollment,
            $validated['payment_token'],
            $validated,
        );

        return redirect()
            ->route('public.organization-enrollment.thanks', $result['request']->reference)
            ->with('status', 'Payment received. Your company portal invite is on the way.');
    }
}
