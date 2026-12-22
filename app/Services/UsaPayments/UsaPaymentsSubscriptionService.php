<?php

namespace App\Services\UsaPayments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class UsaPaymentsSubscriptionService
{
    public function deleteSubscription(string $subscriptionId): UsaPaymentResponse
    {
        $response = Http::asForm()->post(config('usa_payments.transact_url'), [
            'security_key' => config('usa_payments.security_key'),
            'recurring' => 'delete_subscription',
            'subscription_id' => $subscriptionId,
        ]);

        return UsaPaymentResponse::fromHttpResponse($response);
    }

    public function updateSubscriptionPaymentMethod(string $subscriptionId, string $paymentToken): UsaPaymentResponse
    {
        $response = Http::asForm()->post(config('usa_payments.transact_url'), [
            'security_key' => config('usa_payments.security_key'),
            'recurring' => 'update_subscription',
            'subscription_id' => $subscriptionId,
            'payment_token' => $paymentToken,
        ]);

        return UsaPaymentResponse::fromHttpResponse($response);
    }

    /**
     * @param  array{
     *     phone?: ?string,
     *     company?: ?string,
     *     address1?: ?string,
     *     address2?: ?string,
     *     city?: ?string,
     *     state?: ?string,
     *     zip?: ?string,
     *     country?: ?string
     * }  $billing
     *
     * @throws ConnectionException
     */
    public function addSubscription(
        string $token,
        string $planId,
        string $email,
        string $firstName,
        string $lastName,
        float $amount,
        float $tax,
        ?string $description = null,
        array $billing = [],
    ): UsaPaymentResponse {
        $response = Http::asForm()->post(config('usa_payments.transact_url'), array_merge([
            'security_key' => config('usa_payments.security_key'),
            'type' => 'sale',
            'recurring' => 'add_subscription',
            'plan_id' => $planId,
            'payment_token' => $token,
            'amount' => round($amount, 2),
            'tax' => round($tax, 2),
            'order_description' => $description,
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'customer_receipt' => true,
        ], $this->billingPayload($billing)));

        return UsaPaymentResponse::fromHttpResponse($response);
    }

    /**
     * One-time card sale (no recurring subscription) — used for due company invoices.
     *
     * @param  array{
     *     phone?: ?string,
     *     company?: ?string,
     *     address1?: ?string,
     *     address2?: ?string,
     *     city?: ?string,
     *     state?: ?string,
     *     zip?: ?string,
     *     country?: ?string
     * }  $billing
     *
     * @throws ConnectionException
     */
    public function sale(
        string $token,
        string $email,
        string $firstName,
        string $lastName,
        float $amount,
        float $tax = 0.0,
        ?string $description = null,
        ?string $orderId = null,
        array $billing = [],
    ): UsaPaymentResponse {
        $payload = array_merge([
            'security_key' => config('usa_payments.security_key'),
            'type' => 'sale',
            'payment_token' => $token,
            'amount' => round($amount, 2),
            'tax' => round($tax, 2),
            'order_description' => $description,
            'email' => $email,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'customer_receipt' => true,
        ], $this->billingPayload($billing));

        if ($orderId !== null && trim($orderId) !== '') {
            $payload['orderid'] = substr(trim($orderId), 0, 50);
        }

        $response = Http::asForm()->post(config('usa_payments.transact_url'), $payload);

        return UsaPaymentResponse::fromHttpResponse($response);
    }

    /**
     * @param  array<string, mixed>  $billing
     * @return array<string, string>
     */
    private function billingPayload(array $billing): array
    {
        $map = [
            'phone' => 'phone',
            'company' => 'company',
            'address1' => 'address1',
            'address2' => 'address2',
            'city' => 'city',
            'state' => 'state',
            'zip' => 'zip',
            'country' => 'country',
        ];

        $out = [];
        foreach ($map as $key => $gatewayField) {
            if (! array_key_exists($key, $billing)) {
                continue;
            }
            $value = trim((string) ($billing[$key] ?? ''));
            if ($value === '') {
                continue;
            }
            if ($gatewayField === 'country') {
                $value = $this->normalizeCountry($value);
            }
            $out[$gatewayField] = $value;
        }

        return $out;
    }

    private function normalizeCountry(string $country): string
    {
        $normalized = strtoupper(trim($country));
        $aliases = [
            'USA' => 'US',
            'U.S.' => 'US',
            'U.S.A.' => 'US',
            'UNITED STATES' => 'US',
            'UNITED STATES OF AMERICA' => 'US',
            'HAITI' => 'HT',
            'RÉPUBLIQUE D\'HAÏTI' => 'HT',
            'REPUBLIQUE D\'HAITI' => 'HT',
            'CANADA' => 'CA',
            'DOMINICAN REPUBLIC' => 'DO',
            'FRANCE' => 'FR',
        ];

        if (isset($aliases[$normalized])) {
            return $aliases[$normalized];
        }

        // Already an ISO-ish 2-letter code.
        if (preg_match('/^[A-Z]{2}$/', $normalized) === 1) {
            return $normalized;
        }

        return $country;
    }
}
