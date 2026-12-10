<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HouseholdOrder;
use App\Models\Plan;
use App\Services\HouseholdEnrollmentService;
use App\Services\UsaPaymentsMembershipCheckoutService;
use App\Support\DependentAgePolicy;
use App\Support\TcaTax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HouseholdEnrollmentController extends Controller
{
    public const CHECKOUT_CACHE_PREFIX = 'admin_household_checkout:';

    public function __construct(
        private readonly HouseholdEnrollmentService $enrollmentService,
        private readonly UsaPaymentsMembershipCheckoutService $checkoutService,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $plans = Plan::query()
            ->whereIn('category', \App\Services\WalkInEnrollmentService::WALK_IN_PLAN_CATEGORIES)
            ->where('active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->values();

        $planPricing = $plans->mapWithKeys(function (Plan $plan) {
            $byInterval = [];
            foreach (['yearly', 'monthly', 'onetime'] as $interval) {
                $amounts = $this->checkoutService->checkoutAmounts($plan, $interval);
                if ($amounts !== null) {
                    $byInterval[$interval] = $amounts;
                }
            }

            return [(string) $plan->id => $byInterval];
        })->all();

        $planMeta = $plans->mapWithKeys(function (Plan $plan) {
            return [(string) $plan->id => [
                'id' => $plan->id,
                'name' => $plan->name,
                'code' => $plan->code,
                'category' => $plan->category,
                'is_family' => $plan->allowsFamilyDependents() || $plan->coverageFormVariant() === 'family',
                'capacity' => $plan->householdMemberCapacity(),
                'billing_interval' => $plan->billing_interval,
                'label' => $plan->toPortalSelectOption(true)['label'] ?? $plan->name,
            ]];
        })->all();

        return view('admin.household-enrollment.index', [
            'plans' => $plans,
            'planPricing' => $planPricing,
            'planMeta' => $planMeta,
            'usaPaymentsEnabled' => UsaPaymentsMembershipCheckoutService::isEnabled(),
            'taxRate' => TcaTax::configuredRate(),
            'maxChildAge' => DependentAgePolicy::MAX_CHILD_AGE,
            'enrollmentResult' => $request->session()->get('household_enrollment_result'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $request->validate([
            'payer_first_name' => ['required', 'string', 'max:80'],
            'payer_last_name' => ['required', 'string', 'max:80'],
            'payer_email' => ['required', 'email', 'max:255'],
            'payer_phone' => ['nullable', 'string', 'max:30'],
            'payment_method' => ['required', 'in:usa_payments,manual,email_link'],
            'tax_exempt' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.plan_id' => ['required', 'integer', 'exists:plans,id'],
            'lines.*.billing_interval' => ['nullable', 'in:monthly,yearly,onetime'],
            'lines.*.auto_renew' => ['sometimes', 'boolean'],
            'lines.*.covered_people' => ['required', 'array', 'min:1'],
            'lines.*.covered_people.*.first_name' => ['required', 'string', 'max:80'],
            'lines.*.covered_people.*.last_name' => ['required', 'string', 'max:80'],
            'lines.*.covered_people.*.date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'lines.*.covered_people.*.gender' => ['nullable', 'string', 'max:40'],
            'lines.*.covered_people.*.relationship' => ['nullable', 'string', 'max:40'],
            'lines.*.covered_people.*.role' => ['nullable', 'string', 'max:40'],
            'lines.*.covered_people.*.is_primary' => ['sometimes', 'boolean'],
            'lines.*.covered_people.*.phone' => ['nullable', 'string', 'max:30'],
            'lines.*.covered_people.*.email' => ['nullable', 'email', 'max:255'],
        ]);

        $validated['tax_exempt'] = $request->user()?->hasRole('admin') && $request->boolean('tax_exempt');
        if ($validated['tax_exempt']) {
            $validated['tax_exempt_set_by'] = (int) $request->user()->id;
        }
        $validated['created_by'] = (int) $request->user()->id;

        // Normalize auto_renew checkboxes (unchecked lines omit the field).
        foreach ($validated['lines'] as $i => $line) {
            $validated['lines'][$i]['auto_renew'] = $request->boolean("lines.$i.auto_renew");
        }

        $result = $this->enrollmentService->submit($validated);
        $order = $result['order'];
        $taxNote = $validated['tax_exempt']
            ? 'tax exempt — TCA waived'
            : 'includes '.TcaTax::configuredPercentLabel().'% TCA tax';

        if ($validated['payment_method'] === 'email_link') {
            return redirect()
                ->route('admin.household-enrollment.index')
                ->with('household_enrollment_result', [
                    'order_id' => $order->id,
                    'reference' => $order->reference,
                    'payer_name' => $order->payerFullName(),
                    'email' => $order->payer_email,
                    'payment_method' => 'email_link',
                    'amounts' => [
                        'base' => (float) $order->subtotal,
                        'tax' => (float) $order->tax_amount,
                        'total' => (float) $order->total_amount,
                    ],
                    'line_count' => $order->lines->count(),
                    'payment_url' => $result['payment_url'] ?? null,
                    'tax_exempt' => $validated['tax_exempt'],
                ])
                ->with('status', 'Household payment link emailed. Memberships activate after payment ('.$taxNote.').');
        }

        if ($validated['payment_method'] === 'usa_payments') {
            $token = Str::random(40);
            Cache::put(self::CHECKOUT_CACHE_PREFIX.$token, [
                'order_id' => $order->id,
                'admin_user_id' => (int) $request->user()->id,
            ], now()->addHours(2));

            return redirect()
                ->route('admin.household-enrollment.checkout', ['token' => $token])
                ->with('status', 'Household package ready — collect card payment on this device ('.$taxNote.').');
        }

        return redirect()
            ->route('admin.household-enrollment.index')
            ->with('household_enrollment_result', [
                'order_id' => $order->id,
                'reference' => $order->reference,
                'payer_name' => $order->payerFullName(),
                'email' => $order->payer_email,
                'payment_method' => 'manual',
                'amounts' => [
                    'base' => (float) $order->subtotal,
                    'tax' => (float) $order->tax_amount,
                    'total' => (float) $order->total_amount,
                ],
                'line_count' => $order->lines->count(),
                'membership_ids' => $order->memberships->pluck('id')->all(),
                'tax_exempt' => $validated['tax_exempt'],
            ])
            ->with('status', 'Household package activated for cash/check ('.$taxNote.'). Portal invite emailed.');
    }

    public function checkout(Request $request, string $token): View|RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $payload = Cache::get(self::CHECKOUT_CACHE_PREFIX.$token);
        if (! is_array($payload) || (int) ($payload['admin_user_id'] ?? 0) !== (int) $request->user()->id) {
            return redirect()
                ->route('admin.household-enrollment.index')
                ->withErrors(['checkout' => 'This checkout link has expired. Start a new household enrollment.']);
        }

        $order = HouseholdOrder::query()
            ->with(['lines.plan', 'accountUser'])
            ->find($payload['order_id'] ?? null);

        if (! $order || $order->isPaid()) {
            return redirect()
                ->route('admin.household-enrollment.index')
                ->withErrors(['checkout' => 'This checkout session is no longer valid.']);
        }

        return view('admin.household-enrollment.checkout', [
            'order' => $order,
            'token' => $token,
            'amounts' => [
                'base' => (float) $order->subtotal,
                'tax' => (float) $order->tax_amount,
                'total' => (float) $order->total_amount,
            ],
            'taxLabel' => $order->tax_exempt
                ? 'Tax exempt'
                : ('TCA ('.TcaTax::configuredPercentLabel().'%)'),
            'taxExempt' => (bool) $order->tax_exempt,
            'prefillEmail' => $order->payer_email,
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

        $order = HouseholdOrder::query()->with(['lines.plan', 'accountUser'])->findOrFail($payload['order_id']);

        $order = $this->enrollmentService->processCardPayment($order, $validated['payment_token'], $validated);

        return redirect()
            ->route('admin.household-enrollment.index')
            ->with('household_enrollment_result', [
                'order_id' => $order->id,
                'reference' => $order->reference,
                'payer_name' => $order->payerFullName(),
                'email' => $order->payer_email,
                'payment_method' => 'usa_payments',
                'amounts' => [
                    'base' => (float) $order->subtotal,
                    'tax' => (float) $order->tax_amount,
                    'total' => (float) $order->total_amount,
                ],
                'line_count' => $order->lines->count(),
                'membership_ids' => $order->memberships->pluck('id')->all(),
                'tax_exempt' => (bool) $order->tax_exempt,
            ])
            ->with('status', 'Household card payment collected. Portal invite emailed.');
    }

    public function resendPaymentLink(Request $request, HouseholdOrder $householdOrder): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($householdOrder->payment_method === 'email_link', 404);
        abort_unless($householdOrder->isAwaitingPayment() || $householdOrder->status === HouseholdOrder::STATUS_AWAITING_PAYMENT, 422);

        $url = $this->enrollmentService->issuePaymentLink($householdOrder);
        $this->enrollmentService->sendPaymentLinkEmail(
            $householdOrder->fresh(['lines.plan', 'accountUser']),
            $url,
        );

        return back()->with('status', 'Payment link emailed again to '.$householdOrder->payer_email.'.');
    }
}
