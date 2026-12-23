<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Services\UsaPaymentsMembershipCheckoutService;
use App\Services\WalkInEnrollmentService;
use App\Support\TcaTax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WalkInEnrollmentController extends Controller
{
    public const CHECKOUT_CACHE_PREFIX = 'admin_walk_in_checkout:';

    public function __construct(
        private readonly WalkInEnrollmentService $enrollmentService,
        private readonly UsaPaymentsMembershipCheckoutService $checkoutService,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $plans = Plan::query()
            ->whereIn('category', WalkInEnrollmentService::WALK_IN_PLAN_CATEGORIES)
            ->where('active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->sortBy(fn (Plan $plan) => sprintf(
                '%d-%04d-%s',
                array_search($plan->category, WalkInEnrollmentService::WALK_IN_PLAN_CATEGORIES, true) ?: 99,
                (int) $plan->sort_order,
                $plan->name,
            ))
            ->values();

        $checkoutService = $this->checkoutService;
        $planPricing = $plans->mapWithKeys(function (Plan $plan) use ($checkoutService) {
            $byInterval = [];
            foreach (['yearly', 'monthly', 'onetime'] as $interval) {
                $amounts = $checkoutService->checkoutAmounts($plan, $interval);
                if ($amounts !== null) {
                    $byInterval[$interval] = $amounts;
                }
            }

            return [(string) $plan->id => $byInterval];
        })->all();

        return view('admin.enrollment.index', [
            'plans' => $plans,
            'usaPaymentsEnabled' => UsaPaymentsMembershipCheckoutService::isEnabled(),
            'enrollmentResult' => $request->session()->get('walk_in_enrollment_result'),
            'prefill' => $this->customerPrefill($request),
            'taxRate' => TcaTax::configuredRate(),
            'planPricing' => $planPricing,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'interval' => ['nullable', 'in:onetime,monthly,yearly'],
            'payment_method' => ['required', 'in:usa_payments,manual,email_link'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_exempt' => ['sometimes', 'boolean'],
        ]);

        // Default taxed. Only admins may grant the rare tax-exempt exception.
        $validated['tax_exempt'] = $request->user()?->hasRole('admin') && $request->boolean('tax_exempt');
        if ($validated['tax_exempt']) {
            $validated['tax_exempt_set_by'] = (int) $request->user()->id;
        }
        $validated['discount_amount'] = \App\Support\EnrollmentTotalDiscount::normalize(
            isset($validated['discount_amount']) ? (string) $validated['discount_amount'] : null
        );

        $plan = Plan::query()
            ->whereKey($validated['plan_id'])
            ->whereIn('category', WalkInEnrollmentService::WALK_IN_PLAN_CATEGORIES)
            ->where('active', true)
            ->firstOrFail();

        $interval = $this->resolveInterval($plan, (string) ($validated['interval'] ?? ''));
        $amounts = $this->enrollmentService->requireAmounts(
            $plan,
            $interval,
            $validated['tax_exempt'],
            (float) $validated['discount_amount']
        );
        $taxNote = $validated['tax_exempt']
            ? 'tax exempt — TCA waived'
            : 'includes '.TcaTax::configuredPercentLabel().'% TCA tax';

        if ($validated['payment_method'] === 'email_link') {
            abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 422, 'USA Payments is not configured.');

            if (! $this->checkoutService->canCheckoutPlan($plan, $interval)) {
                return back()
                    ->withInput()
                    ->withErrors(['plan_id' => 'This plan is not available for online payment. Choose another option or plan.']);
            }

            $created = $this->enrollmentService->enrollWithEmailPaymentLink($validated, $interval);

            return redirect()
                ->route('admin.enrollment.index')
                ->with('walk_in_enrollment_result', [
                    'membership_id' => $created['membership']->id,
                    'membership_number' => $created['membership']->membership_number,
                    'member_name' => trim($validated['first_name'].' '.$validated['last_name']),
                    'email' => $validated['email'],
                    'payment_method' => 'email_link',
                    'amounts' => $created['amounts'],
                    'payment_url' => $created['payment_url'],
                    'tax_exempt' => $validated['tax_exempt'],
                ])
                ->with('status', 'Payment request emailed. Portal invite will send after the member pays online ('.$taxNote.').');
        }

        if ($validated['payment_method'] === 'usa_payments') {
            abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 422, 'USA Payments is not configured.');

            if (! $this->checkoutService->canCheckoutPlan($plan, $interval)) {
                return back()
                    ->withInput()
                    ->withErrors(['plan_id' => 'This plan is not available for USA Payments checkout. Choose manual payment, email link, or another plan.']);
            }

            $created = $this->enrollmentService->createPendingRetailEnrollment($validated, $interval, 'usa_payments');

            $token = $this->createCheckoutToken(
                membership: $created['membership'],
                plan: $created['plan'],
                interval: $interval,
                adminUserId: (int) $request->user()->id,
                userCreated: (bool) ($created['user_created'] ?? false),
            );

            return redirect()
                ->route('admin.enrollment.checkout', ['token' => $token])
                ->with('status', 'Member record created — collect card payment on this device ('.$taxNote.').');
        }

        $enrolled = $this->enrollmentService->enrollRetailWithManualPayment($validated, $interval);

        return redirect()
            ->route('admin.enrollment.index')
            ->with('walk_in_enrollment_result', [
                'membership_id' => $enrolled['membership']->id,
                'membership_number' => $enrolled['membership']->membership_number,
                'member_name' => trim($validated['first_name'].' '.$validated['last_name']),
                'email' => $validated['email'],
                'payment_method' => 'manual',
                'amounts' => $enrolled['amounts'],
                'tax_exempt' => $validated['tax_exempt'],
            ])
            ->with('status', 'Walk-in payment recorded for cash/check ('.$taxNote.'). The membership stays pending enrollment until the coverage form is submitted. Portal invite email sent.');
    }

    public function activateManual(Request $request, Membership $membership): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $result = $this->enrollmentService->activatePendingWithManualPayment($membership);

        return redirect()
            ->route('portal.membership.show', $result['membership'])
            ->with('status', 'Marked paid (cash/check). Membership is Pending Enrollment; portal credentials were emailed to '.$result['user']->email.'.');
    }

    public function resendPaymentLink(Request $request, Membership $membership): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($membership->enrollment_payment_method === 'email_link', 404);
        abort_unless(in_array($membership->status, ['inactive', 'pending_enrollment'], true), 422);

        $membership->loadMissing(['accountUser', 'plan']);
        abort_unless($membership->accountUser !== null, 422);

        $interval = (string) ($membership->payment_billing_interval ?: 'yearly');
        $amounts = [
            'base' => (float) $membership->payment_base_amount,
            'tax' => (float) $membership->payment_tax_amount,
            'total' => (float) $membership->payment_total_amount,
        ];
        if ($amounts['total'] <= 0) {
            $amounts = $this->enrollmentService->requireAmounts(
                $membership->plan,
                $interval,
                (bool) $membership->tax_exempt,
            );
        }

        $paymentUrl = $this->enrollmentService->issuePaymentLink($membership);
        $this->enrollmentService->sendPaymentLinkEmail(
            $membership->accountUser,
            $membership,
            $paymentUrl,
            $amounts,
        );

        return back()->with('status', 'Payment link emailed again to '.$membership->accountUser->email.'.');
    }

    public function checkout(Request $request, string $token): View|RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $payload = Cache::get(self::CHECKOUT_CACHE_PREFIX.$token);
        if (! is_array($payload) || (int) ($payload['admin_user_id'] ?? 0) !== (int) $request->user()->id) {
            return redirect()
                ->route('admin.enrollment.index')
                ->withErrors(['checkout' => 'This checkout link has expired. Start a new walk-in enrollment.']);
        }

        $membership = Membership::query()
            ->with(['plan', 'members'])
            ->find($payload['membership_id'] ?? null);
        $plan = Plan::query()->where('active', true)->find($payload['plan_id'] ?? null);
        $interval = (string) ($payload['interval'] ?? 'yearly');

        if (! $membership || ! $plan || ! $this->checkoutService->canCheckoutPlan($plan, $interval)) {
            return redirect()
                ->route('admin.enrollment.index')
                ->withErrors(['checkout' => 'This checkout session is no longer valid.']);
        }

        $amounts = $this->checkoutService->checkoutAmounts($plan, $interval, $membership);
        abort_unless($amounts !== null, 422);

        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();

        return view('admin.enrollment.checkout', [
            'membership' => $membership,
            'plan' => $plan,
            'interval' => $interval,
            'intervalLabel' => $this->intervalLabel($plan, $interval),
            'amounts' => $amounts,
            'taxLabel' => TcaTax::taxLineLabel(membership: $membership),
            'taxExempt' => (bool) $membership->tax_exempt,
            'token' => $token,
            'primary' => $primary,
            'prefillEmail' => $primary?->email,
        ]);
    }

    public function submitCheckout(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $validated = $request->validate([
            'token' => ['required', 'string', 'max:120'],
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

        $token = trim($validated['token']);
        $payload = Cache::pull(self::CHECKOUT_CACHE_PREFIX.$token);
        if (! is_array($payload) || (int) ($payload['admin_user_id'] ?? 0) !== (int) $request->user()->id) {
            abort(403, 'This checkout link has expired or was already used.');
        }

        $membership = Membership::query()
            ->with(['members', 'accountUser'])
            ->findOrFail($payload['membership_id']);
        $plan = Plan::query()->where('active', true)->findOrFail($payload['plan_id']);
        $interval = (string) $payload['interval'];
        $user = $membership->accountUser;

        abort_unless($user !== null, 422, 'The enrollment is missing a linked portal user.');

        $membership = $this->checkoutService->processCheckout(
            membership: $membership,
            plan: $plan,
            interval: $interval,
            user: $user,
            paymentToken: $validated['payment_token'],
            billingAddress: $validated,
        );

        $membership->forceFill([
            'enrollment_payment_method' => 'usa_payments',
            'payment_billing_interval' => $interval,
        ])->save();

        $this->enrollmentService->sendWalkInInvite($user, $membership);

        return redirect()
            ->route('admin.enrollment.index')
            ->with('walk_in_enrollment_result', [
                'membership_id' => $membership->id,
                'membership_number' => $membership->membership_number,
                'member_name' => trim($validated['first_name'].' '.$validated['last_name']),
                'email' => $validated['email'],
                'payment_method' => 'usa_payments',
                'amounts' => [
                    'base' => (float) $membership->payment_base_amount,
                    'discount' => (float) ($membership->payment_discount_amount ?? 0),
                    'tax' => (float) $membership->payment_tax_amount,
                    'total' => (float) $membership->payment_total_amount,
                ],
            ])
            ->with('status', 'Payment successful. Walk-in membership is Pending Enrollment. Portal invite email sent — member must complete coverage form.');
    }

    private function createCheckoutToken(
        Membership $membership,
        Plan $plan,
        string $interval,
        int $adminUserId,
        bool $userCreated = false,
    ): string {
        $token = Str::random(64);
        Cache::put(
            self::CHECKOUT_CACHE_PREFIX.$token,
            [
                'membership_id' => $membership->id,
                'plan_id' => $plan->id,
                'interval' => $interval,
                'admin_user_id' => $adminUserId,
                'user_created' => $userCreated,
            ],
            now()->addMinutes(30),
        );

        return $token;
    }

    private function resolveInterval(Plan $plan, string $requested): string
    {
        if ($plan->billing_interval === 'one_time') {
            return 'onetime';
        }

        if (in_array($requested, ['monthly', 'yearly'], true)) {
            return $requested;
        }

        if ($plan->billing_interval === 'monthly') {
            return 'monthly';
        }

        if ((float) ($plan->price_monthly ?? 0) > 0 && (float) ($plan->price ?? 0) <= 0) {
            return 'monthly';
        }

        return 'yearly';
    }

    private function intervalLabel(Plan $plan, string $interval): string
    {
        return match ($interval) {
            'monthly' => 'Monthly',
            'onetime' => 'One-time',
            default => 'Annual',
        };
    }

    /**
     * @return array{first_name: string, last_name: string, email: string, phone: string, customer_id: int}|null
     */
    private function customerPrefill(Request $request): ?array
    {
        $customerId = (int) $request->query('customer');
        if ($customerId < 1) {
            return null;
        }

        $customer = User::query()->with(['memberships.primaryMember'])->find($customerId);
        if (! $customer || ! $customer->hasRole('customer')) {
            return null;
        }

        $parts = preg_split('/\s+/', trim((string) $customer->name), 2) ?: [];
        $phone = $customer->memberships
            ->map(fn (Membership $membership) => $membership->primaryMember?->phone)
            ->filter()
            ->first();

        return [
            'customer_id' => $customer->id,
            'first_name' => (string) ($parts[0] ?? ''),
            'last_name' => (string) ($parts[1] ?? ''),
            'email' => (string) $customer->email,
            'phone' => (string) ($phone ?? ''),
        ];
    }
}
