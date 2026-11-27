<?php

namespace App\Http\Controllers\Business;

use App\Http\Controllers\Business\Concerns\ResolvesBusinessCompany;
use App\Http\Controllers\Controller;
use App\Models\CompanyPayment;
use App\Support\InvoicePdfPresenter;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentHistoryController extends Controller
{
    use ResolvesBusinessCompany;

    public function index(Request $request): View|\Illuminate\Http\RedirectResponse
    {
        $company = $this->currentCompany($request);
        if (! $company) {
            return redirect()->route('business.portal')
                ->withErrors(['company' => 'No company is available.']);
        }

        $payments = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->orderByRaw('COALESCE(due_at, paid_at, created_at) DESC')
            ->orderByDesc('id')
            ->get();

        return view('business.payments.index', [
            'company' => $company,
            'payments' => $payments,
        ]);
    }

    public function downloadInvoice(Request $request, string $invoiceNumber): Response|StreamedResponse|BinaryFileResponse|\Illuminate\Http\RedirectResponse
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
}
