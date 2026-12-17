<?php

namespace App\Http\Controllers;

use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipCoverageProfile;
use App\Models\MembershipEnrollmentInvitation;
use App\Services\EmployeeEnrollmentInvitationService;
use App\Services\MembershipLifecycleService;
use App\Support\CoverageProfileRequirement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class GuestEmployeeEnrollmentController extends Controller
{
    public function __construct(
        private EmployeeEnrollmentInvitationService $invitations,
        private MembershipLifecycleService $lifecycle,
    ) {}

    public function show(string $token): View|RedirectResponse
    {
        $invitation = $this->invitations->findOpenByToken($token);
        if (! $invitation) {
            $any = $this->invitations->findByTokenIncludingConsumed($token);
            if ($any?->consumed_at && $any->membership?->enrollment_submitted_at) {
                return redirect()->route('employee.enrollment.success', ['token' => $token]);
            }

            return view('employee-enrollment.invalid', [
                'reason' => $this->invalidReason($any),
            ]);
        }

        $membership = $invitation->membership;
        abort_unless($membership, 404);
        $membership->loadMissing(['plan', 'members', 'company', 'coverageProfile', 'dependents']);

        if ($membership->enrollment_submitted_at) {
            $this->invitations->consume($invitation);

            return redirect()->route('employee.enrollment.success', ['token' => $token]);
        }

        return view('employee-enrollment.form', $this->formViewData($invitation, $membership));
    }

    public function update(Request $request, string $token): RedirectResponse
    {
        $invitation = $this->invitations->findOpenByToken($token);
        if (! $invitation) {
            return redirect()
                ->route('employee.enrollment.show', ['token' => $token])
                ->withErrors(['form' => 'This enrollment link is invalid, expired, or already used. Ask your HR administrator for a new link.']);
        }

        $membership = $invitation->membership;
        abort_unless($membership && (int) $membership->company_id === (int) $invitation->company_id, 404);

        // Employees cannot change plan / company assignment via the form.
        abort_unless($membership->status === Membership::STATUS_PENDING_ENROLLMENT, 422);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'gender' => ['required', 'string', 'in:female,male,other,prefer_not_to_say'],
            'phone' => ['required', 'string', 'max:30'],
            'email' => ['required', 'email', 'max:120'],
            'id_number' => ['required', 'string', 'max:80'],
            'country' => ['required', 'string', 'max:80'],
            'city' => ['required', 'string', 'max:80'],
            'newsletter_opt_in' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($membership, $validated, $invitation) {
            $primary = Member::query()->firstOrNew([
                'membership_id' => $membership->id,
                'is_primary' => true,
            ]);

            $email = strtolower(trim((string) $validated['email']));

            $primary->fill([
                'first_name' => trim($validated['first_name']),
                'last_name' => trim($validated['last_name']),
                'date_of_birth' => $validated['date_of_birth'],
                'gender' => $validated['gender'],
                'phone' => trim($validated['phone']),
                'email' => $email !== '' ? $email : null,
                'id_number' => trim($validated['id_number']),
                'country' => trim($validated['country']),
                'city' => trim($validated['city']),
            ]);
            if (! $primary->qr_token) {
                $primary->qr_token = (string) \Illuminate\Support\Str::uuid();
            }
            $primary->save();

            // Spec v2: form recipients cannot choose the requested start — HR/owner sets it.
            // Newsletter preference is optional and never blocks enrollment.
            MembershipCoverageProfile::query()->updateOrCreate(
                ['membership_id' => $membership->id],
                [
                    'notes' => $this->appendNewsletterPreferenceNote(
                        $membership->coverageProfile?->notes,
                        (bool) ($validated['newsletter_opt_in'] ?? false),
                    ),
                ]
            );

            $fresh = $membership->fresh(['plan', 'members', 'dependents', 'coverageProfile', 'company']);
            $this->lifecycle->markEnrollmentSubmitted($fresh);
            $this->invitations->consume($invitation);
        });

        return redirect()
            ->route('employee.enrollment.success', ['token' => $token])
            ->with('status', 'Enrollment submitted successfully.');
    }

    public function success(string $token): View
    {
        $invitation = $this->invitations->findByTokenIncludingConsumed($token);
        abort_unless($invitation, 404);

        $membership = $invitation->membership;
        abort_unless($membership, 404);
        $membership->loadMissing(['plan', 'members', 'company', 'dependents']);

        // Only show success for the intended membership after a real submission (or consumed invite).
        abort_unless(
            $invitation->consumed_at || $membership->enrollment_submitted_at,
            404
        );

        $primary = CoverageProfileRequirement::primaryMember($membership);
        $dependents = CoverageProfileRequirement::householdDependents($membership);

        return view('employee-enrollment.success', [
            'invitation' => $invitation,
            'membership' => $membership,
            'company' => $membership->company,
            'primary' => $primary,
            'dependents' => $dependents,
            'lifecycle' => $this->lifecycle,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function formViewData(MembershipEnrollmentInvitation $invitation, Membership $membership): array
    {
        $primary = CoverageProfileRequirement::primaryMember($membership);

        return [
            'invitation' => $invitation,
            'membership' => $membership,
            'company' => $membership->company,
            'plan' => $membership->plan,
            'primary' => $primary,
            'profile' => $membership->coverageProfile,
            'dependents' => CoverageProfileRequirement::householdDependents($membership),
            'genderOptionKeys' => [
                'female' => 'female',
                'male' => 'male',
                'other' => 'other',
                'prefer_not_to_say' => 'prefer_not_to_say',
            ],
            'token' => $invitation->token,
        ];
    }

    private function invalidReason(?MembershipEnrollmentInvitation $invitation): string
    {
        if (! $invitation) {
            return 'This enrollment link is not valid.';
        }
        if ($invitation->revoked_at) {
            return 'This enrollment link was replaced. Ask your HR administrator for the latest link.';
        }
        if ($invitation->expires_at?->isPast()) {
            return 'This enrollment link has expired. Ask your HR administrator to send a new one.';
        }

        return 'This enrollment link cannot be used.';
    }

    private function appendNewsletterPreferenceNote(?string $existingNotes, bool $optIn): ?string
    {
        $stamp = now()->toIso8601String();
        $line = $optIn
            ? '[newsletter_opt_in=yes @ '.$stamp.']'
            : '[newsletter_opt_in=no @ '.$stamp.']';
        $existing = trim((string) $existingNotes);
        if ($existing === '') {
            return $line;
        }

        // Replace prior newsletter preference stamps; keep other notes.
        $cleaned = trim((string) preg_replace('/\[newsletter_opt_in=(yes|no) @[^\]]+\]/', '', $existing));

        return trim($cleaned."\n".$line);
    }
}
