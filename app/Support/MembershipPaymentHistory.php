<?php

namespace App\Support;

use App\Models\Membership;
use Illuminate\Support\Collection;

class MembershipPaymentHistory
{
    /**
     * Build payment/invoice rows for a retail (customer) membership.
     *
     * @return Collection<int, array{
     *     invoice: string,
     *     description: string,
     *     period: string,
     *     status: string,
     *     paid_at: ?\Illuminate\Support\Carbon,
     *     paid_at_label: string,
     *     amount: float,
     *     amount_label: string,
     *     subtotal: ?float,
     *     tax: ?float,
     *     interval: ?string,
     *     method: ?string,
     *     provider_reference: ?string
     * }>
     */
    public static function for(Membership $membership): Collection
    {
        $rows = collect();

        if ($membership->paid_at && $membership->payment_total_amount !== null) {
            $paidAt = $membership->paid_at;
            $method = $membership->enrollment_payment_method
                ? str_replace('_', ' ', (string) $membership->enrollment_payment_method)
                : 'online';

            $rows->push([
                'invoice' => sprintf('MEM-%d-%s', $membership->id, $paidAt->format('Ymd')),
                'description' => 'Enrollment payment ('.$method.')',
                'period' => $paidAt->format('M Y'),
                'status' => 'paid',
                'paid_at' => $paidAt,
                'paid_at_label' => $paidAt->format('M j, Y g:i A'),
                'amount' => (float) $membership->payment_total_amount,
                'amount_label' => number_format((float) $membership->payment_total_amount, 2),
                'subtotal' => $membership->payment_base_amount !== null ? (float) $membership->payment_base_amount : null,
                'tax' => $membership->payment_tax_amount !== null ? (float) $membership->payment_tax_amount : null,
                'interval' => $membership->payment_billing_interval ?: null,
                'method' => $method,
                'provider_reference' => $membership->billing_subscription_id ?: null,
            ]);
        }

        return $rows->values();
    }
}
