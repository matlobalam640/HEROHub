<?php

namespace App\Services;

use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Services\UsaPayments\UsaPaymentsSubscriptionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class UsaPaymentsMembershipCheckoutService
{
    public const REVIEW_CACHE_PREFIX = 'membership_usa_payments_checkout:';

    public static function isEnabled(): bool
    {
        return filled(config('usa_payments.security_key'))
            && filled(config('usa_payments.tokenization_key'));
    }

    public function usaPaymentsPlanId(Plan $plan, string $interval): ?string
    {
        $mapping = config('usa_payments.plan_ids.'.($plan->code ?? ''), []);
        if (! is_array($mapping) || $mapping === []) {
            return null;
        }

        $interval = strtolower($interval);
        if ($plan->billing_interval === 'one_time') {
            return $mapping['onetime'] ?? null;
        }

        if ($interval === 'monthly') {
            return $mapping['monthly'] ?? null;
        }

        if ($interval === 'yearly') {
            return $mapping['yearly'] ?? null;
        }

        return null;
    }

    /**
     * @return array{base: float, tax: float, total: float, rate: float, exempt: bool}|null
     */
    public function checkoutAmounts(Plan $plan, string $interval, ?Membership $membership = null): ?array
    {
        $base = $plan->unitAmountUsdForStripePlanChange($interval);
        if ($base === null && $plan->billing_interval === 'one_time') {
            $base = (float) ($plan->price ?? 0);
            $base = $base > 0 ? round($base, 2) : null;
        }

        if ($base === null || $base <= 0) {
            return null;
        }

        return \App\Support\TcaTax::split((float) $base, $membership?->company, $membership);
    }

    public function canCheckoutPlan(Plan $plan, string $interval, ?Membership $membership = null): bool
    {
        if (! self::isEnabled()) {
            return false;
        }

        return $this->usaPaymentsPlanId($plan, $interval) !== null
            && $this->checkoutAmounts($plan, $interval, $membership) !== null;
    }

    /**
     * @param  array<string, mixed>  $billingAddress
     */
    public function processCheckout(
        Membership $membership,
        Plan $plan,
        string $interval,
        User $user,
        string $paymentToken,
        array $billingAddress,
    ): Membership {
        $usaPlanId = $this->usaPaymentsPlanId($plan, $interval);
        // Prefer amounts already locked on the membership (includes order-total discounts).
        $storedTotal = (float) ($membership->payment_total_amount ?? 0);
        if ($storedTotal > 0) {
            $amounts = [
                'base' => (float) ($membership->payment_base_amount ?? 0),
                'discount' => (float) ($membership->payment_discount_amount ?? 0),
                'tax' => (float) ($membership->payment_tax_amount ?? 0),
                'total' => $storedTotal,
            ];
        } else {
            $amounts = $this->checkoutAmounts($plan, $interval, $membership);
        }

        if ($usaPlanId === null || $amounts === null) {
            throw ValidationException::withMessages([
                'plan' => 'This plan is not available for USA Payments checkout.',
            ]);
        }

        $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
        $firstName = trim((string) ($billingAddress['first_name'] ?? $primary?->first_name ?? ''));
        $lastName = trim((string) ($billingAddress['last_name'] ?? $primary?->last_name ?? ''));
        if ($firstName === '' || $lastName === '') {
            throw ValidationException::withMessages([
                'first_name' => 'First and last name are required.',
            ]);
        }

        $email = trim((string) ($billingAddress['email'] ?? $user->email));
        if ($email === '') {
            throw ValidationException::withMessages(['email' => 'Email is required.']);
        }

        $gateway = app(UsaPaymentsSubscriptionService::class);
        $response = $gateway->addSubscription(
            token: $paymentToken,
            planId: $usaPlanId,
            email: $email,
            firstName: $firstName,
            lastName: $lastName,
            amount: $amounts['total'],
            tax: $amounts['tax'],
            description: $plan->name,
        );

        $parsed = $response->getParsedResponse();
        if (! $response->isApproved()) {
            Log::warning('USA Payments checkout declined.', [
                'membership_id' => $membership->id,
                'plan_code' => $plan->code,
                'response_code' => $parsed['response_code'] ?? null,
            ]);

            throw ValidationException::withMessages([
                'payment' => $parsed['response_code_text'] ?: 'Payment was declined. Please check your card details and try again.',
            ]);
        }

        $subscriptionId = trim((string) ($parsed['subscription_id'] ?? $parsed['transactionid'] ?? ''));
        if ($subscriptionId === '') {
            $subscriptionId = 'usa-'.Str::uuid()->toString();
        }

        [$coverageStart, $coverageEnd, $nextBillingAt] = $this->resolveCoverageWindow($membership, $plan, $interval);
        $lifecycle = app(MembershipLifecycleService::class);
        $isRenewal = $lifecycle->hasStartedEnrollmentLifecycle($membership)
            || $membership->status === Membership::STATUS_ACTIVE;

        return DB::transaction(function () use (
            $membership,
            $plan,
            $subscriptionId,
            $coverageStart,
            $coverageEnd,
            $nextBillingAt,
            $lifecycle,
            $isRenewal,
        ) {
            if ($isRenewal) {
                $membership->update([
                    'plan_id' => $plan->id,
                    'status' => $membership->status === Membership::STATUS_EXPIRED
                        ? Membership::STATUS_PENDING_ENROLLMENT
                        : ($membership->status ?: Membership::STATUS_ACTIVE),
                    'auto_renew' => true,
                    'billing_provider' => 'usa_payments',
                    'billing_subscription_id' => $subscriptionId,
                    'coverage_starts_on' => $membership->coverage_starts_on ?? $coverageStart,
                    'coverage_ends_on' => $coverageEnd,
                    'billing_subscription_created_at' => $membership->billing_subscription_created_at ?? now(),
                    'billing_last_billing_at' => now()->toDateString(),
                    'billing_next_billing_at' => $nextBillingAt,
                    'billing_auto_collect' => true,
                    'paid_at' => $membership->paid_at ?? now(),
                ]);

                // Expired renewals need re-enrollment before benefits resume.
                if ($membership->fresh()->status === Membership::STATUS_PENDING_ENROLLMENT) {
                    return $lifecycle->markPaid($membership->fresh(['plan', 'members']));
                }

                return $membership->fresh(['plan', 'members']);
            }

            $membership->update([
                'plan_id' => $plan->id,
                'auto_renew' => true,
                'billing_provider' => 'usa_payments',
                'billing_subscription_id' => $subscriptionId,
                'billing_subscription_created_at' => $membership->billing_subscription_created_at ?? now(),
                'billing_last_billing_at' => now()->toDateString(),
                'billing_next_billing_at' => $nextBillingAt,
                'billing_auto_collect' => true,
            ]);

            return $lifecycle->markPaid($membership->fresh(['plan', 'members']));
        });
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: Carbon|null}
     */
    private function resolveCoverageWindow(Membership $membership, Plan $plan, string $interval): array
    {
        $today = now()->startOfDay();
        $currentEnd = $membership->coverage_ends_on?->copy()->startOfDay();
        $start = ($currentEnd && $currentEnd->greaterThanOrEqualTo($today))
            ? $currentEnd->copy()
            : $today->copy();

        if ($plan->billing_interval === 'one_time' && $plan->coverage_days) {
            $end = $start->copy()->addDays((int) $plan->coverage_days);

            return [$start, $end, null];
        }

        if ($interval === 'monthly' || ($plan->billing_interval === 'monthly' && $interval !== 'yearly')) {
            $end = $start->copy()->addMonth();
            $nextBilling = $end->copy();

            return [$start, $end, $nextBilling];
        }

        $end = $start->copy()->addYear();
        $nextBilling = $end->copy();

        return [$start, $end, $nextBilling];
    }
}
