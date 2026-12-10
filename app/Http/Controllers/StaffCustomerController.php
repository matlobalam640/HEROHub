<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StaffCustomerController extends Controller
{
    /**
     * Admin/dispatch customer account detail (portal account holder).
     */
    public function show(Request $request, User $user): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($user->hasRole('customer'), 404);

        $user->load([
            'memberships' => fn ($q) => $q
                ->with([
                    'plan',
                    'company',
                    'partner',
                    'primaryMember',
                    'members',
                    'dependents',
                    'householdOrder.lines.plan',
                ])
                ->latest('created_at')
                ->orderByDesc('id'),
            'householdOrders' => fn ($q) => $q
                ->with(['lines.plan', 'lines.membership', 'createdBy'])
                ->latest('created_at')
                ->orderByDesc('id'),
        ]);

        return view('portal.customer-show', [
            'customer' => $user,
            'memberships' => $user->memberships,
            'householdOrders' => $user->householdOrders,
        ]);
    }
}
