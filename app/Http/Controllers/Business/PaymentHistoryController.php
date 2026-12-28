<?php

namespace App\Http\Controllers\Business;

use App\Http\Controllers\Business\Concerns\ResolvesBusinessCompany;
use App\Http\Controllers\Controller;
use App\Models\CompanyPayment;
use App\Services\CompanyInvoicePaymentService;
use App\Services\RecurringCompanyInvoiceService;
use App\Services\UsaPaymentsMembershipCheckoutService;
use App\Support\InvoicePdfPresenter;
use App\Support\ListingSort;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentHistoryController extends Controller
{
    use ResolvesBusinessCompany;

    public function __construct(
        private readonly RecurringCompanyInvoiceService $recurringInvoices,
        private readonly CompanyInvoicePaymentService $invoicePayments,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

        // Materialize any overdue recurring invoices so HR can pay them now.
        $this->recurringInvoices->generateForCompany($company);

        $search = trim((string) $request->query('q', ''));

        $paymentsQuery = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('invoice_number', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhere('provider_reference', 'like', $like)
                        ->orWhere('status', 'like', $like)
                        ->orWhere('provider', 'like', $like)
                        ->orWhere('payment_notes', 'like', $like);
                });
            });

        $listingSort = ListingSort::apply($paymentsQuery, $request, [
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

        $payments = $paymentsQuery->get();

        $duePayments = $payments->filter(fn (CompanyPayment $p) => $p->isDue())->values();
        $historyPayments = $payments->reject(fn (CompanyPayment $p) => $p->isDue() || $p->isCancelled())->values();
        $upcoming = $duePayments->isEmpty() && $search === ''
            ? $this->recurringInvoices->previewNextInvoice($company)
            : null;

        return view('business.payments.index', [
            'company' => $company,
            'duePayments' => $duePayments,
            'historyPayments' => $historyPayments,
            'upcoming' => $upcoming,
            'usaPaymentsEnabled' => UsaPaymentsMembershipCheckoutService::isEnabled(),
            'search' => $search,
            'listingSort' => $listingSort,
        ]);
    }

    public function downloadInvoice(Request $request, string $invoiceNumber): Response|StreamedResponse|BinaryFileResponse|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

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

    public function showPay(Request $request, string $invoiceNumber): View|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503, 'USA Payments is not configured.');

        $payment = $this->invoicePayments->findDueInvoice($company, $invoiceNumber);

        return view('business.payments.pay', [
            'company' => $company,
            'payment' => $payment,
            'owner' => $request->user(),
            'tokenizationKey' => config('usa_payments.tokenization_key'),
            'collectJsUrl' => config('usa_payments.collect_js_url'),
        ]);
    }

    public function submitPay(Request $request, string $invoiceNumber): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $payment = $this->invoicePayments->findDueInvoice($company, $invoiceNumber);

        $validated = $request->validate([
            'payment_token' => ['required', 'string', 'max:500'],
            'first_name' => ['required', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'phone' => ['required', 'string', 'max:30'],
            'country' => ['required', 'string', 'max:80'],
            'state' => ['required', 'string', 'max:80'],
            'street' => ['required', 'string', 'max:160'],
            'city' => ['required', 'string', 'max:80'],
            'zip_code' => ['required', 'string', 'max:20'],
        ]);

        $this->invoicePayments->payWithCard(
            company: $company,
            payer: $request->user(),
            payment: $payment,
            paymentToken: $validated['payment_token'],
            billingAddress: $validated,
        );

        return redirect()
            ->route('business.payments.index')
            ->with('status', 'Invoice '.$payment->invoice_number.' paid successfully.');
    }

    public function showMarkPaid(Request $request, string $invoiceNumber): View|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

        $payment = $this->invoicePayments->findDueInvoice($company, $invoiceNumber);

        return view('business.payments.mark-paid', [
            'company' => $company,
            'payment' => $payment,
        ]);
    }

    public function submitMarkPaid(Request $request, string $invoiceNumber): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

        $payment = $this->invoicePayments->findDueInvoice($company, $invoiceNumber);

        $validated = $request->validate([
            'provider_reference' => ['nullable', 'string', 'max:120'],
            'payment_notes' => ['nullable', 'string', 'max:500'],
            'receipt' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $this->invoicePayments->markPaidWithReceipt(
            company: $company,
            payment: $payment,
            receipt: $validated['receipt'],
            reference: $validated['provider_reference'] ?? null,
            notes: $validated['payment_notes'] ?? null,
        );

        return redirect()
            ->route('business.payments.index')
            ->with('status', 'Invoice '.$payment->invoice_number.' marked as paid. Receipt uploaded.');
    }

    public function downloadReceipt(Request $request, string $invoiceNumber): BinaryFileResponse|RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

        $payment = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->where('invoice_number', $invoiceNumber)
            ->firstOrFail();

        abort_unless($payment->hasReceipt() && Storage::disk('local')->exists($payment->receipt_path), 404);

        return response()->file(Storage::disk('local')->path($payment->receipt_path));
    }

    /**
     * Open the upcoming recurring invoice as payable, then go to card checkout.
     */
    public function openUpcomingPay(Request $request): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503, 'USA Payments is not configured.');

        $payment = $this->recurringInvoices->openUpcomingInvoice($company);
        if (! $payment->isDue()) {
            return redirect()
                ->route('business.payments.index')
                ->with('status', 'Invoice '.$payment->invoice_number.' is already paid.');
        }

        return redirect()->route('business.payments.pay.show', [
            'invoiceNumber' => $payment->invoice_number,
        ]);
    }

    /**
     * Open the upcoming recurring invoice as payable, then go to wire mark-paid.
     */
    public function openUpcomingMarkPaid(Request $request): RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

        $payment = $this->recurringInvoices->openUpcomingInvoice($company);
        if (! $payment->isDue()) {
            return redirect()
                ->route('business.payments.index')
                ->with('status', 'Invoice '.$payment->invoice_number.' is already paid.');
        }

        return redirect()->route('business.payments.mark-paid.show', [
            'invoiceNumber' => $payment->invoice_number,
        ]);
    }
}
