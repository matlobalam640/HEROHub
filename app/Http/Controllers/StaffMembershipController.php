<?php

namespace App\Http\Controllers;

use App\Models\Membership;
use App\Support\MembershipPaymentHistory;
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
}
