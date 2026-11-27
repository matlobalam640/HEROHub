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
use App\Services\CompanyEmployeeCsvImportService;
use App\Services\CompanyEmployeeDraftService;
use App\Support\MembershipNumberGenerator;
use App\Support\PortalInvite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class EmployeeController extends Controller
{
    use ResolvesBusinessCompany;

    public function __construct(
        private CompanyBillingService $billingService,
        private CompanyEmployeeCsvImportService $employeeImportService,
        private CompanyEmployeeDraftService $draftService,
        private MembershipNumberGenerator $membershipNumberGenerator,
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

        $employeesQuery = Membership::query()
            ->with(['plan', 'members', 'accountUser'])
            ->where('company_id', $company->id)
            ->orderByDesc('id');

        if ($filter === 'active') {
            $employeesQuery->where('status', 'active');
        } elseif ($filter === 'inactive') {
            $employeesQuery->where('status', '!=', 'active');
        }

        $employees = $employeesQuery->get();

        return view('business.employees.index', [
            'company' => $company,
            'employees' => $employees,
            'filter' => $filter,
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

        return view('business.employees.pending', [
            'company' => $company,
            'plans' => $plans,
            'cart' => $cart,
            'drafts' => $cart['drafts'],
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
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'plan_id' => ['required', 'exists:plans,id'],
            'billing_interval' => ['required', 'in:yearly,monthly,onetime'],
        ]);

        $this->draftService->createDraft($company, $validated, $request->user());

        return redirect()->route('business.employees.create')
            ->with('status', 'Employee draft added. Pay the cart when ready to create accounts and send invites.');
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
            'date_of_birth' => ['required', 'date', 'before_or_equal:today'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'plan_id' => ['required', 'exists:plans,id'],
        ]);

        if (! $company->canAddEmployees(1)) {
            return back()
                ->withInput()
                ->withErrors(['email' => 'Company employee seat limit reached ('.$company->seat_limit.').']);
        }

        try {
            [$user, $userCreated] = $this->employeeImportService->resolveOrCreateEmployeeUser(
                strtolower(trim($validated['email'])),
                $validated['first_name'],
                $validated['last_name'],
            );
        } catch (ValidationException $e) {
            return back()->withInput()->withErrors($e->errors());
        }

        $membership = Membership::create([
            'membership_number' => $this->membershipNumberGenerator->nextImportNumber(),
            'plan_id' => (int) $validated['plan_id'],
            'account_user_id' => $user->id,
            'company_id' => $company->id,
            'partner_id' => null,
            'coverage_starts_on' => now(),
            'coverage_ends_on' => now()->addYear(),
            'auto_renew' => true,
            'status' => 'active',
            'billing_provider' => 'company',
        ]);

        Member::create([
            'membership_id' => $membership->id,
            'is_primary' => true,
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'date_of_birth' => $validated['date_of_birth'],
            'phone' => $validated['phone'] ?? null,
            'email' => strtolower(trim($validated['email'])),
            'qr_token' => (string) Str::uuid(),
        ]);

        PortalInvite::sendCredentialsInvite(
            user: $user,
            subject: 'Your HERO member portal invitation',
            headline: 'You have been enrolled by '.$company->name.'.',
            detailLines: [
                'Company: '.$company->name,
                'Membership #: '.$membership->membership_number,
            ],
            issueNewPassword: true,
            actionLabel: 'Sign in to the portal',
        );

        $this->billingService->recalculate($company);

        return redirect()->route('business.employees.index')->with(
            'status',
            $userCreated
                ? 'Employee added and portal invite emailed with a temporary password.'
                : 'Employee added and portal invite emailed with a new temporary password.'
        );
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
            'status' => ['required', 'in:active,inactive,expired,cancelled'],
        ]);

        $membership->update(['status' => $validated['status']]);
        $this->billingService->recalculate($company);

        return back()->with('status', 'Coverage status updated.');
    }

    /**
     * Resend member portal credentials (fresh temporary password), same as admin.
     */
    public function resendInvite(Request $request, Membership $membership): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }
        $this->authorizeMembershipForCompany($request, $membership, $company);

        $membership->loadMissing(['accountUser', 'plan']);
        $user = $membership->accountUser;
        if (! $user || ! $user->email) {
            return back()->withErrors([
                'invite' => 'This employee has no portal account email to invite.',
            ]);
        }

        PortalInvite::sendMemberPortalInvite(
            user: $user,
            membershipNumber: (string) $membership->membership_number,
            planName: $membership->plan?->name,
            headline: 'Your membership portal invitation was resent by '.$company->name.' — sign in with the new credentials below.',
            issueNewPassword: true,
        );

        return back()->with('status', 'Portal credentials resent to '.$user->email.'.');
    }
}
