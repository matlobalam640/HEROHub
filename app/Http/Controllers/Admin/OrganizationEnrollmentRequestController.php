<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\User;
use App\Services\OrganizationEnrollmentRequestService;
use App\Support\ListingPerPage;
use App\Support\ListingSort;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OrganizationEnrollmentRequestController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $segment = $request->query('segment');
        $search = trim((string) $request->query('q', ''));

        // Org leads = wire/check inquiries (card checkouts create the HR portal after payment, not a sales lead).
        $rowsQuery = OrganizationEnrollmentRequest::query()
            ->with('partner')
            ->where(function ($q) {
                $q->where('payment_preference', OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE)
                    ->orWhereNull('payment_preference')
                    ->orWhere('source', 'portal');
            })
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($segment, fn ($q) => $q->where('segment', $segment))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('reference', 'like', $like)
                        ->orWhere('company_name', 'like', $like)
                        ->orWhere('contact_name', 'like', $like)
                        ->orWhere('contact_email', 'like', $like)
                        ->orWhere('contact_phone', 'like', $like)
                        ->orWhereHas('partner', fn ($p) => $p->where('name', 'like', $like));
                });
            });

        $listingSort = ListingSort::apply($rowsQuery, $request, [
            'reference' => 'reference',
            'company' => 'company_name',
            'segment' => 'segment',
            'contact' => 'contact_name',
            'payment' => 'payment_status',
            'status' => 'status',
            'created_at' => 'created_at',
            'id' => 'id',
        ], 'created_at', 'desc');

        $perPage = ListingPerPage::resolve($request, 25);

        $rows = $rowsQuery
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.organization-enrollment-requests.index', [
            'rows' => $rows,
            'status' => $status,
            'segment' => $segment,
            'search' => $search,
            'listingSort' => $listingSort,
            'perPageDefault' => 25,
        ]);
    }

    public function show(OrganizationEnrollmentRequest $organizationEnrollmentRequest)
    {
        $organizationEnrollmentRequest->load(['partner', 'assignedBy', 'convertedCompany', 'convertedBy']);

        $catalogPrefix = $organizationEnrollmentRequest->planCategory() === 'corporate' ? 'HC-' : 'HB-';
        $planColumns = [
            'id', 'code', 'name', 'category', 'price', 'price_monthly',
            'included_members', 'max_members', 'addon_price_yearly',
        ];
        $plans = Plan::query()
            ->where('category', $organizationEnrollmentRequest->planCategory())
            ->where('active', true)
            ->where('code', 'like', $catalogPrefix.'%')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get($planColumns)
            ->values();

        // Keep any plans already on the lead even if they later become inactive / renamed.
        $selectedPlanIds = collect($organizationEnrollmentRequest->plan_quantities ?? [])
            ->pluck('plan_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values();
        $missingPlanIds = $selectedPlanIds->diff($plans->pluck('id'));
        if ($missingPlanIds->isNotEmpty()) {
            $extra = Plan::query()
                ->whereIn('id', $missingPlanIds->all())
                ->get($planColumns);
            $plans = $plans->concat($extra)->unique('id')->values();
        }

        $unpaidInvoice = app(OrganizationEnrollmentRequestService::class)
            ->unpaidInvoiceFor($organizationEnrollmentRequest);

        $canEditPlans = $organizationEnrollmentRequest->status !== OrganizationEnrollmentRequest::STATUS_DECLINED
            && ! $organizationEnrollmentRequest->isPaid()
            && (
                (! $organizationEnrollmentRequest->converted_company_id
                    && $organizationEnrollmentRequest->status !== OrganizationEnrollmentRequest::STATUS_CONVERTED)
                || $unpaidInvoice !== null
            );

        $canConvertInvoice = $canEditPlans
            && ! $organizationEnrollmentRequest->converted_company_id
            && $organizationEnrollmentRequest->status !== OrganizationEnrollmentRequest::STATUS_CONVERTED
            && collect($organizationEnrollmentRequest->plan_quantities ?? [])
                ->sum(fn ($line) => (int) ($line['qty'] ?? 0)) > 0;

        $salespeople = User::role('admin')->orderBy('name')->get(['id', 'name', 'email']);
        $assignedUserId = $organizationEnrollmentRequest->partner?->user_id;
        if ($assignedUserId && ! $salespeople->contains('id', $assignedUserId)) {
            $assignedUser = User::query()->find($assignedUserId, ['id', 'name', 'email']);
            if ($assignedUser) {
                $salespeople->push($assignedUser);
            }
        }

        return view('admin.organization-enrollment-requests.show', [
            'request' => $organizationEnrollmentRequest,
            'salespeople' => $salespeople,
            'selectedSalespersonUserId' => $assignedUserId,
            'plans' => $plans,
            'canEditPlans' => $canEditPlans,
            'canConvertInvoice' => $canConvertInvoice,
            'unpaidInvoice' => $unpaidInvoice,
        ]);
    }

    public function assignPartner(
        Request $httpRequest,
        OrganizationEnrollmentRequest $organizationEnrollmentRequest,
        OrganizationEnrollmentRequestService $service,
    ) {
        $validated = $httpRequest->validate([
            'salesperson_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $partner = null;
        if (! empty($validated['salesperson_user_id'])) {
            $salesperson = User::query()->findOrFail($validated['salesperson_user_id']);
            $currentUserId = $organizationEnrollmentRequest->partner?->user_id;
            abort_unless(
                $salesperson->hasRole('admin') || (int) $currentUserId === (int) $salesperson->id,
                422,
                'Choose an admin user as the salesperson.'
            );
            $partner = $service->partnerForUser($salesperson);
        }

        $service->assignPartner($organizationEnrollmentRequest, $partner, $httpRequest->user());

        return back()->with('status', $partner
            ? 'Salesperson assigned for commission.'
            : 'Salesperson cleared.');
    }

    public function updateStatus(
        Request $httpRequest,
        OrganizationEnrollmentRequest $organizationEnrollmentRequest,
    ) {
        $validated = $httpRequest->validate([
            'status' => ['required', Rule::in([
                OrganizationEnrollmentRequest::STATUS_SUBMITTED,
                OrganizationEnrollmentRequest::STATUS_IN_REVIEW,
                OrganizationEnrollmentRequest::STATUS_DECLINED,
            ])],
        ]);

        if ($organizationEnrollmentRequest->status === OrganizationEnrollmentRequest::STATUS_CONVERTED) {
            return back()->withErrors(['status' => 'Converted requests cannot change status.']);
        }

        $organizationEnrollmentRequest->update(['status' => $validated['status']]);

        return back()->with('status', 'Status updated.');
    }

    public function updatePlans(
        Request $httpRequest,
        OrganizationEnrollmentRequest $organizationEnrollmentRequest,
        OrganizationEnrollmentRequestService $service,
    ) {
        $validated = $httpRequest->validate([
            'billing_cycle' => ['required', Rule::in(['yearly', 'monthly', 'onetime'])],
            'plan_quantities' => ['required', 'array', 'min:1'],
            'plan_quantities.*.plan_id' => ['required', 'integer', 'exists:plans,id'],
            'plan_quantities.*.qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'plan_quantities.*.billing_interval' => ['nullable', Rule::in(['yearly', 'monthly', 'onetime'])],
            'plan_quantities.*.family_size' => ['nullable', 'integer', 'min:4', 'max:6'],
            'plan_quantities.*.auto_renew' => ['nullable'],
        ]);

        foreach ($validated['plan_quantities'] as $index => $row) {
            $interval = strtolower((string) ($row['billing_interval'] ?? $validated['billing_cycle']));
            if (! in_array($interval, ['yearly', 'monthly', 'onetime'], true)) {
                $interval = $validated['billing_cycle'];
            }
            $validated['plan_quantities'][$index]['billing_interval'] = $interval;
            if (isset($row['family_size']) && (int) $row['family_size'] > 0) {
                $validated['plan_quantities'][$index]['family_size'] = (int) $row['family_size'];
            }
            // Unchecked boxes may omit the field or arrive as "0" from the hidden input.
            $validated['plan_quantities'][$index]['auto_renew'] = $interval === 'onetime'
                ? false
                : $httpRequest->boolean("plan_quantities.$index.auto_renew");
        }

        $updated = $service->updatePlanQuantities($organizationEnrollmentRequest, $validated);

        if ($updated->converted_company_id && filled($updated->invoice_number) && ! $updated->isPaid()) {
            return redirect()
                ->route('admin.companies.show', [
                    'company' => $updated->converted_company_id,
                    'panel' => 'enrollment',
                ])
                ->with('status', 'Enrollment updated: plans and employee counts saved. Unpaid invoice '.$updated->invoice_number.' was updated to match. Send the invoice again if the company already received the previous one.');
        }

        return back()->with('status', 'Plans and employee counts updated.');
    }

    public function convertInvoice(
        Request $httpRequest,
        OrganizationEnrollmentRequest $organizationEnrollmentRequest,
        OrganizationEnrollmentRequestService $service,
    ) {
        $result = $service->convertToInvoice($organizationEnrollmentRequest, $httpRequest->user());

        return redirect()
            ->route('admin.companies.payments.preview', [
                $result['company']->id,
                $result['payment']->invoice_number,
            ])
            ->with('status', 'Invoice '.$result['payment']->invoice_number.' created. Review it below, then send it to the company or download the PDF. No email was sent yet.');
    }

    public function convert(
        Request $httpRequest,
        OrganizationEnrollmentRequest $organizationEnrollmentRequest,
        OrganizationEnrollmentRequestService $service,
    ) {
        $result = $service->convertToCompany($organizationEnrollmentRequest, $httpRequest->user());

        return redirect()
            ->route('admin.companies.show', $result['company']->id)
            ->with('status', 'Company portal created from enrollment lead '.$organizationEnrollmentRequest->reference.'.');
    }
}
