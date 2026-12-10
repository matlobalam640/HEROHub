<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Partner;
use App\Services\OrganizationEnrollmentRequestService;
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
        $rows = OrganizationEnrollmentRequest::query()
            ->with('partner')
            ->where(function ($q) {
                $q->where('payment_preference', OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE)
                    ->orWhereNull('payment_preference');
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
            })
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.organization-enrollment-requests.index', [
            'rows' => $rows,
            'status' => $status,
            'segment' => $segment,
            'search' => $search,
        ]);
    }

    public function show(OrganizationEnrollmentRequest $organizationEnrollmentRequest)
    {
        $organizationEnrollmentRequest->load(['partner', 'assignedBy', 'convertedCompany', 'convertedBy']);

        return view('admin.organization-enrollment-requests.show', [
            'request' => $organizationEnrollmentRequest,
            'partners' => Partner::query()->where('active', true)->orderBy('name')->get(),
        ]);
    }

    public function assignPartner(
        Request $httpRequest,
        OrganizationEnrollmentRequest $organizationEnrollmentRequest,
        OrganizationEnrollmentRequestService $service,
    ) {
        $validated = $httpRequest->validate([
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
        ]);

        $partner = ! empty($validated['partner_id'])
            ? Partner::query()->find($validated['partner_id'])
            : null;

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
