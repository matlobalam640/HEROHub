<?php

namespace App\Support;

use App\Models\HouseholdOrder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class HouseholdInvoicePdf
{
    public static function download(HouseholdOrder $order): Response
    {
        abort_if($order->status === HouseholdOrder::STATUS_CANCELLED, 404);

        $order->loadMissing(['lines.plan', 'lines.membership', 'memberships', 'accountUser']);
        abort_unless($order->lines->isNotEmpty(), 404);

        $pdf = Pdf::loadView('customer.membership.household-invoice-pdf', [
            'order' => $order,
            'brand' => InvoicePdfPresenter::brand(),
            'payerName' => $order->payerFullName(),
        ]);
        $pdf->setPaper('a4', 'portrait');

        $safeRef = preg_replace('/[^A-Za-z0-9_-]+/', '-', (string) $order->reference) ?: 'household';

        return $pdf->download('HERO-household-invoice-'.$safeRef.'.pdf');
    }
}
