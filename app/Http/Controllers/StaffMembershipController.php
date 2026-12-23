<?php

namespace App\Http\Controllers;

use App\Models\HouseholdOrderLine;
use App\Models\Membership;
use App\Models\Plan;
use App\Services\MembershipLifecycleService;
use App\Services\MembershipSubscriptionCancellation;
use App\Support\MembershipPaymentHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StaffMembershipController extends Controller
{
    public function show(Membership $membership): View
    {
        $membership->load(['plan', 'company', 'accountUser', 'members', 'dependents', 'coverageProfile']);

        $coveredPeople = collect();

        foreach ($membership->members->sortByDesc('is_primary') as $member) {
            $coveredPeople->push([
                'name' => trim($member->first_name.' '.$member->last_name) ?: '—',
                'dob' => $member->date_of_birth,
                'sex' => $member->gender,
                'role' => $member->is_primary ? 'Primary' : 'Member',
            ]);
        }

        foreach ($membership->dependents->sortBy('id') as $dependent) {
            $relationship = trim((string) ($dependent->relationship ?? ''));
            $coveredPeople->push([
                'name' => trim($dependent->first_name.' '.$dependent->last_name) ?: '—',
                'dob' => $dependent->date_of_birth,
                'sex' => $dependent->gender,
                'role' => $relationship !== '' ? ucfirst($relationship) : 'Dependent',
            ]);
        }

        return view('portal.membership-show', [
            'membership' => $membership,
            'coveredPeople' => $coveredPeople,
            'paymentHistory' => MembershipPaymentHistory::for($membership),
            'coverageProfile' => $membership->coverageProfile,
            'planChoices' => self::planChoicesFor($membership),
        ]);
    }

    /**
     * Active plans staff can assign to this membership.
     *
     * @return Collection<int, Plan>
     */
    public static function planChoicesFor(Membership $membership): Collection
    {
        $membership->loadMissing('plan');

        $query = Plan::query()->where('active', true);
        if ($membership->company_id || $membership->plan?->isBusinessCategory()) {
            $query->whereIn('category', ['business', 'corporate']);
        } else {
            $query->where('category', 'retail');
        }

        $plans = $query
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        if ($membership->plan && ! $plans->contains('id', $membership->plan->id)) {
            $plans->prepend($membership->plan);
        }

        return $plans->values();
    }

    public function updatePlan(Request $request, Membership $membership): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'return_to' => ['nullable', 'in:customer,membership'],
        ]);

        if (! $membership->planIsEditable()) {
            return $this->planChangeRedirect($request, $membership)
                ->withErrors(['plan_id' => 'This plan is locked. Cancel the membership, then add a new membership for this customer.']);
        }

        $plan = Plan::query()->findOrFail((int) $validated['plan_id']);
        $choices = self::planChoicesFor($membership);
        $allowed = $choices->contains(fn (Plan $choice) => (int) $choice->id === (int) $plan->id)
            && ($plan->active || (int) $plan->id === (int) $membership->plan_id);

        if (! $allowed) {
            return $this->planChangeRedirect($request, $membership)
                ->withErrors(['plan_id' => 'Choose an active plan that matches this membership.']);
        }

        if ((int) $plan->id === (int) $membership->plan_id) {
            return $this->planChangeRedirect($request, $membership)
                ->with('status', 'This membership is already on '.$plan->name.'.');
        }

        $interval = in_array($plan->billing_interval, ['monthly', 'yearly'], true)
            ? $plan->billing_interval
            : $membership->payment_billing_interval;

        $membership->forceFill([
            'plan_id' => $plan->id,
            'payment_billing_interval' => $interval,
        ])->save();

        HouseholdOrderLine::query()
            ->where('membership_id', $membership->id)
            ->update([
                'plan_id' => $plan->id,
                'billing_interval' => $interval,
            ]);

        $membership->load(['members', 'dependents']);
        $covered = $membership->members->count() + $membership->dependents->count();
        $status = 'Plan updated to '.$plan->name.'. Card subscription and past payments were not changed.';
        if ($plan->max_members && $covered > (int) $plan->max_members) {
            $status .= ' This membership covers '.$covered.' people, and '.$plan->name.' allows up to '.$plan->max_members.'.';
        }

        return $this->planChangeRedirect($request, $membership)->with('status', $status);
    }

    private function planChangeRedirect(Request $request, Membership $membership): RedirectResponse
    {
        if ($request->input('return_to') === 'customer' && $membership->account_user_id) {
            return redirect()->route('portal.customers.show', $membership->account_user_id);
        }

        return redirect()->route('portal.membership.show', $membership);
    }

    public function resendActivationEmail(Request $request, Membership $membership, MembershipLifecycleService $lifecycle): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($membership->status === Membership::STATUS_ACTIVE, 422);

        $membership->loadMissing(['plan', 'members', 'dependents', 'company', 'accountUser']);
        if ($this->activationRecipientEmail($membership) === '') {
            return back()->withErrors([
                'activation' => 'This membership has no email address for the activation email.',
            ]);
        }

        $lifecycle->sendActivationEmail($membership);

        return back()->with('status', 'Activation email sent to '.$this->activationRecipientEmail($membership).'.');
    }

    public function cancelMembership(Request $request, Membership $membership, MembershipSubscriptionCancellation $cancellation): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $request->validate([
            'return_to' => ['nullable', 'in:customer,membership'],
        ]);

        try {
            $cancellation->cancelMembership($membership);
        } catch (ValidationException $exception) {
            return $this->planChangeRedirect($request, $membership)->withErrors($exception->errors());
        }

        $message = 'Membership cancelled. Coverage has ended. Add a new membership for this customer to start a different plan.';

        return $this->planChangeRedirect($request, $membership)->with('status', $message);
    }

    public function cancelSubscription(Request $request, Membership $membership, MembershipSubscriptionCancellation $cancellation): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        try {
            $cancellation->cancel($membership);
        } catch (ValidationException $exception) {
            return back()->withErrors($exception->errors());
        }

        return back()->with('status', 'Subscription cancelled. Auto-renew is off. Coverage stays active until the current end date.');
    }

    private function activationRecipientEmail(Membership $membership): string
    {
        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();

        if ($membership->company_id && ! $membership->accountUser) {
            return strtolower(trim((string) ($primary?->email ?? '')));
        }

        return strtolower(trim((string) ($membership->accountUser?->email ?: $primary?->email ?: '')));
    }
}
