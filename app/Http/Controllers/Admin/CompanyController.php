<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\CompanyEmployeeDraft;
use App\Models\CompanyPayment;
use App\Models\Membership;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Plan;
use App\Services\BusinessEnrollmentService;
use App\Services\BusinessPlanCheckoutService;
use App\Services\CompanyEmployeeDraftCsvService;
use App\Services\CompanyEmployeeDraftService;
use App\Services\CompanyInvoiceDeliveryService;
use App\Services\CompanyInvoicePaymentService;
use App\Services\OrganizationEnrollmentRequestService;
use App\Services\RecurringCompanyInvoiceService;
use App\Support\InvoicePdfPresenter;
use App\Support\ListingPerPage;
use App\Support\ListingSort;
use App\Support\TcaTax;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CompanyController extends Controller
{
    public function __construct(
        private readonly CompanyEmployeeDraftService $draftService,
        private readonly BusinessEnrollmentService $enrollmentService,
        private readonly RecurringCompanyInvoiceService $recurringInvoices,
        private readonly CompanyInvoiceDeliveryService $invoiceDelivery,
        private readonly CompanyInvoicePaymentService $invoicePayments,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $search = trim((string) $request->query('q', ''));

        $companiesQuery = Company::query()
            ->with(['ownerUser'])
            ->withCount([
                'memberships',
                'memberships as active_memberships_count' => fn ($query) => $query->where('status', 'active'),
                'pendingEmployeeDrafts as pending_drafts_count',
            ])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('billing_email', 'like', '%'.$search.'%')
                        ->orWhereHas('ownerUser', fn ($owner) => $owner->where('email', 'like', '%'.$search.'%'));
                });
            });

        $listingSort = ListingSort::apply($companiesQuery, $request, [
            'name' => 'name',
            'status' => 'enrollment_status',
            'billing_email' => 'billing_email',
            'employees' => 'memberships_count',
            'created_at' => 'created_at',
            'id' => 'id',
        ], 'created_at', 'desc');

        $perPage = ListingPerPage::resolve($request, 25);

        $companies = $companiesQuery
            ->paginate($perPage)
            ->withQueryString();

        return view('admin.companies.index', [
            'companies' => $companies,
            'search' => $search,
            'listingSort' => $listingSort,
            'perPageDefault' => 25,
        ]);
    }

    public function show(Request $request, Company $company): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $company->load(['ownerUser', 'taxExemptSetBy', 'enrollmentProfile']);
        $orgLeads = OrganizationEnrollmentRequest::query()
            ->where('converted_company_id', $company->id)
            ->orderByDesc('updated_at')
            ->get();
        $enrollmentLead = $orgLeads->first();
        $unpaidEnrollmentInvoice = $enrollmentLead
            ? app(OrganizationEnrollmentRequestService::class)->unpaidInvoiceFor($enrollmentLead)
            : null;
        $canEditCompanyEnrollment = $enrollmentLead
            && $unpaidEnrollmentInvoice
            && $enrollmentLead->status !== OrganizationEnrollmentRequest::STATUS_DECLINED
            && ! $enrollmentLead->isPaid();
        $enrollmentPlans = $enrollmentLead
            ? $this->enrollmentCatalogPlans($enrollmentLead)
            : collect();
        $cart = $this->draftService->cartSummary($company);

        $plans = Plan::query()
            ->where('active', true)
            ->whereIn('category', BusinessPlanCheckoutService::ALLOWED_CATEGORIES)
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $employeeSearch = trim((string) $request->query('q', ''));

        $employeesQuery = Membership::query()
            ->with(['plan', 'members'])
            ->where('company_id', $company->id)
            ->when($employeeSearch !== '', function ($q) use ($employeeSearch) {
                $like = '%'.$employeeSearch.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('membership_number', 'like', $like)
                        ->orWhere('status', 'like', $like)
                        ->orWhereHas('plan', fn ($p) => $p->where('name', 'like', $like)->orWhere('code', 'like', $like))
                        ->orWhereHas('members', function ($m) use ($like) {
                            $m->where('first_name', 'like', $like)
                                ->orWhere('last_name', 'like', $like)
                                ->orWhere('email', 'like', $like)
                                ->orWhereRaw("CONCAT(first_name, ' ', last_name) like ?", [$like]);
                        });
                });
            });

        $employeeListingSort = ListingSort::apply($employeesQuery, $request, [
            'membership_number' => 'membership_number',
            'status' => 'status',
            'created_at' => 'created_at',
            'id' => 'id',
        ], 'created_at', 'desc');

        $employees = $employeesQuery->limit(100)->get();

        $this->recurringInvoices->generateForCompany($company);

        $companyPaymentsQuery = CompanyPayment::query()
            ->where('company_id', $company->id);

        $paymentListingSort = ListingSort::apply($companyPaymentsQuery, $request, [
            'invoice' => 'invoice_number',
            'description' => 'description',
            'due' => 'due_at',
            'amount' => 'amount',
            'status' => 'status',
            'paid_at' => 'paid_at',
            'created_at' => function ($query, string $direction): void {
                $query->orderByRaw('COALESCE(due_at, paid_at, created_at) '.$direction);
            },
        ], 'created_at', 'desc');

        $companyPayments = $companyPaymentsQuery->get();

        $duePayments = $companyPayments->filter(fn (CompanyPayment $payment) => $payment->isDue())->values();
        foreach ($duePayments as $duePayment) {
            $this->invoicePayments->ensurePaymentLink($duePayment);
        }
        $historyPayments = $companyPayments
            ->reject(fn (CompanyPayment $payment) => $payment->isDue() || $payment->isCancelled())
            ->values();
        $upcomingInvoice = $duePayments->isEmpty()
            ? $this->recurringInvoices->previewNextInvoice($company)
            : null;

        return view('admin.companies.show', [
            'company' => $company,
            'cart' => $cart,
            'plans' => $plans,
            'employees' => $employees,
            'employeeSearch' => $employeeSearch,
            'employeeListingSort' => $employeeListingSort,
            'duePayments' => $duePayments,
            'historyPayments' => $historyPayments,
            'paymentListingSort' => $paymentListingSort,
            'upcomingInvoice' => $upcomingInvoice,
            'enrollmentProfile' => $company->enrollmentProfile,
            'orgLeads' => $orgLeads,
            'enrollmentLead' => $enrollmentLead,
            'enrollmentPlans' => $enrollmentPlans,
            'canEditCompanyEnrollment' => $canEditCompanyEnrollment,
            'unpaidEnrollmentInvoice' => $unpaidEnrollmentInvoice,
            'planEmployeeCsvs' => app(\App\Services\CompanyPlanEmployeeCsvService::class)->filesFor($company),
        ]);
    }

    public function updateEnrollment(Request $request, Company $company, OrganizationEnrollmentRequestService $service): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $lead = OrganizationEnrollmentRequest::query()
            ->where('converted_company_id', $company->id)
            ->orderByDesc('updated_at')
            ->firstOrFail();

        $validated = $request->validate([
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
            $validated['plan_quantities'][$index]['auto_renew'] = $interval === 'onetime'
                ? false
                : $request->boolean("plan_quantities.$index.auto_renew");
        }

        $updated = $service->updatePlanQuantities($lead, $validated);

        return redirect()
            ->route('admin.companies.show', ['company' => $company, 'panel' => 'enrollment'])
            ->with('status', 'Enrollment updated: plans and employee counts saved. Unpaid invoice '.$updated->invoice_number.' was updated to match. Send the invoice again if the company already received the previous one.');
    }

    /**
     * @return \Illuminate\Support\Collection<int, Plan>
     */
    private function enrollmentCatalogPlans(OrganizationEnrollmentRequest $lead)
    {
        $catalogPrefix = $lead->planCategory() === 'corporate' ? 'HC-' : 'HB-';
        $planColumns = [
            'id', 'code', 'name', 'category', 'price', 'price_monthly',
            'included_members', 'max_members', 'addon_price_yearly',
        ];
        $plans = Plan::query()
            ->where('category', $lead->planCategory())
            ->where('active', true)
            ->where('code', 'like', $catalogPrefix.'%')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get($planColumns)
            ->values();

        $selectedPlanIds = collect($lead->plan_quantities ?? [])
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

        return $plans;
    }

    public function previewInvoice(Request $request, Company $company, string $invoiceNumber): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $payment = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->where('invoice_number', $invoiceNumber)
            ->firstOrFail();

        if ($payment->isDue()) {
            $this->invoicePayments->ensurePaymentLink($payment);
            $payment->refresh();
        }

        $company->loadMissing('ownerUser');

        $enrollment = OrganizationEnrollmentRequest::query()
            ->where('invoice_number', $payment->invoice_number)
            ->first();

        $canEditEnrollmentInvoice = $payment->isDue()
            && $enrollment
            && app(OrganizationEnrollmentRequestService::class)->unpaidInvoiceFor($enrollment) !== null;

        return view('admin.companies.invoice-preview', [
            'company' => $company,
            'payment' => $payment,
            'enrollment' => $enrollment,
            'recipientEmail' => $company->billing_email ?: $company->ownerUser?->email,
            'canEditEnrollmentInvoice' => $canEditEnrollmentInvoice,
            'canEditCartInvoice' => $payment->isDue() && $payment->isCartInvoice(),
        ]);
    }

    public function sendInvoice(Request $request, Company $company, string $invoiceNumber): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $payment = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->where('invoice_number', $invoiceNumber)
            ->firstOrFail();

        $result = $this->invoiceDelivery->sendToCompany($company, $payment);

        return redirect()
            ->route('admin.companies.payments.preview', [$company, $payment->invoice_number])
            ->with('status', 'Invoice '.$payment->invoice_number.' emailed to '.$result['recipient'].'.');
    }

    public function downloadInvoice(Request $request, Company $company, string $invoiceNumber): Response|StreamedResponse|BinaryFileResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $payment = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->where('invoice_number', $invoiceNumber)
            ->firstOrFail();

        $pdf = Pdf::loadView('business.payments.invoice-pdf', [
            'company' => $company,
            'payment' => $payment,
            'brand' => InvoicePdfPresenter::brand(),
        ]);
        $pdf->setPaper('a4', 'portrait');

        return $pdf->download('HERO-company-invoice-'.$payment->invoice_number.'.pdf');
    }

    public function downloadReceipt(Request $request, Company $company, string $invoiceNumber): BinaryFileResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $payment = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->where('invoice_number', $invoiceNumber)
            ->firstOrFail();

        abort_unless($payment->hasReceipt() && Storage::disk('local')->exists($payment->receipt_path), 404);

        return response()->file(Storage::disk('local')->path($payment->receipt_path));
    }

    public function storeDraft(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $request->validate([
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'arrival_date' => ['nullable', 'date'],
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'billing_interval' => ['required', 'in:yearly,monthly,onetime'],
        ]);

        $this->draftService->createDraft($company, $validated, $request->user());
        $refreshed = $this->draftService->refreshOpenCartInvoice($company);

        return back()->with('status', $refreshed
            ? 'Employee draft added. Unpaid invoice '.$refreshed->invoice_number.' was updated.'
            : 'Employee draft added. Notify HR when the cart is ready so they can pay from the portal.');
    }

    public function storeDraftsBulk(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $request->validate([
            'billing_email' => ['nullable', 'email', 'max:255'],
            'employees' => ['required', 'array', 'min:1'],
            'employees.*.first_name' => ['required', 'string', 'max:80'],
            'employees.*.last_name' => ['required', 'string', 'max:80'],
            'employees.*.email' => ['nullable', 'email', 'max:255'],
            'employees.*.phone' => ['nullable', 'string', 'max:30'],
            'employees.*.position' => ['nullable', 'string', 'max:120'],
            'employees.*.duty_station' => ['nullable', 'string', 'max:160'],
            'employees.*.date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'employees.*.arrival_date' => ['nullable', 'date'],
            'employees.*.plan_id' => ['required', 'integer', 'exists:plans,id'],
            'employees.*.billing_interval' => ['required', 'in:yearly,monthly,onetime'],
            'payment_decision' => ['required', 'in:needs_collect,already_paid'],
            'invoice_reference' => ['required_if:payment_decision,already_paid', 'nullable', 'string', 'max:80'],
            'payment_source' => ['required_if:payment_decision,already_paid', 'nullable', 'string', 'max:120'],
            'payment_notes' => ['nullable', 'string', 'max:500'],
            'receipt' => ['required_if:payment_decision,already_paid', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'billing_email.email' => 'Enter a valid billing email address.',
            'payment_decision.required' => 'Choose whether payment still needs to be collected or is already paid.',
            'invoice_reference.required_if' => 'Enter the invoice reference for the already-paid payment.',
            'payment_source.required_if' => 'Enter the payment source for the already-paid payment.',
            'receipt.required_if' => 'Upload the payment receipt / proof of payment.',
        ]);

        if (filled((string) ($validated['billing_email'] ?? ''))) {
            $company->forceFill([
                'billing_email' => strtolower(trim((string) $validated['billing_email'])),
            ])->save();
        }

        $paymentDecision = $validated['payment_decision'];
        $invoiceReference = trim((string) ($validated['invoice_reference'] ?? ''));
        $paymentSource = trim((string) ($validated['payment_source'] ?? ''));
        $receipt = $request->file('receipt');

        $rows = array_map(function (array $row) use ($paymentDecision, $invoiceReference, $paymentSource) {
            $row['payment_decision'] = $paymentDecision;
            $row['invoice_reference'] = $paymentDecision === 'already_paid' ? $invoiceReference : null;
            $row['payment_source'] = $paymentDecision === 'already_paid' ? $paymentSource : null;

            return $row;
        }, $validated['employees']);

        $created = $this->draftService->createDraftsFromRows($company, $rows, $request->user());

        if (count($created) < 1) {
            return back()->withErrors(['employees' => 'No valid employee rows were submitted.']);
        }

        if ($paymentDecision === 'already_paid') {
            // Also activate any existing pending cart drafts so the whole company roster goes live.
            $existingPending = $this->draftService->pendingDrafts($company)->all();
            $toActivate = collect($existingPending)
                ->merge($created)
                ->unique('id')
                ->values()
                ->all();

            $result = $this->draftService->activateAlreadyPaidDrafts(
                company: $company,
                drafts: $toActivate,
                invoiceReference: $invoiceReference,
                paymentSource: $paymentSource,
                actor: $request->user(),
                receipt: $receipt instanceof UploadedFile ? $receipt : null,
                paymentNotes: $validated['payment_notes'] ?? null,
                discountAmount: (float) ($company->cart_discount_amount ?? 0),
            );

            $status = $result['provisioned'].' employee(s) activated from already-paid invoice '.$invoiceReference
                .' ('.$paymentSource.'). Total recorded: $'.number_format($result['amounts']['total'], 2).'.'
                .' Membership cards are available from the company employee roster.';

            if ($company->ownerUser) {
                $owner = $this->enrollmentService->notifyHrEmployeesActivatedExternally(
                    $company,
                    $invoiceReference,
                    $paymentSource,
                    $result,
                );
                $status .= ' HR notified at '.$owner->email.'.';
            }

            return redirect()
                ->route('admin.companies.show', $company)
                ->with('status', $status);
        }

        $this->draftService->refreshOpenCartInvoice($company);
        $status = count($created).' employee draft(s) added for HR collection.';

        $cart = $this->draftService->cartSummary($company->fresh());
        $owner = $this->enrollmentService->notifyHrPendingEmployeeInvoice($company, $cart);
        $status .= ' HR notified at '.$owner->email.' to pay the cart.';

        return redirect()
            ->route('admin.companies.show', $company)
            ->with('status', $status);
    }

    public function downloadDraftCsvTemplate(Request $request, CompanyEmployeeDraftCsvService $csvService): StreamedResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        return response()->streamDownload(
            static fn () => print ($csvService->sampleCsvContents()),
            'company-employee-drafts-template.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    public function downloadPlanCsvZip(Request $request, Company $company, \App\Services\CompanyPlanEmployeeCsvService $planCsvService): BinaryFileResponse|RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $zip = $planCsvService->zipFor($company);
        if (! $zip) {
            return back()->withErrors(['file' => 'This company has no plan seats to build employee CSV files.']);
        }

        return response()->download($zip['path'], $zip['filename'], [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    public function downloadPlanCsv(Request $request, Company $company, string $key, \App\Services\CompanyPlanEmployeeCsvService $planCsvService): StreamedResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $file = $planCsvService->csvContents($company, $key);
        abort_unless($file !== null, 404);

        return response()->streamDownload(
            static fn () => print ($file['contents']),
            $file['filename'],
            ['Content-Type' => 'text/csv; charset=UTF-8']
        );
    }

    public function importDraftsCsv(Request $request, Company $company, CompanyEmployeeDraftCsvService $csvService): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
            'payment_decision' => ['required', 'in:needs_collect,already_paid'],
            'invoice_reference' => ['required_if:payment_decision,already_paid', 'nullable', 'string', 'max:80'],
            'payment_source' => ['required_if:payment_decision,already_paid', 'nullable', 'string', 'max:120'],
            'payment_notes' => ['nullable', 'string', 'max:500'],
            'receipt' => ['required_if:payment_decision,already_paid', 'nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'file.required' => 'Choose a CSV file to upload.',
            'payment_decision.required' => 'Choose whether payment still needs to be collected or is already paid.',
            'invoice_reference.required_if' => 'Enter the invoice reference for the already-paid payment.',
            'payment_source.required_if' => 'Enter the payment source for the already-paid payment.',
            'receipt.required_if' => 'Upload the payment receipt / proof of payment.',
        ]);

        $path = $request->file('file')?->getRealPath();
        if (! is_string($path) || $path === '') {
            return back()->withErrors(['file' => 'Could not read the uploaded CSV file.']);
        }

        $paymentDecision = $validated['payment_decision'];
        $invoiceReference = trim((string) ($validated['invoice_reference'] ?? ''));
        $paymentSource = trim((string) ($validated['payment_source'] ?? ''));
        $receipt = $request->file('receipt');

        try {
            $analysis = $csvService->analyzeFile($company, $path);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        $rows = [];
        foreach ($analysis['rows'] as $row) {
            if (($row['level'] ?? '') === 'error' || empty($row['plan_id'])) {
                continue;
            }

            $rows[] = [
                'line' => $row['line'] ?? null,
                'first_name' => $row['first_name'],
                'last_name' => $row['last_name'],
                'email' => $row['email'],
                'phone' => $row['phone'] ?? null,
                'position' => $row['position'] ?? null,
                'duty_station' => $row['duty_station'] ?? null,
                'date_of_birth' => $row['date_of_birth'] ?? null,
                'arrival_date' => $row['arrival_date'] ?? null,
                'plan_id' => $row['plan_id'],
                'billing_interval' => $row['billing_interval'],
            ];
        }

        if ($rows === []) {
            $detail = $analysis['messages'] !== []
                ? ' '.implode(' ', array_slice($analysis['messages'], 0, 5))
                : ' Fill at least one employee row.';

            return back()->withErrors(['file' => 'No valid employee rows found in the CSV.'.$detail]);
        }

        $imported = app(\App\Services\CompanyPlanEmployeeCsvService::class)->importRows(
            $company,
            $rows,
            $request->user(),
            $paymentDecision === 'already_paid' ? 'already_paid' : 'draft',
            $paymentDecision === 'already_paid' ? $invoiceReference : null,
            $paymentDecision === 'already_paid' ? $paymentSource : null,
        );

        $skipped = (int) ($analysis['summary']['error'] ?? 0) + $imported['skipped'];
        $skipNote = $skipped > 0 ? " {$skipped} row(s) skipped due to errors." : '';
        $prepaidNote = $imported['activated'] > 0
            ? $imported['activated'].' employee(s) reserved on prepaid seats.'
            : '';

        if ($imported['activated'] < 1 && $imported['drafted'] < 1 && $imported['paid'] < 1) {
            return back()->withErrors(['file' => 'No employees were added from the CSV.'.$skipNote]);
        }

        if ($paymentDecision === 'already_paid') {
            $toActivate = $this->draftService->pendingDrafts($company)->all();
            if ($toActivate === []) {
                return redirect()
                    ->route('admin.companies.show', $company)
                    ->with('status', trim($prepaidNote.' '.$skipNote));
            }

            $result = $this->draftService->activateAlreadyPaidDrafts(
                company: $company,
                drafts: $toActivate,
                invoiceReference: $invoiceReference,
                paymentSource: $paymentSource,
                actor: $request->user(),
                receipt: $receipt instanceof UploadedFile ? $receipt : null,
                paymentNotes: $validated['payment_notes'] ?? null,
                discountAmount: (float) ($company->cart_discount_amount ?? 0),
            );

            $status = trim($prepaidNote.' '.$result['provisioned'].' employee(s) activated from CSV (already-paid invoice '.$invoiceReference
                .' / '.$paymentSource.'). Total recorded: $'.number_format($result['amounts']['total'], 2).'.'
                .' Membership cards are available from the company employee roster.'.$skipNote);

            if ($company->ownerUser) {
                $owner = $this->enrollmentService->notifyHrEmployeesActivatedExternally(
                    $company,
                    $invoiceReference,
                    $paymentSource,
                    $result,
                );
                $status .= ' HR notified at '.$owner->email.'.';
            }

            return redirect()
                ->route('admin.companies.show', $company)
                ->with('status', $status);
        }

        if ($imported['drafted'] > 0) {
            $this->draftService->refreshOpenCartInvoice($company);
        }

        $status = trim($prepaidNote.' '.($imported['drafted'] > 0
            ? $imported['drafted'].' employee draft(s) imported from CSV for HR collection.'
            : '').$skipNote);

        if ($imported['drafted'] > 0) {
            $cart = $this->draftService->cartSummary($company->fresh());
            $owner = $this->enrollmentService->notifyHrPendingEmployeeInvoice($company, $cart);
            $status .= ' HR notified at '.$owner->email.' to pay the cart.';
        }

        return redirect()
            ->route('admin.companies.show', $company)
            ->with('status', $status);
    }

    public function destroyDraft(Request $request, Company $company, CompanyEmployeeDraft $draft): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($draft->company_id === $company->id, 404);

        $this->draftService->cancelDraft($draft);
        $refreshed = $this->draftService->refreshOpenCartInvoice($company);

        return back()->with('status', $refreshed
            ? 'Employee draft removed. Unpaid invoice '.$refreshed->invoice_number.' was updated.'
            : 'Employee draft removed.');
    }

    public function updateDraftPlan(Request $request, Company $company, CompanyEmployeeDraft $draft): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($draft->company_id === $company->id, 404);

        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'billing_interval' => ['required', 'in:yearly,monthly,onetime'],
        ]);

        $this->draftService->updatePendingDraftPlan(
            $company,
            $draft,
            (int) $validated['plan_id'],
            (string) $validated['billing_interval'],
        );
        $refreshed = $this->draftService->refreshOpenCartInvoice($company);

        return back()->with('status', $refreshed
            ? 'Employee plan updated. Unpaid invoice '.$refreshed->invoice_number.' was updated.'
            : 'Employee plan updated.');
    }

    /**
     * Mark all pending cart employees as already paid (with optional receipt) and activate them.
     */
    public function activatePendingPaid(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $request->validate([
            'invoice_reference' => ['required', 'string', 'max:80'],
            'payment_source' => ['required', 'string', 'max:120'],
            'payment_notes' => ['nullable', 'string', 'max:500'],
            'receipt' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ], [
            'invoice_reference.required' => 'Enter the invoice / wire reference.',
            'payment_source.required' => 'Enter the payment source (e.g. wire transfer).',
            'receipt.required' => 'Upload the payment receipt / proof of payment.',
        ]);

        $receipt = $request->file('receipt');

        $result = $this->draftService->activatePendingCartAsPaid(
            company: $company,
            invoiceReference: trim((string) $validated['invoice_reference']),
            paymentSource: trim((string) $validated['payment_source']),
            actor: $request->user(),
            receipt: $receipt instanceof UploadedFile ? $receipt : null,
            paymentNotes: $validated['payment_notes'] ?? null,
        );

        $status = $result['provisioned'].' pending employee(s) activated as already paid ('
            .$validated['invoice_reference'].' / '.$validated['payment_source']
            .'). Total recorded: $'.number_format($result['amounts']['total'], 2).'.';

        if ($company->ownerUser) {
            $owner = $this->enrollmentService->notifyHrEmployeesActivatedExternally(
                $company,
                trim((string) $validated['invoice_reference']),
                trim((string) $validated['payment_source']),
                $result,
            );
            $status .= ' HR notified at '.$owner->email.'.';
        }

        return redirect()
            ->route('admin.companies.show', $company)
            ->with('status', $status);
    }

    public function notifyHr(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $cart = $this->draftService->cartSummary($company);
        $owner = $this->enrollmentService->notifyHrPendingEmployeeInvoice($company, $cart);

        return back()->with('status', 'Payment summary emailed to '.$owner->email.'.');
    }

    public function issueCartInvoice(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $payment = $this->draftService->issueCartInvoice($company);
        $this->invoicePayments->ensurePaymentLink($payment);

        return redirect()
            ->route('admin.companies.show', ['company' => $company, 'panel' => 'invoices'])
            ->with('status', 'Invoice '.$payment->invoice_number.' is ready for $'.number_format((float) $payment->amount, 2).'.');
    }

    public function updateTaxExempt(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()?->hasRole('admin'), 403);

        $validated = $request->validate([
            'tax_exempt' => ['sometimes', 'boolean'],
            'tax_exempt_note' => ['nullable', 'string', 'max:255'],
        ]);

        $exempt = $request->boolean('tax_exempt');

        $company->forceFill([
            'tax_exempt' => $exempt,
            'tax_exempt_set_at' => $exempt ? now() : null,
            'tax_exempt_set_by' => $exempt ? $request->user()->id : null,
            'tax_exempt_note' => $exempt ? trim((string) ($validated['tax_exempt_note'] ?? '')) ?: null : null,
        ])->save();

        return back()->with(
            'status',
            $exempt
                ? 'Company marked tax-exempt — TCA waived on business cart and invoices.'
                : 'Company tax exemption removed — TCA will apply again.'
        );
    }

    public function updateCartDiscount(Request $request, Company $company): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $request->validate([
            'cart_discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        $discount = \App\Support\EnrollmentTotalDiscount::normalize(
            isset($validated['cart_discount_amount']) ? (string) $validated['cart_discount_amount'] : null
        );

        $company->forceFill([
            'cart_discount_amount' => $discount > 0 ? $discount : null,
        ])->save();
        $this->draftService->refreshOpenCartInvoice($company);

        return back()->with(
            'status',
            $discount > 0
                ? 'Cart discount set to $'.number_format($discount, 2).' (applied to the pending employee cart total before TCA).'
                : 'Cart discount cleared.'
        );
    }

    public function downloadTaxExemptConfirmation(Request $request, Company $company): Response|StreamedResponse|BinaryFileResponse|\Illuminate\Http\RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);
        abort_unless($company->tax_exempt, 422, 'Company is not marked tax-exempt.');

        $company->loadMissing(['taxExemptSetBy']);

        $pdf = Pdf::loadView('admin.companies.tax-exempt-confirmation-pdf', [
            'company' => $company,
            'brand' => InvoicePdfPresenter::brand(),
            'issuedAt' => now(),
            'issuedBy' => $request->user(),
        ]);
        $pdf->setPaper('a4', 'portrait');

        $slug = preg_replace('/[^A-Za-z0-9\-]+/', '-', strtolower($company->name)) ?: 'company';

        return $pdf->download('HERO-tax-exempt-'.$slug.'.pdf');
    }
}
