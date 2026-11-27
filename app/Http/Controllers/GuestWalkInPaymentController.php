<?php

namespace App\Http\Controllers;

use App\Services\UsaPaymentsMembershipCheckoutService;
use App\Services\WalkInEnrollmentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class GuestWalkInPaymentController extends Controller
{
    public function __construct(
        private readonly WalkInEnrollmentService $enrollmentService,
        private readonly UsaPaymentsMembershipCheckoutService $checkoutService,
    ) {}

    public function show(string $token): View|RedirectResponse
    {
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $membership = $this->enrollmentService->findPayableByToken($token);
        if (! $membership) {
            return view('walk-in.pay-expired');
        }

        if (in_array($membership->status, [
            \App\Models\Membership::STATUS_ACTIVE,
            \App\Models\Membership::STATUS_PENDING_ENROLLMENT,
            \App\Models\Membership::STATUS_PENDING_ACTIVATION,
            \App\Models\Membership::STATUS_SCHEDULED,
        ], true) && $membership->paid_at) {
            return view('walk-in.pay-already-paid', compact('membership'));
        }

        $plan = $membership->plan;
        $interval = (string) ($membership->payment_billing_interval ?: 'yearly');
        abort_unless($plan && $this->checkoutService->canCheckoutPlan($plan, $interval), 422);

        $amounts = [
            'base' => (float) ($membership->payment_base_amount ?: 0),
            'tax' => (float) ($membership->payment_tax_amount ?: 0),
            'total' => (float) ($membership->payment_total_amount ?: 0),
        ];
        if ($amounts['total'] <= 0) {
            $amounts = $this->checkoutService->checkoutAmounts($plan, $interval, $membership);
        }
        abort_unless($amounts !== null, 422);

        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();

        return view('walk-in.pay', [
            'membership' => $membership,
            'plan' => $plan,
            'interval' => $interval,
            'intervalLabel' => match ($interval) {
                'monthly' => 'Monthly',
                'onetime' => 'One-time',
                default => 'Annual',
            },
            'amounts' => $amounts,
            'taxLabel' => \App\Support\TcaTax::taxLineLabel(membership: $membership),
            'taxExempt' => (bool) $membership->tax_exempt,
            'token' => $token,
            'primary' => $primary,
            'prefillEmail' => $primary?->email ?? $membership->accountUser?->email,
        ]);
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $membership = $this->enrollmentService->findPayableByToken($token);
        if (! $membership || ($membership->paid_at && $membership->status !== \App\Models\Membership::STATUS_INACTIVE)) {
            return redirect()
                ->route('walk-in.pay.show', ['token' => $token])
                ->withErrors(['payment' => 'This payment link is no longer valid.']);
        }

        $validated = $request->validate([
            'payment_token' => ['required', 'string', 'max:500'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'company' => ['nullable', 'string', 'max:120'],
            'industry' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'country' => ['required', 'string', 'max:80'],
            'state' => ['required', 'string', 'max:80'],
            'street' => ['required', 'string', 'max:160'],
            'city' => ['required', 'string', 'max:80'],
            'zip_code' => ['required', 'string', 'max:20'],
        ]);

        $user = $membership->accountUser;
        abort_unless($user !== null, 422);
        $plan = $membership->plan;
        abort_unless($plan !== null, 422);
        $interval = (string) ($membership->payment_billing_interval ?: 'yearly');

        $membership = $this->checkoutService->processCheckout(
            membership: $membership,
            plan: $plan,
            interval: $interval,
            user: $user,
            paymentToken: $validated['payment_token'],
            billingAddress: $validated,
        );

        $amounts = $this->checkoutService->checkoutAmounts($plan, $interval, $membership);
        $membership->forceFill([
            'enrollment_payment_method' => 'email_link',
            'payment_base_amount' => $amounts['base'] ?? $membership->payment_base_amount,
            'payment_tax_amount' => $amounts['tax'] ?? $membership->payment_tax_amount,
            'payment_total_amount' => $amounts['total'] ?? $membership->payment_total_amount,
            'payment_link_token' => null,
            'payment_link_expires_at' => null,
        ])->save();

        $this->enrollmentService->sendWalkInInvite($user, $membership);

        return redirect()
            ->route('walk-in.pay.success', ['membership' => $membership->membership_number]);
    }

    public function success(string $membership): View
    {
        return view('walk-in.pay-success', [
            'membershipNumber' => $membership,
        ]);
    }
}
