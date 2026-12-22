<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Services\MembershipLifecycleService;
use App\Services\MembershipSubscriptionCancellation;
use App\Support\MembershipPaymentHistory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
        ]);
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
