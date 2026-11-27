<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Membership;
use App\Services\BusinessEnrollmentService;
use App\Support\PortalInvite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PortalInviteController extends Controller
{
    public function __construct(
        private readonly BusinessEnrollmentService $businessEnrollment,
    ) {}

    /**
     * Resend member portal invite with a fresh temporary password.
     */
    public function resendMembership(Request $request, Membership $membership): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $user = $membership->accountUser;
        if (! $user || ! $user->email) {
            return back()->withErrors([
                'invite' => 'This membership has no account holder email to invite.',
            ]);
        }

        $membership->loadMissing('plan');

        PortalInvite::sendMemberPortalInvite(
            user: $user,
            membershipNumber: (string) $membership->membership_number,
            planName: $membership->plan?->name,
            headline: 'Your membership portal invitation was resent — sign in with the new credentials below.',
            issueNewPassword: true,
        );

        return back()->with('status', 'Portal credentials resent to '.$user->email.'.');
    }

    /**
     * Resend B2B company HR owner portal invite.
     */
    public function resendCompany(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $owner = $this->businessEnrollment->resendOwnerInvite($company);

        return back()->with('status', 'Company portal credentials resent to '.$owner->email.'.');
    }

    /**
     * Reset HR person password for a company and email the new credentials.
     */
    public function resetCompanyPassword(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $request->validate([
            'password_mode' => ['required', 'in:generate,custom'],
            'password' => ['nullable', 'required_if:password_mode,custom', 'string', 'min:8', 'max:72', 'confirmed'],
        ]);

        $plain = $validated['password_mode'] === 'custom'
            ? (string) $validated['password']
            : null;

        $result = $this->businessEnrollment->resetOwnerPassword($company, $plain);

        return back()->with(
            'status',
            'Password reset for '.$result['owner']->name.'. New credentials emailed to '.$result['owner']->email.'.'
        );
    }
}
