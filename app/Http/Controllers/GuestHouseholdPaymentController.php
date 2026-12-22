<?php

namespace App\Http\Controllers;

use App\Services\HouseholdEnrollmentService;
use App\Services\UsaPaymentsMembershipCheckoutService;
use App\Support\HouseholdInvoicePdf;
use App\Support\TcaTax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class GuestHouseholdPaymentController extends Controller
{
    public function __construct(
        private readonly HouseholdEnrollmentService $enrollmentService,
    ) {}

    public function show(string $token): View|RedirectResponse
    {
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $order = $this->enrollmentService->findPayableByToken($token);
        if (! $order) {
            return view('household.pay-expired');
        }

        if ($order->isPaid()) {
            return view('household.pay-already-paid', compact('order'));
        }

        return view('household.pay', [
            'order' => $order,
            'token' => $token,
            'amounts' => [
                'base' => (float) $order->subtotal,
                'discount' => (float) $order->discount_amount,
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

    public function invoice(string $token): Response|RedirectResponse
    {
        $order = $this->enrollmentService->findPayableByToken($token);
        if (! $order) {
            return redirect()->route('household.pay.show', ['token' => $token]);
        }

        return HouseholdInvoicePdf::download($order);
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        abort_unless(UsaPaymentsMembershipCheckoutService::isEnabled(), 503);

        $order = $this->enrollmentService->findPayableByToken($token);
        if (! $order || $order->isPaid()) {
            return redirect()
                ->route('household.pay.show', ['token' => $token])
                ->withErrors(['payment' => 'This payment link is no longer valid.']);
        }

        $validated = $request->validate([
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

        $order = $this->enrollmentService->processCardPayment($order, $validated['payment_token'], $validated);

        return redirect()
            ->route('household.pay.success', ['reference' => $order->reference]);
    }

    public function success(string $reference): View
    {
        return view('household.pay-success', [
            'reference' => $reference,
        ]);
    }
}
