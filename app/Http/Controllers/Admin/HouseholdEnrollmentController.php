<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HouseholdOrder;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Services\HouseholdEnrollmentService;
use App\Services\UsaPaymentsMembershipCheckoutService;
use App\Support\DependentAgePolicy;
use App\Support\HouseholdInvoicePdf;
use App\Support\ListingSort;
use App\Support\TcaTax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HouseholdEnrollmentController extends Controller
{
    public const CHECKOUT_CACHE_PREFIX = 'admin_household_checkout:';

    public function __construct(
        private readonly HouseholdEnrollmentService $enrollmentService,
        private readonly UsaPaymentsMembershipCheckoutService $checkoutService,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        return $this->builderView($request);
    }

    public function edit(Request $request, HouseholdOrder $householdOrder): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($householdOrder->isStaffEditable(), 404);

        $householdOrder->load(['lines.plan', 'memberships']);

        return $this->builderView($request, $householdOrder);
    }

    private function builderView(Request $request, ?HouseholdOrder $editingOrder = null): View
    {
        $plans = Plan::query()
            ->whereIn('category', \App\Services\WalkInEnrollmentService::WALK_IN_PLAN_CATEGORIES)
            ->where('active', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->values();

        $planPricing = $plans->mapWithKeys(function (Plan $plan) {
            $byInterval = [];
            foreach (['yearly', 'monthly', 'onetime'] as $interval) {
                $amounts = $this->checkoutService->checkoutAmounts($plan, $interval);
                if ($amounts !== null) {
                    $byInterval[$interval] = $amounts;
                }
            }

            return [(string) $plan->id => $byInterval];
        })->all();

        $planMeta = $plans->mapWithKeys(function (Plan $plan) {
            return [(string) $plan->id => [
                'id' => (string) $plan->id,
                'name' => $plan->name,
                'code' => $plan->code,
                'category' => $plan->category,
                'is_family' => $plan->allowsFamilyDependents() || $plan->coverageFormVariant() === 'family',
                'capacity' => $plan->householdMemberCapacity(),
                'billing_interval' => $plan->billing_interval,
                'label' => $plan->toPortalSelectOption(true)['label'] ?? $plan->name,
            ]];
        })->all();

        $draftsQuery = HouseholdOrder::query()
            ->with(['lines.plan', 'createdBy'])
            ->where('status', HouseholdOrder::STATUS_DRAFT);

        $listingSort = ListingSort::apply($draftsQuery, $request, [
            'payer' => 'payer_last_name',
            'email' => 'payer_email',
            'reference' => 'reference',
            'total' => 'total_amount',
            'updated_at' => 'updated_at',
            'id' => 'id',
        ], 'updated_at', 'desc');

        $drafts = $draftsQuery->limit(40)->get();

        return view('admin.household-enrollment.index', [
            'plans' => $plans,
            'planPricing' => $planPricing,
            'planMeta' => $planMeta,
            'usaPaymentsEnabled' => UsaPaymentsMembershipCheckoutService::isEnabled(),
            'taxRate' => TcaTax::configuredRate(),
            'maxChildAge' => DependentAgePolicy::MAX_CHILD_AGE,
            'enrollmentResult' => $editingOrder ? null : $request->session()->get('household_enrollment_result'),
            'drafts' => $drafts,
            'editingOrder' => $editingOrder,
            'initialForm' => $editingOrder ? $this->formStateFromOrder($editingOrder) : $this->customerPrefillForm($request),
            'listingSort' => $listingSort,
        ]);
    }

    public function storeDraft(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $this->validatePackagePayload($request, requirePaymentMethod: false);
        $draft = $this->resolveEditableDraft($request);

        $order = $this->enrollmentService->saveDraft($validated, $draft);
        $wasAwaiting = $order->isAwaitingPayment();

        return redirect()
            ->route('admin.household-enrollment.edit', $order)
            ->with(
                'status',
                $wasAwaiting
                    ? 'Package updated. The old payment link was cleared — submit or resend payment email for a fresh link.'
                    : 'Draft saved. No email was sent to the client — edit anytime, then submit when ready.'
            );
    }

    public function destroyDraft(Request $request, HouseholdOrder $householdOrder): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($householdOrder->isDraft(), 404);

        $householdOrder->delete();

        return redirect()
            ->route('admin.household-enrollment.index')
            ->with('status', 'Draft household package deleted.');
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $this->validatePackagePayload($request, requirePaymentMethod: true);
        $draft = $this->resolveEditableDraft($request);

        $result = $this->enrollmentService->submit($validated, $draft);
        $order = $result['order'];
        $taxNote = $validated['tax_exempt']
            ? 'tax exempt — TCA waived'
            : 'includes '.TcaTax::configuredPercentLabel().'% TCA tax';

        if ($validated['payment_method'] === 'email_link') {
            return redirect()
                ->route('admin.household-enrollment.index')
                ->with('household_enrollment_result', [
                    'order_id' => $order->id,
                    'reference' => $order->reference,
                    'payer_name' => $order->payerFullName(),
                    'email' => $order->payer_email,
                    'payment_method' => 'email_link',
                    'amounts' => [
                        'base' => (float) $order->subtotal,
                        'discount' => (float) $order->discount_amount,
                        'tax' => (float) $order->tax_amount,
                        'total' => (float) $order->total_amount,
                    ],
                    'line_count' => $order->lines->count(),
                    'payment_url' => $result['payment_url'] ?? null,
                    'tax_exempt' => $validated['tax_exempt'],
                ])
                ->with('status', 'Household payment link emailed. Memberships activate after payment ('.$taxNote.').');
        }

        if ($validated['payment_method'] === 'usa_payments') {
            $token = Str::random(40);
            Cache::put(self::CHECKOUT_CACHE_PREFIX.$token, [
                'order_id' => $order->id,
                'admin_user_id' => (int) $request->user()->id,
            ], now()->addHours(2));

            return redirect()
                ->route('admin.household-enrollment.checkout', ['token' => $token])
                ->with('status', 'Household package ready — collect card payment on this device ('.$taxNote.').');
        }

        return redirect()
            ->route('admin.household-enrollment.index')
            ->with('household_enrollment_result', [
                'order_id' => $order->id,
                'reference' => $order->reference,
                'payer_name' => $order->payerFullName(),
                'email' => $order->payer_email,
                'payment_method' => 'manual',
                'amounts' => [
                    'base' => (float) $order->subtotal,
                    'discount' => (float) $order->discount_amount,
                    'tax' => (float) $order->tax_amount,
                    'total' => (float) $order->total_amount,
                ],
                'line_count' => $order->lines->count(),
                'membership_ids' => $order->memberships->pluck('id')->all(),
                'tax_exempt' => $validated['tax_exempt'],
            ])
            ->with('status', 'Household payment recorded for cash/check ('.$taxNote.'). Memberships stay pending enrollment until each coverage form is submitted. Portal invite emailed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatePackagePayload(Request $request, bool $requirePaymentMethod): array
    {
        $validated = $request->validate([
            'draft_id' => ['nullable', 'integer', 'exists:household_orders,id'],
            'payer_first_name' => ['required', 'string', 'max:80'],
            'payer_last_name' => ['required', 'string', 'max:80'],
            'payer_email' => ['required', 'email', 'max:255'],
            'payer_phone' => ['nullable', 'string', 'max:30'],
            'payer_type' => ['nullable', 'in:individual,company'],
            'payer_company_name' => [
                Rule::requiredIf(fn () => $request->input('payer_type') === HouseholdOrder::PAYER_TYPE_COMPANY),
                'nullable',
                'string',
                'max:255',
            ],
            'payment_method' => [$requirePaymentMethod ? 'required' : 'nullable', 'in:usa_payments,manual,email_link'],
            'discount_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_exempt' => ['sometimes', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.plan_id' => ['required', 'integer', 'exists:plans,id'],
            'lines.*.billing_interval' => ['nullable', 'in:monthly,yearly,onetime'],
            'lines.*.auto_renew' => ['sometimes', 'boolean'],
            'lines.*.covered_people' => ['required', 'array', 'min:1'],
            'lines.*.covered_people.*.first_name' => ['required', 'string', 'max:80'],
            'lines.*.covered_people.*.last_name' => ['required', 'string', 'max:80'],
            'lines.*.covered_people.*.date_of_birth' => ['required', 'date', 'before:today', 'after:1900-01-01'],
            'lines.*.covered_people.*.gender' => ['nullable', 'string', 'max:40'],
            'lines.*.covered_people.*.relationship' => ['nullable', 'string', 'max:40'],
            'lines.*.covered_people.*.role' => ['nullable', 'string', 'max:40'],
            'lines.*.covered_people.*.is_primary' => ['sometimes', 'boolean'],
            'lines.*.covered_people.*.phone' => ['nullable', 'string', 'max:30'],
            'lines.*.covered_people.*.email' => ['nullable', 'email', 'max:255'],
        ]);

        $validated['tax_exempt'] = $request->user()?->hasRole('admin') && $request->boolean('tax_exempt');
        if ($validated['tax_exempt']) {
            $validated['tax_exempt_set_by'] = (int) $request->user()->id;
        }
        $validated['payer_type'] = ($validated['payer_type'] ?? null) === HouseholdOrder::PAYER_TYPE_COMPANY
            ? HouseholdOrder::PAYER_TYPE_COMPANY
            : HouseholdOrder::PAYER_TYPE_INDIVIDUAL;
        $validated['payer_company_name'] = $validated['payer_type'] === HouseholdOrder::PAYER_TYPE_COMPANY
            ? trim((string) ($validated['payer_company_name'] ?? ''))
            : null;
        if ($validated['payer_company_name'] === '') {
            $validated['payer_company_name'] = null;
        }
        $validated['discount_amount'] = \App\Support\EnrollmentTotalDiscount::normalize(
            isset($validated['discount_amount']) ? (string) $validated['discount_amount'] : null
        );
        $validated['created_by'] = (int) $request->user()->id;

        foreach ($validated['lines'] as $i => $line) {
            $validated['lines'][$i]['auto_renew'] = $request->boolean("lines.$i.auto_renew");
        }

        return $validated;
    }

    private function resolveEditableDraft(Request $request): ?HouseholdOrder
    {
        $draftId = $request->integer('draft_id');
        if ($draftId <= 0) {
            return null;
        }

        $draft = HouseholdOrder::query()->withCount('memberships')->findOrFail($draftId);
        abort_unless($draft->isStaffEditable(), 422);

        return $draft;
    }

    /**
     * @return array{payer_first_name: string, payer_last_name: string, payer_email: string, payer_phone: ?string, notes: ?string, payment_method: ?string, tax_exempt: bool, lines: list<array<string, mixed>>}
     */
    private function formStateFromOrder(HouseholdOrder $order): array
    {
        $lines = [];
        foreach ($order->lines as $line) {
            $people = [];
            foreach ($line->covered_people ?? [] as $person) {
                $relationship = (string) ($person['relationship'] ?? $person['role'] ?? 'primary');
                $people[] = [
                    'first_name' => (string) ($person['first_name'] ?? ''),
                    'last_name' => (string) ($person['last_name'] ?? ''),
                    'date_of_birth' => (string) ($person['date_of_birth'] ?? ''),
                    'relationship' => $relationship !== '' ? $relationship : 'primary',
                    'role' => (string) (($person['role'] ?? $relationship) ?: 'primary'),
                    'is_primary' => (bool) ($person['is_primary'] ?? false),
                    'phone' => $person['phone'] ?? null,
                    'email' => $person['email'] ?? null,
                ];
            }
            if ($people === []) {
                $people[] = [
                    'first_name' => '',
                    'last_name' => '',
                    'date_of_birth' => '',
                    'relationship' => 'primary',
                    'role' => 'primary',
                    'is_primary' => true,
                ];
            }
            $lines[] = [
                'plan_id' => (string) $line->plan_id,
                'billing_interval' => (string) ($line->billing_interval ?: 'yearly'),
                'auto_renew' => (bool) $line->auto_renew,
                'people' => $people,
            ];
        }

        return [
            'payer_first_name' => $order->payer_first_name,
            'payer_last_name' => $order->payer_last_name,
            'payer_email' => $order->payer_email,
            'payer_phone' => $order->payer_phone,
            'payer_type' => $order->payer_type ?: HouseholdOrder::PAYER_TYPE_INDIVIDUAL,
            'payer_company_name' => $order->payer_company_name,
            'notes' => $order->notes,
            'payment_method' => $order->payment_method,
            'discount_amount' => (float) ($order->discount_amount ?? 0),
            'tax_exempt' => (bool) $order->tax_exempt,
            'lines' => $lines,
        ];
    }

    public function checkout(Request $request, string $token): View|RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $payload = Cache::get(self::CHECKOUT_CACHE_PREFIX.$token);
        if (! is_array($payload) || (int) ($payload['admin_user_id'] ?? 0) !== (int) $request->user()->id) {
            return redirect()
                ->route('admin.household-enrollment.index')
                ->withErrors(['checkout' => 'This checkout link has expired. Start a new household enrollment.']);
        }

        $order = HouseholdOrder::query()
            ->with(['lines.plan', 'accountUser'])
            ->find($payload['order_id'] ?? null);

        if (! $order || $order->isPaid()) {
            return redirect()
                ->route('admin.household-enrollment.index')
                ->withErrors(['checkout' => 'This checkout session is no longer valid.']);
        }

        return view('admin.household-enrollment.checkout', [
            'order' => $order,
            'token' => $token,
            'amounts' => [
                'base' => (float) $order->subtotal,
                'tax' => (float) $order->tax_amount,
                'total' => (float) $order->total_amount,
            ],
            'taxLabel' => $order->tax_exempt
                ? 'Tax exempt'
                : ('TCA ('.TcaTax::configuredPercentLabel().'%)'),
            'taxExempt' => (bool) $order->tax_exempt,
            'prefillEmail' => $order->payer_email,
        ]);
    }

    public function submitCheckout(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $validated = $request->validate([
            'token' => ['required', 'string', 'max:120'],
            'payment_token' => ['required', 'string', 'max:500'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'company' => ['nullable', 'string', 'max:120'],
            'industry' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'country' => ['required', 'string', 'max:80'],
            'state' => ['required', 'string', 'max:80'],
            'street' => ['required', 'string', 'max:160'],
            'city' => ['required', 'string', 'max:80'],
            'zip_code' => ['required', 'string', 'max:20'],
        ]);

        $token = trim($validated['token']);
        $payload = Cache::pull(self::CHECKOUT_CACHE_PREFIX.$token);
        if (! is_array($payload) || (int) ($payload['admin_user_id'] ?? 0) !== (int) $request->user()->id) {
            abort(403, 'This checkout link has expired or was already used.');
        }

        $order = HouseholdOrder::query()->with(['lines.plan', 'accountUser'])->findOrFail($payload['order_id']);

        $order = $this->enrollmentService->processCardPayment($order, $validated['payment_token'], $validated);

        return redirect()
            ->route('admin.household-enrollment.index')
            ->with('household_enrollment_result', [
                'order_id' => $order->id,
                'reference' => $order->reference,
                'payer_name' => $order->payerFullName(),
                'email' => $order->payer_email,
                'payment_method' => 'usa_payments',
                'amounts' => [
                    'base' => (float) $order->subtotal,
                    'tax' => (float) $order->tax_amount,
                    'total' => (float) $order->total_amount,
                ],
                'line_count' => $order->lines->count(),
                'membership_ids' => $order->memberships->pluck('id')->all(),
                'tax_exempt' => (bool) $order->tax_exempt,
            ])
            ->with('status', 'Household card payment collected. Portal invite emailed.');
    }

    public function downloadInvoice(Request $request, HouseholdOrder $householdOrder): Response
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        return HouseholdInvoicePdf::download($householdOrder);
    }

    public function resendPaymentLink(Request $request, HouseholdOrder $householdOrder): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($householdOrder->payment_method === 'email_link', 404);
        abort_unless($householdOrder->isAwaitingPayment() || $householdOrder->status === HouseholdOrder::STATUS_AWAITING_PAYMENT, 422);

        $url = $this->enrollmentService->issuePaymentLink($householdOrder);
        $this->enrollmentService->sendPaymentLinkEmail(
            $householdOrder->fresh(['lines.plan', 'accountUser']),
            $url,
        );

        return back()->with('status', 'Payment link emailed again to '.$householdOrder->payer_email.'.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function customerPrefillForm(Request $request): ?array
    {
        $customerId = (int) $request->query('customer');
        if ($customerId < 1) {
            return null;
        }

        $customer = User::query()->with(['memberships.primaryMember'])->find($customerId);
        if (! $customer || ! $customer->hasRole('customer')) {
            return null;
        }

        $parts = preg_split('/\s+/', trim((string) $customer->name), 2) ?: [];
        $phone = $customer->memberships
            ->map(fn (Membership $membership) => $membership->primaryMember?->phone)
            ->filter()
            ->first();

        return [
            'payer_type' => 'individual',
            'payer_first_name' => (string) ($parts[0] ?? ''),
            'payer_last_name' => (string) ($parts[1] ?? ''),
            'payer_email' => (string) $customer->email,
            'payer_phone' => (string) ($phone ?? ''),
        ];
    }
}
