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
use App\Support\MembershipCardPresenter;
use App\Support\MembershipNumberGenerator;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'position' => ['nullable', 'string', 'max:120'],
            'duty_station' => ['nullable', 'string', 'max:160'],
            'plan_id' => ['required', 'exists:plans,id'],
            'billing_interval' => ['required', 'in:yearly,monthly,onetime'],
        ]);

        $this->draftService->createDraft($company, $validated, $request->user());

        return redirect()->route('business.employees.create')
            ->with('status', 'Employee draft added. Pay the cart when ready to activate coverage (no employee portal invite).');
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
            'phone' => ['nullable', 'string', 'max:30'],
            'position' => ['nullable', 'string', 'max:120'],
            'duty_station' => ['nullable', 'string', 'max:160'],
            'plan_id' => ['required', 'exists:plans,id'],
            'billing_interval' => ['nullable', 'in:yearly,monthly,onetime'],
        ]);

        if (! $company->canAddEmployees(1)) {
            return back()
                ->withInput()
                ->withErrors(['first_name' => 'Company employee seat limit reached ('.$company->seat_limit.').']);
        }

        $plan = Plan::query()->whereKey((int) $validated['plan_id'])->where('active', true)->firstOrFail();
        $interval = strtolower((string) ($validated['billing_interval'] ?? 'yearly'));
        $starts = now()->startOfDay();
        $ends = $plan->coverageEndDateFrom($starts, $interval) ?? $starts->copy()->addYear();
        $email = strtolower(trim((string) ($validated['email'] ?? '')));

        $membership = Membership::create([
            'membership_number' => $this->membershipNumberGenerator->nextImportNumber(),
            'plan_id' => $plan->id,
            'account_user_id' => null,
            'company_id' => $company->id,
            'partner_id' => null,
            'coverage_starts_on' => $starts->toDateString(),
            'coverage_ends_on' => $ends->toDateString(),
            'auto_renew' => true,
            'status' => 'active',
            'billing_provider' => 'company',
        ]);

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

        $this->billingService->recalculate($company);

        return redirect()->route('business.employees.index')->with(
            'status',
            'Employee added. Download their membership card from the roster when needed.'
        );
    }

    public function edit(Request $request, Membership $membership): View|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }
        $this->authorizeMembershipForCompany($request, $membership, $company);

        $membership->loadMissing(['plan', 'members']);
        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
        if (! $primary) {
            return redirect()->route('business.employees.index')
                ->withErrors(['employee' => 'This membership has no primary member record to edit.']);
        }

        return view('business.employees.edit', [
            'company' => $company,
            'membership' => $membership,
            'member' => $primary,
        ]);
    }

    public function update(Request $request, Membership $membership): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')->withErrors(['company' => 'No company selected.']);
        }
        $this->authorizeMembershipForCompany($request, $membership, $company);

        $membership->loadMissing('members');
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
        ]);

        $email = strtolower(trim((string) ($validated['email'] ?? '')));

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

        return redirect()
            ->route('business.employees.index', ['coverage' => 'active'])
            ->with('status', 'Employee details updated for '.$primary->first_name.' '.$primary->last_name.'.');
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
            'status' => ['required', 'in:active,inactive,expired,cancelled'],
        ]);

        $membership->update(['status' => $validated['status']]);
        $this->billingService->recalculate($company);

        return back()->with('status', 'Coverage status updated.');
    }
}
