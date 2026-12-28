<?php

namespace App\Http\Controllers;

use App\Models\OrganizationEnrollmentRequest;
use App\Models\Plan;
use App\Services\OrganizationEnrollmentRequestService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class PublicOrganizationEnrollmentController extends Controller
{
    public function create(Request $request): View
    {
        $segment = $request->query('type') === 'corporate'
            ? OrganizationEnrollmentRequest::SEGMENT_CORPORATE
            : OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS;

        return view('public.organization-enrollment', [
            'initialSegment' => $segment,
            'smallBusinessPlans' => $this->plansFor('business'),
            'corporatePlans' => $this->plansFor('corporate'),
            'industries' => $this->industries(),
            'formAction' => route('public.organization-enrollment.store'),
            'portalMode' => false,
        ]);
    }

    public function portalCreate(Request $request): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $segment = $request->query('type') === 'corporate'
            ? OrganizationEnrollmentRequest::SEGMENT_CORPORATE
            : OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS;

        return view('public.organization-enrollment', [
            'initialSegment' => $segment,
            'smallBusinessPlans' => $this->plansFor('business'),
            'corporatePlans' => $this->plansFor('corporate'),
            'industries' => $this->industries(),
            'formAction' => route('admin.organization-enrollment-requests.store'),
            'portalMode' => true,
        ]);
    }

    public function store(Request $request, OrganizationEnrollmentRequestService $service)
    {
        $validated = $this->validatedEnrollment($request);

        $record = $service->submit([
            ...$validated,
            'authorized' => true,
            'source' => 'website',
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        if ($record->isWireLead()) {
            return redirect()
                ->route('public.organization-enrollment.inquiry-thanks', ['reference' => $record->reference]);
        }

        return redirect()
            ->route('public.organization-enrollment.pay.show', ['token' => $record->payment_token])
            ->with('status', 'Review payment to activate your company portal.');
    }

    public function portalStore(Request $request, OrganizationEnrollmentRequestService $service)
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $this->validatedEnrollment($request);

        $record = $service->submit([
            ...$validated,
            'authorized' => true,
            'source' => 'portal',
            'ip_address' => $request->ip(),
            'user_agent' => (string) $request->userAgent(),
        ]);

        $partner = $service->partnerForUser($request->user());
        $service->assignPartner($record, $partner, $request->user());

        return redirect()
            ->route('admin.organization-enrollment-requests.show', $record)
            ->with('status', 'Lead created. You are assigned for commission.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedEnrollment(Request $request): array
    {
        return $request->validate([
            'segment' => ['nullable', Rule::in([
                OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
                OrganizationEnrollmentRequest::SEGMENT_CORPORATE,
            ])],
            'company_name' => ['required', 'string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:255'],
            'contact_name' => ['required', 'string', 'max:255'],
            'contact_position' => ['nullable', 'string', 'max:255'],
            'contact_email' => ['required', 'email', 'max:255'],
            'contact_phone' => ['required', 'string', 'max:50'],
            'address' => ['required', 'string', 'max:500'],
            'employee_count' => ['required', 'integer', 'min:25', 'max:100000'],
            'billing_cycle' => ['required', Rule::in(['monthly', 'yearly'])],
            'notes' => ['nullable', 'string', 'max:5000'],
            'plan_quantities' => ['required', 'array', 'min:1'],
            'plan_quantities.*.plan_id' => ['required', 'integer', 'exists:plans,id'],
            'plan_quantities.*.qty' => ['required', 'integer', 'min:0', 'max:100000'],
            'plan_quantities.*.family_size' => ['nullable', 'integer', 'min:4', 'max:6'],
            'payment_preference' => ['required', Rule::in([
                OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_CARD,
                OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            ])],
            'authorized' => ['accepted'],
        ]);
    }

    public function thanks(string $reference): View
    {
        $request = OrganizationEnrollmentRequest::query()
            ->where('reference', $reference)
            ->firstOrFail();

        return view('public.organization-enrollment-thanks', [
            'request' => $request,
        ]);
    }

    public function inquiryThanks(string $reference): View
    {
        $request = OrganizationEnrollmentRequest::query()
            ->where('reference', $reference)
            ->where('payment_preference', OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE)
            ->firstOrFail();

        return view('public.organization-enrollment-inquiry-thanks', [
            'request' => $request,
        ]);
    }

    /**
     * Website catalog only (HB-* / HC-*). Excludes legacy demo codes like SMB_TEAM / ENTERPRISE.
     *
     * @return \Illuminate\Support\Collection<int, Plan>
     */
    private function plansFor(string $category)
    {
        $prefix = $category === 'corporate' ? 'HC-' : 'HB-';

        return Plan::query()
            ->where('category', $category)
            ->where('active', true)
            ->where('code', 'like', $prefix.'%')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get([
                'id',
                'code',
                'name',
                'tier',
                'category',
                'price',
                'price_monthly',
                'features',
                'min_members',
                'max_members',
                'included_members',
                'addon_price_yearly',
            ])
            ->values();
    }

    /**
     * @return list<string>
     */
    private function industries(): array
    {
        return [
            'Logistics & Transportation',
            'Embassy / Diplomatic',
            'NGO / Nonprofit',
            'Healthcare',
            'Hospitality & Tourism',
            'Construction',
            'Manufacturing',
            'Education',
            'Financial Services',
            'Technology',
            'Government',
            'Other',
        ];
    }
}
