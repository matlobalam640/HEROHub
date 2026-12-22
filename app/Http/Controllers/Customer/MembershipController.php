<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Customer\MembershipUsaPaymentsCheckoutController;
use App\Models\Membership;
use App\Models\Plan;
use App\Services\MembershipSubscriptionCancellation;
use App\Services\StripeMembershipPlanChangeCheckoutService;
use App\Services\UsaPaymentsMembershipCheckoutService;
use App\Support\CoverageProfileRequirement;
use App\Support\DependentAgePolicy;
use App\Support\HouseholdDependentFormOptions;
use App\Support\HouseholdInvoicePdf;
use App\Support\InvoicePdfPresenter;
use App\Support\MembershipCardPresenter;
use App\Support\MembershipPaymentHistory;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MembershipController extends Controller
{
    public function show(Request $request)
    {
        $membership = $this->membershipFor($request);
        $householdMemberships = $membership
            ? CoverageProfileRequirement::householdMemberships($membership)
            : collect();

        $card = $membership ? MembershipCardPresenter::from($membership) : null;

        return view('customer.membership.show', [
            'membership' => $membership,
            'card' => $card,
            'householdMemberships' => $householdMemberships,
            'householdOrder' => $membership?->householdOrder,
        ]);
    }

    public function downloadCard(Request $request)
    {
        $membership = Membership::query()
            ->with(['plan', 'members'])
            ->where('account_user_id', $request->user()->id)
            ->orderByDesc('id')
            ->first();

        if (! $membership) {
            abort(404);
        }

        $card = MembershipCardPresenter::from($membership);

        $pdf = Pdf::loadView('customer.membership.card-pdf', ['card' => $card]);
        $pdf->setPaper('a4', 'portrait');

        $safeId = preg_replace('/[^A-Za-z0-9_-]+/', '-', $membership->membership_number) ?: 'membership';

        return $pdf->download('HERO-membership-card-'.$safeId.'.pdf');
    }

    public function updatePlan(Request $request): RedirectResponse
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);

        $validated = $request->validate([
            'plan_id' => ['required', 'exists:plans,id'],
            'interval' => ['nullable', 'in:monthly,yearly'],
        ]);

        $plan = Plan::query()->findOrFail((int) $validated['plan_id']);
        $interval = $validated['interval'] ?? null;
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            $interval = $membership->plan?->billing_interval === 'monthly' ? 'monthly' : 'yearly';
        }

        if ($plan->id === $membership->plan_id) {
            return back()->with('status', 'This is already your active plan.');
        }

        $redirect = $this->redirectToUsaPaymentsReviewIfEligible($request, $membership, $plan, $interval);
        if ($redirect !== null) {
            return $redirect;
        }

        $redirect = $this->redirectToStripePlanReviewIfEligible($request, $membership, $plan, $interval);
        if ($redirect !== null) {
            return $redirect;
        }

        $membership->update(['plan_id' => $plan->id]);

        return back()->with(
            'status',
            UsaPaymentsMembershipCheckoutService::isEnabled() || StripeMembershipPlanChangeCheckoutService::isEnabled()
                ? 'Plan updated in the portal only. Online checkout is not available for this plan or billing cycle.'
                : 'Plan updated in the portal. Card checkout is disabled — configure USA Payments or Stripe in your environment.'
        );
    }

    /**
     * Start Stripe plan change from catalog “Subscribe” links (same flow as the plan picker).
     */
    public function subscribeFromCatalog(Request $request, Plan $plan, string $interval): RedirectResponse
    {
        abort_unless($request->user()->hasAnyRole(['customer', 'business']), 403);

        $membership = $this->membershipFor($request);
        if (! $membership) {
            return redirect()->route('portal.plans.retail')
                ->with('status', 'You need an active membership on your account to subscribe from the catalog.');
        }

        abort_unless($plan->active, 404);

        $interval = strtolower($interval);
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            abort(404);
        }

        if ($plan->id === $membership->plan_id) {
            return redirect()->route('customer.membership.plan')
                ->with('status', 'This is already your active plan.');
        }

        $redirect = $this->redirectToUsaPaymentsReviewIfEligible($request, $membership, $plan, $interval);
        if ($redirect !== null) {
            return $redirect;
        }

        $redirect = $this->redirectToStripePlanReviewIfEligible($request, $membership, $plan, $interval);
        if ($redirect !== null) {
            return $redirect;
        }

        return redirect()->route('portal.plans.retail')
            ->with('status', 'Online payment is not available for this plan or billing cycle. Configure USA Payments or Stripe and ensure the plan has a USD price.');
    }

    private function redirectToUsaPaymentsReviewIfEligible(Request $request, Membership $membership, Plan $plan, string $interval): ?RedirectResponse
    {
        $checkoutService = app(UsaPaymentsMembershipCheckoutService::class);
        if (! UsaPaymentsMembershipCheckoutService::isEnabled()) {
            return null;
        }

        $interval = strtolower($interval);
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            return null;
        }

        if (! $checkoutService->canCheckoutPlan($plan, $interval)) {
            return null;
        }

        $token = MembershipUsaPaymentsCheckoutController::createReviewToken(
            $membership,
            $plan,
            $interval,
            (int) $request->user()->id
        );

        return redirect()->route('customer.membership.plan.usa-payments.review', ['token' => $token]);
    }

    private function redirectToStripePlanReviewIfEligible(Request $request, Membership $membership, Plan $plan, string $interval): ?RedirectResponse
    {
        if (! StripeMembershipPlanChangeCheckoutService::isEnabled()) {
            return null;
        }

        $interval = strtolower($interval);
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            return null;
        }

        if ($plan->unitAmountUsdForStripePlanChange($interval) === null) {
            return null;
        }

        $token = Str::random(64);
        Cache::put(
            StripeMembershipPlanChangeCheckoutService::REVIEW_CACHE_PREFIX.$token,
            [
                'membership_id' => $membership->id,
                'plan_id' => $plan->id,
                'interval' => $interval,
                'user_id' => $request->user()->id,
            ],
            now()->addMinutes(20)
        );

        return redirect()->route('customer.membership.plan.stripe.review', ['token' => $token]);
    }

    public function plan(Request $request)
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);

        $availablePlans = Plan::query()
            ->where('active', true)
            ->orderBy('category')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $stripePlanCheckoutEnabled = StripeMembershipPlanChangeCheckoutService::isEnabled();
        $usaPaymentsCheckoutEnabled = UsaPaymentsMembershipCheckoutService::isEnabled();

        return view('customer.membership.plan', [
            'membership' => $membership,
            'availablePlans' => $availablePlans,
            'stripePlanCheckoutEnabled' => $stripePlanCheckoutEnabled,
            'usaPaymentsCheckoutEnabled' => $usaPaymentsCheckoutEnabled,
        ]);
    }

    public function updateAutoRenew(Request $request): RedirectResponse
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);

        $validated = $request->validate([
            'auto_renew' => ['required', 'boolean'],
        ]);

        if (! $validated['auto_renew']) {
            return $this->cancelSubscription($request, app(MembershipSubscriptionCancellation::class));
        }

        $membership->update(['auto_renew' => true]);

        return back()->with('status', 'Auto-renew settings saved.');
    }

    public function cancelSubscription(Request $request, MembershipSubscriptionCancellation $cancellation): RedirectResponse
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);

        try {
            $cancellation->cancel($membership);
        } catch (\Illuminate\Validation\ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('status', 'Subscription cancelled. Auto-renew is off. Coverage stays active until the current end date.');
    }

    public function storeDependent(Request $request): RedirectResponse
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);
        abort_unless($membership->plan?->allowsFamilyDependents(), 403);

        $plan = $membership->plan;
        $dependentLimit = $plan->householdDependentLimit();
        $currentCount = $this->householdDependentCount($membership);

        if ($currentCount >= $dependentLimit) {
            return back()->withErrors([
                'first_name' => "Your plan allows up to {$dependentLimit} household member(s) in addition to the primary member ({$plan->householdMemberCapacity()} total on plan).",
            ]);
        }

        $validated = $request->validate(HouseholdDependentFormOptions::singleDependentValidationRules());

        $existingRelationships = $membership->dependents()
            ->where(function ($query) {
                $query->whereNull('relationship')
                    ->orWhere('relationship', '!=', 'visitor');
            })
            ->pluck('relationship')
            ->all();
        $existingRelationships[] = $validated['relationship'];
        HouseholdDependentFormOptions::assertFamilyDependents($existingRelationships, 'relationship');

        DependentAgePolicy::assertChildEligible(
            $validated['relationship'] ?? null,
            $validated['date_of_birth'] ?? null,
            null,
            'date_of_birth',
        );

        $membership->dependents()->create([
            'first_name' => trim($validated['first_name']),
            'last_name' => trim($validated['last_name']),
            'date_of_birth' => $validated['date_of_birth'],
            'gender' => $validated['gender'],
            'relationship' => trim($validated['relationship']),
        ]);

        return back()->with('status', 'Family member added.');
    }

    public function destroyDependent(Request $request, int $dependentId): RedirectResponse
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);
        abort_unless($membership->plan?->allowsFamilyDependents(), 403);

        $dependent = $membership->dependents()
            ->where('id', $dependentId)
            ->where(function ($q) {
                $q->whereNull('relationship')
                    ->orWhere('relationship', '!=', 'visitor');
            })
            ->firstOrFail();

        $dependent->delete();

        return back()->with('status', 'Family member removed.');
    }

    public function storeVisitor(Request $request): RedirectResponse
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $membership->dependents()->create([
            ...$validated,
            'relationship' => 'visitor',
        ]);

        return back()->with('status', 'Short-term visitor coverage added.');
    }

    public function destroyVisitor(Request $request, int $dependentId): RedirectResponse
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);

        $visitor = $membership->dependents()
            ->where('id', $dependentId)
            ->where('relationship', 'visitor')
            ->firstOrFail();

        $visitor->delete();

        return back()->with('status', 'Visitor coverage removed.');
    }

    public function downloadInvoice(Request $request, string $invoiceRef)
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);

        $payments = MembershipPaymentHistory::for($membership);
        $invoice = $payments->firstWhere('invoice', $invoiceRef);
        abort_unless($invoice, 404);

        $pdf = Pdf::loadView('customer.membership.invoice-pdf', [
            'membership' => $membership,
            'invoice' => $invoice,
            'brand' => InvoicePdfPresenter::brand(),
            'memberName' => InvoicePdfPresenter::memberName($membership),
        ]);
        $pdf->setPaper('a4', 'portrait');

        return $pdf->download('HERO-invoice-'.$invoiceRef.'.pdf');
    }

    public function downloadHouseholdInvoice(Request $request)
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership?->household_order_id, 404);

        $order = $membership->householdOrder()->with(['lines.plan', 'lines.membership', 'memberships.members', 'accountUser'])->first();
        abort_unless($order && (int) $order->account_user_id === (int) $request->user()->id, 404);

        return HouseholdInvoicePdf::download($order);
    }

    public function payments(Request $request)
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);

        $search = trim((string) $request->query('q', ''));
        $needle = mb_strtolower($search);

        $payments = MembershipPaymentHistory::for($membership)
            ->map(fn (array $row) => [
                'invoice' => $row['invoice'],
                'period' => $row['period'],
                'paid_at' => $row['paid_at_label'],
                'amount' => $row['amount_label'],
                'status' => $row['status'],
                'description' => $row['description'],
                'method' => $row['method'],
                'provider_reference' => $row['provider_reference'],
            ])
            ->when($needle !== '', function ($rows) use ($needle) {
                return $rows->filter(function (array $payment) use ($needle) {
                    $haystack = mb_strtolower(implode(' ', [
                        (string) ($payment['invoice'] ?? ''),
                        (string) ($payment['description'] ?? ''),
                        (string) ($payment['status'] ?? ''),
                        (string) ($payment['method'] ?? ''),
                        (string) ($payment['provider_reference'] ?? ''),
                        (string) ($payment['period'] ?? ''),
                    ]));

                    return str_contains($haystack, $needle);
                })->values();
            });

        return view('customer.membership.payments', [
            'membership' => $membership,
            'payments' => $payments,
            'search' => $search,
        ]);
    }

    public function visitorCoverage(Request $request)
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);

        $visitors = $membership->dependents
            ->where('relationship', 'visitor')
            ->values();

        return view('customer.membership.visitor-coverage', [
            'membership' => $membership,
            'visitors' => $visitors,
        ]);
    }

    public function familyMembers(Request $request)
    {
        $membership = $this->membershipFor($request);
        abort_unless($membership, 404);
        abort_unless($membership->plan?->allowsFamilyDependents(), 404);

        $plan = $membership->plan;
        $familyDependents = $membership->dependents
            ->filter(fn ($dep) => ($dep->relationship ?? '') !== 'visitor')
            ->values();
        $dependentCount = $familyDependents->count();
        $dependentLimit = $plan->householdDependentLimit();
        $planCapacity = $plan->householdMemberCapacity();
        $includedDependentLimit = $plan->includedDependentLimit();
        $includedPlanCapacity = $plan->includedMemberCapacity();

        return view('customer.membership.family-members', [
            'membership' => $membership,
            'familyDependents' => $familyDependents,
            'dependentCount' => $dependentCount,
            'dependentLimit' => $dependentLimit,
            'planCapacity' => $planCapacity,
            'includedDependentLimit' => $includedDependentLimit,
            'includedPlanCapacity' => $includedPlanCapacity,
            'canAddMoreDependents' => $dependentCount < $dependentLimit,
            'genderOptionKeys' => HouseholdDependentFormOptions::genderOptionKeys(),
            'relationshipOptionKeys' => HouseholdDependentFormOptions::relationshipOptionKeys(),
            'spouseAlreadyAdded' => $familyDependents->contains(fn ($dep) => strtolower((string) $dep->relationship) === 'spouse'),
        ]);
    }

    private function householdDependentCount(Membership $membership): int
    {
        return $membership->dependents()
            ->where(function ($query) {
                $query->whereNull('relationship')
                    ->orWhere('relationship', '!=', 'visitor');
            })
            ->count();
    }

    private function membershipFor(Request $request): ?Membership
    {
        $preferredId = $request->integer('membership') ?: (int) $request->session()->get('active_membership_id');
        $membership = Membership::query()
            ->with(['plan', 'members', 'dependents', 'company', 'householdOrder.lines.plan'])
            ->where('account_user_id', $request->user()->id)
            ->when($preferredId, fn ($q) => $q->whereKey($preferredId))
            ->orderByDesc('id')
            ->first();

        if (! $membership && $preferredId) {
            $membership = Membership::query()
                ->with(['plan', 'members', 'dependents', 'company', 'householdOrder.lines.plan'])
                ->where('account_user_id', $request->user()->id)
                ->orderByDesc('id')
                ->first();
        }

        if ($membership) {
            $request->session()->put('active_membership_id', $membership->id);
        }

        return $membership;
    }

}
