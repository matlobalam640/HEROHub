<?php

namespace App\Http\Controllers\Business;

use App\Http\Controllers\Business\Concerns\ResolvesBusinessCompany;
use App\Http\Controllers\Controller;
use App\Models\CompanyEmployeeDraft;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Plan;
use App\Services\BusinessPlanCheckoutService;
use App\Services\CompanyBillingService;
use App\Services\CompanyEmployeeDraftService;
use App\Services\CompanyPlanSeatService;
use App\Services\EmployeeEnrollmentInvitationService;
use App\Services\MembershipLifecycleService;
use App\Support\ListingSort;
use App\Support\MembershipCardPresenter;
use App\Support\MembershipNumberGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmployeeController extends Controller
{
    use ResolvesBusinessCompany;

    public function __construct(
        private CompanyBillingService $billingService,
        private CompanyEmployeeDraftService $draftService,
        private MembershipNumberGenerator $membershipNumberGenerator,
        private CompanyPlanSeatService $seatService,
        private EmployeeEnrollmentInvitationService $enrollmentInvitations,
        private MembershipLifecycleService $lifecycle,
    ) {}

    /**
     * Listed / activated employees roster.
     */
    public function index(Request $request): View|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available. Contact support to link your HR account to an organization.']);
        }

        $filter = (string) $request->query('coverage', 'all');
        if (! in_array($filter, ['all', 'active', 'inactive'], true)) {
            $filter = 'all';
        }
        $search = trim((string) $request->query('q', ''));

        $employeesQuery = Membership::query()
            ->with([
                'plan',
                'members',
                'accountUser',
                'coverageProfile',
                'enrollmentInvitations' => fn ($q) => $q->orderByDesc('id'),
            ])
            ->where('company_id', $company->id);

        if ($filter === 'active') {
            $employeesQuery->where('status', 'active');
        } elseif ($filter === 'inactive') {
            $employeesQuery->where('status', '!=', 'active');
        }

        if ($search !== '') {
            $like = '%'.$search.'%';
            $employeesQuery->where(function ($q) use ($like) {
                $q->where('membership_number', 'like', $like)
                    ->orWhere('status', 'like', $like)
                    ->orWhereHas('plan', fn ($p) => $p->where('name', 'like', $like)->orWhere('code', 'like', $like))
                    ->orWhereHas('accountUser', fn ($u) => $u->where('email', 'like', $like)->orWhere('name', 'like', $like))
                    ->orWhereHas('members', function ($m) use ($like) {
                        $m->where('first_name', 'like', $like)
                            ->orWhere('last_name', 'like', $like)
                            ->orWhere('email', 'like', $like)
                            ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like]);
                    });
            });
        }

        $listingSort = ListingSort::apply($employeesQuery, $request, [
            'membership_number' => 'membership_number',
            'status' => 'status',
            'created_at' => 'created_at',
            'id' => 'id',
        ], 'created_at', 'desc');

        $employees = $employeesQuery->get();

        return view('business.employees.index', [
            'company' => $company,
            'employees' => $employees,
            'filter' => $filter,
            'search' => $search,
            'listingSort' => $listingSort,
        ]);
    }

    /**
     * Add employee drafts + pay cart.
     */
    public function create(Request $request): View|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available. Contact support to link your HR account to an organization.']);
        }

        $plans = Plan::query()
            ->where('active', true)
            ->whereIn('category', BusinessPlanCheckoutService::ALLOWED_CATEGORIES)
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $cart = $this->draftService->cartSummary($company);
        $prepaidInventory = $this->seatService->inventory($company);
        $preferredPlanId = old('plan_id', $this->seatService->preferredPlanId($company));
        $preferredInterval = old('billing_interval', $this->seatService->preferredInterval($company));

        return view('business.employees.pending', [
            'company' => $company,
            'plans' => $plans,
            'cart' => $cart,
            'drafts' => $cart['drafts'],
            'prepaidInventory' => $prepaidInventory,
            'preferredPlanId' => $preferredPlanId,
            'preferredInterval' => $preferredInterval,
        ]);
    }

    public function storeDraft(Request $request): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'arrival_date' => ['nullable', 'date'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'position' => ['nullable', 'string', 'max:120'],
            'duty_station' => ['nullable', 'string', 'max:160'],
            'plan_id' => ['required', 'exists:plans,id'],
            'billing_interval' => ['required', 'in:yearly,monthly,onetime'],
        ]);

        $planId = (int) $validated['plan_id'];
        $interval = strtolower((string) $validated['billing_interval']);

        // Use website/prepaid inventory first — seat is consumed; employee still must submit enrollment form.
        if ($this->seatService->remaining($company, $planId, $interval) > 0) {
            $membership = $this->activateEmployeeFromPrepaid($company, $validated);

            return redirect()->route('business.employees.index')
                ->with('status', 'Employee seat reserved (Pending Enrollment). Send them their private enrollment form from the employee list. Membership #'.$membership->membership_number.'.');
        }

        $this->draftService->createDraft($company, $validated, $request->user());

        return redirect()->route('business.employees.create')
            ->with('status', 'No prepaid seats left for that plan — employee added to cart. Pay to purchase an additional seat.');
    }

    public function destroyDraft(Request $request, CompanyEmployeeDraft $draft): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }
        abort_unless($draft->company_id === $company->id, 404);

        $this->draftService->cancelDraft($draft);

        return redirect()->route('business.employees.create')->with('status', 'Employee draft removed.');
    }

    public function store(Request $request): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }

        // Prefer draft/cart flow when unpaid drafts already exist or company awaits payment.
        if ($company->isPendingPayment() || $this->draftService->pendingDrafts($company)->isNotEmpty()) {
            return $this->storeDraft($request);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:30'],
            'position' => ['nullable', 'string', 'max:120'],
            'duty_station' => ['nullable', 'string', 'max:160'],
            'plan_id' => ['required', 'exists:plans,id'],
            'billing_interval' => ['nullable', 'in:yearly,monthly,onetime'],
        ]);

        $planId = (int) $validated['plan_id'];
        $interval = strtolower((string) ($validated['billing_interval'] ?? $this->seatService->preferredInterval($company)));

        if ($this->seatService->remaining($company, $planId, $interval) > 0) {
            $membership = $this->activateEmployeeFromPrepaid($company, [
                ...$validated,
                'billing_interval' => $interval,
            ]);

            return redirect()->route('business.employees.index')->with(
                'status',
                'Employee seat reserved (Pending Enrollment). Send them their private enrollment form from the employee list. Membership #'.$membership->membership_number.'.'
            );
        }

        if (! $company->canAddEmployees(1)) {
            return back()
                ->withInput()
                ->withErrors(['first_name' => 'Company employee seat limit reached ('.$company->seat_limit.'). Add to cart to purchase more seats.']);
        }

        return $this->storeDraft($request);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function activateEmployeeFromPrepaid($company, array $validated): Membership
    {
        $plan = Plan::query()->whereKey((int) $validated['plan_id'])->where('active', true)->firstOrFail();
        $interval = strtolower((string) ($validated['billing_interval'] ?? 'yearly'));
        $email = strtolower(trim((string) ($validated['email'] ?? '')));
        $isShortTerm = (int) ($plan->coverage_days ?? 0) > 0
            || in_array($interval, ['onetime', 'one_time'], true);

        $membership = DB::transaction(function () use ($company, $plan, $interval, $email, $validated, $isShortTerm) {
            $this->seatService->consume($company, (int) $plan->id, $interval, 1);

            $membership = Membership::create([
                'membership_number' => $this->membershipNumberGenerator->nextImportNumber(),
                'plan_id' => $plan->id,
                'account_user_id' => null,
                'company_id' => $company->id,
                'partner_id' => null,
                'coverage_starts_on' => null,
                'coverage_ends_on' => null,
                'auto_renew' => ! $isShortTerm,
                'status' => Membership::STATUS_PENDING_ENROLLMENT,
                'billing_provider' => 'company',
                'payment_billing_interval' => $interval,
            ]);

            $this->lifecycle->markPaid($membership);

            Member::create([
                'membership_id' => $membership->id,
                'is_primary' => true,
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'date_of_birth' => $validated['date_of_birth'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'email' => $email !== '' ? $email : null,
                'position' => isset($validated['position']) ? (trim((string) $validated['position']) ?: null) : null,
                'duty_station' => isset($validated['duty_station']) ? (trim((string) $validated['duty_station']) ?: null) : null,
                'qr_token' => (string) Str::uuid(),
            ]);

            if (! empty($validated['arrival_date'])) {
                \App\Models\MembershipCoverageProfile::query()->updateOrCreate(
                    ['membership_id' => $membership->id],
                    ['preferred_coverage_start_date' => \Carbon\Carbon::parse($validated['arrival_date'])->toDateString()]
                );
            }

            return $membership->fresh(['members', 'plan']);
        });

        $this->billingService->recalculate($company->fresh());

        return $membership;
    }

    public function sendEnrollmentForm(Request $request, Membership $membership): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }
        $this->authorizeMembershipForCompany($request, $membership, $company);
        $membership->loadMissing(['plan', 'members']);

        if ($membership->enrollment_submitted_at) {
            return back()->withErrors(['enrollment' => 'This employee already submitted their enrollment form.']);
        }

        if ($membership->status !== Membership::STATUS_PENDING_ENROLLMENT) {
            return back()->withErrors(['enrollment' => 'Enrollment forms can only be sent for Pending Enrollment memberships.']);
        }

        if (! $membership->plan?->requiresPrivateEnrollmentInvitation()) {
            return back()->withErrors([
                'enrollment' => 'On-site and Mobile plans keep the existing workplace process and do not use private enrollment email links.',
            ]);
        }

        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
        $email = strtolower(trim((string) ($primary?->email ?? '')));
        if ($email === '') {
            return back()->withErrors([
                'enrollment' => 'Add the employee email first (Edit details → Correct email), then send or resend the enrollment form.',
            ]);
        }

        $result = $this->enrollmentInvitations->issueAndNotify($membership, $request->user());
        $url = $result['invitation']->enrollmentUrl();

        if ($result['emailed']) {
            return back()->with('status', 'Enrollment form emailed to the employee. Link: '.$url);
        }

        return back()->with('status', 'Enrollment link created (email delivery skipped): '.$url);
    }

    public function edit(Request $request, Membership $membership): View|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }
        $this->authorizeMembershipForCompany($request, $membership, $company);

        $membership->loadMissing(['plan', 'members', 'coverageProfile']);
        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
        if (! $primary) {
            return redirect()->route('business.employees.index')
                ->withErrors(['employee' => 'This membership has no primary member record to edit.']);
        }

        return view('business.employees.edit', [
            'company' => $company,
            'membership' => $membership,
            'member' => $primary,
            'profile' => $membership->coverageProfile,
        ]);
    }

    public function update(Request $request, Membership $membership): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }
        $this->authorizeMembershipForCompany($request, $membership, $company);

        $membership->loadMissing(['plan', 'members', 'coverageProfile']);
        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
        if (! $primary) {
            return back()->withErrors(['employee' => 'This membership has no primary member record to edit.']);
        }

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'gender' => ['nullable', 'string', 'max:30'],
            'position' => ['nullable', 'string', 'max:120'],
            'duty_station' => ['nullable', 'string', 'max:160'],
            'preferred_coverage_start_date' => ['nullable', 'date'],
            'resend_enrollment_form' => ['nullable', 'boolean'],
        ]);

        $email = strtolower(trim((string) ($validated['email'] ?? '')));
        $previousEmail = strtolower(trim((string) ($primary->email ?? '')));

        $primary->forceFill([
            'first_name' => trim($validated['first_name']),
            'last_name' => trim($validated['last_name']),
            'date_of_birth' => $validated['date_of_birth'] ?? null,
            'email' => $email !== '' ? $email : null,
            'phone' => isset($validated['phone']) ? (trim((string) $validated['phone']) ?: null) : null,
            'gender' => isset($validated['gender']) ? (trim((string) $validated['gender']) ?: null) : null,
            'position' => isset($validated['position']) ? (trim((string) $validated['position']) ?: null) : null,
            'duty_station' => isset($validated['duty_station']) ? (trim((string) $validated['duty_station']) ?: null) : null,
        ])->save();

        $canSchedule = in_array($membership->status, [
            Membership::STATUS_PENDING_ENROLLMENT,
            Membership::STATUS_PENDING_ACTIVATION,
            Membership::STATUS_SCHEDULED,
        ], true);
        if ($canSchedule && array_key_exists('preferred_coverage_start_date', $validated)) {
            $requested = $validated['preferred_coverage_start_date'] ?? null;
            $this->lifecycle->updateRequestedCoverageStart(
                $membership->fresh(['plan', 'members', 'coverageProfile', 'company']),
                $requested ? \Carbon\Carbon::parse($requested) : null
            );
            $membership->refresh();
        }

        $statusParts = ['Employee details updated for '.$primary->first_name.' '.$primary->last_name.'.'];

        $shouldResend = (bool) ($validated['resend_enrollment_form'] ?? false)
            || ($email !== '' && $email !== $previousEmail && $membership->plan?->requiresPrivateEnrollmentInvitation());

        if (
            $shouldResend
            && $membership->plan?->requiresPrivateEnrollmentInvitation()
            && $membership->status === Membership::STATUS_PENDING_ENROLLMENT
            && ! $membership->enrollment_submitted_at
        ) {
            if ($email === '') {
                return back()
                    ->withInput()
                    ->withErrors(['email' => 'Email is required to send or correct the private enrollment form.']);
            }

            $result = $this->enrollmentInvitations->issueAndNotify($membership->fresh(['plan', 'members', 'company']), $request->user());
            $statusParts[] = $result['emailed']
                ? 'Private enrollment form resent to '.$email.'.'
                : 'Enrollment link recreated: '.$result['invitation']->enrollmentUrl();
        }

        return redirect()
            ->route('business.employees.index')
            ->with('status', implode(' ', $statusParts));
    }

    public function downloadCard(Request $request, Membership $membership): Response|StreamedResponse|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }
        $this->authorizeMembershipForCompany($request, $membership, $company);

        $membership->loadMissing(['plan', 'members', 'company']);
        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
        if ($primary && ! $primary->qr_token) {
            $primary->forceFill(['qr_token' => (string) Str::uuid()])->save();
            $membership->load('members');
        }

        $card = MembershipCardPresenter::from($membership);
        $pdf = Pdf::loadView('customer.membership.card-pdf', ['card' => $card]);
        $pdf->setPaper('a4', 'portrait');

        $safeId = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $membership->membership_number) ?: 'membership';

        return $pdf->download('HERO-membership-card-'.$safeId.'.pdf');
    }

    public function destroy(Request $request, Membership $membership): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }
        $this->authorizeMembershipForCompany($request, $membership, $company);

        $membership->delete();
        $this->billingService->recalculate($company);

        return redirect()->route('business.employees.index')->with('status', 'Employee removed.');
    }

    public function updateStatus(Request $request, Membership $membership): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }
        $this->authorizeMembershipForCompany($request, $membership, $company);

        $validated = $request->validate([
            'status' => ['required', 'in:pending_enrollment,pending_activation,scheduled,active,inactive,expired,cancelled'],
        ]);

        $membership->update(['status' => $validated['status']]);
        $this->billingService->recalculate($company);

        return back()->with('status', 'Coverage status updated.');
    }
}
