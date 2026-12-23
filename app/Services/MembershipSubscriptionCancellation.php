<?php

namespace App\Services;

use App\Models\Membership;
use App\Services\UsaPayments\UsaPaymentsSubscriptionService;
use Illuminate\Validation\ValidationException;

class MembershipSubscriptionCancellation
{
    public function __construct(
        private readonly UsaPaymentsSubscriptionService $subscriptions,
    ) {}

    /**
     * Stop recurring billing. Coverage stays in place through the current end date.
     *
     * @throws ValidationException
     */
    public function cancel(Membership $membership): void
    {
        if (! $membership->canCancelSubscription()) {
            throw ValidationException::withMessages([
                'subscription' => 'This membership does not have an active subscription to cancel.',
            ]);
        }

        $subscriptionId = trim((string) $membership->billing_subscription_id);
        if ($subscriptionId !== '' && filled(config('usa_payments.security_key'))) {
            $response = $this->subscriptions->deleteSubscription($subscriptionId);
            if (! $response->isApproved()) {
                throw ValidationException::withMessages([
                    'subscription' => 'The payment gateway could not cancel this subscription. Try again.',
                ]);
            }
        }

        $membership->forceFill([
            'auto_renew' => false,
        ])->save();
    }

    /**
     * End this membership now and stop recurring billing so a replacement can be issued.
     *
     * @throws ValidationException
     */
    public function cancelMembership(Membership $membership): void
    {
        if (! $membership->canCancelMembership()) {
            throw ValidationException::withMessages([
                'membership' => 'This membership is already cancelled or expired.',
            ]);
        }

        $subscriptionId = trim((string) $membership->billing_subscription_id);
        if ($subscriptionId !== '' && filled(config('usa_payments.security_key'))) {
            $response = $this->subscriptions->deleteSubscription($subscriptionId);
            if (! $response->isApproved()) {
                throw ValidationException::withMessages([
                    'membership' => 'The payment gateway could not cancel this subscription. Try again.',
                ]);
            }
        }

        $membership->forceFill([
            'auto_renew' => false,
            'status' => Membership::STATUS_CANCELLED,
        ])->save();
    }
}
