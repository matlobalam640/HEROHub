<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
                    'coverageProfile',
                    'householdOrder.lines.plan',
                ])
                ->latest('created_at')
                ->orderByDesc('id'),
            'householdOrders' => fn ($q) => $q
                ->with(['lines.plan', 'lines.membership', 'createdBy', 'memberships', 'company'])
                ->latest('created_at')
                ->orderByDesc('id'),
        ]);

        $planChoicesByMembership = $user->memberships->mapWithKeys(
            fn ($membership) => [$membership->id => StaffMembershipController::planChoicesFor($membership)]
        );

        return view('portal.customer-show', [
            'customer' => $user,
            'memberships' => $user->memberships,
            'householdOrders' => $user->householdOrders,
            'planChoicesByMembership' => $planChoicesByMembership,
        ]);
    }

    /**
     * Update the customer portal account (name / email / phone on latest unpaid household payer).
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($user->hasRole('customer'), 404);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($user->id),
            ],
            'phone' => ['nullable', 'string', 'max:30'],
        ]);

        $email = strtolower(trim($validated['email']));
        $name = trim($validated['name']);
        $phone = isset($validated['phone']) ? trim((string) $validated['phone']) ?: null : null;

        $user->forceFill([
            'name' => $name,
            'email' => $email,
        ])->save();

        $order = $user->householdOrders()
            ->where(function ($q) {
                $q->where('status', 'draft')
                    ->orWhere(function ($inner) {
                        $inner->where('status', 'awaiting_payment')->whereNull('paid_at');
                    });
            })
            ->latest('id')
            ->first();

        if ($order) {
            $parts = preg_split('/\s+/', $name, 2) ?: [];
            $order->forceFill([
                'payer_first_name' => $parts[0] ?? $order->payer_first_name,
                'payer_last_name' => $parts[1] ?? ($order->payer_last_name ?: ''),
                'payer_email' => $email,
                'payer_phone' => $phone,
            ])->save();
        }

        return redirect()
            ->route('portal.customers.show', ['user' => $user, 'panel' => 'account'])
            ->with('status', 'Customer account updated.');
    }
}
