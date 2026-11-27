<?php

namespace App\Services;

use App\Mail\Membership\AdminMembershipEventMail;
use App\Mail\Membership\UserMembershipEventMail;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Support\PortalInvite;
use App\Support\UsaPaymentsPlanMapper;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SubscriptionWebhookService
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{membership: Membership, created: bool, user: ?User}
     */
    public function sync(array $payload): array
    {
        $subscriptionId = trim((string) ($payload['subscription_id'] ?? ''));
        if ($subscriptionId === '') {
            throw ValidationException::withMessages(['subscription_id' => 'subscription_id is required.']);
        }

        $planCode = UsaPaymentsPlanMapper::portalPlanCodeFromWebhookPayload($payload);
        if ($planCode === null || $planCode === '') {
            throw ValidationException::withMessages(['plan' => 'Could not resolve a plan identifier from payload.']);
        }

        $plan = Plan::query()->where('code', $planCode)->first();
        if (! $plan) {
            throw ValidationException::withMessages(['plan' => "No portal plan matches code {$planCode}."]);
        }

        if ($plan->isBusinessCategory()) {
            throw ValidationException::withMessages([
                'plan' => 'Business and corporate plans must be enrolled via admin CSV migration, not AWS subscriptions.',
            ]);
        }

        $customer = $this->decodeJsonMaybe($payload['customer'] ?? null);
        $customer = is_array($customer) ? $customer : [];
        $email = $this->normalizeEmail(Arr::get($customer, 'email') ?? ($payload['email'] ?? null));
        if ($email === null) {
            throw ValidationException::withMessages(['customer.email' => 'Customer email is required to link a portal user.']);
        }

        $userCreated = false;
        $user = User::query()->where('email', $email)->first();
        if (! $user && config('heroportal.webhook_auto_create_users')) {
            $user = $this->createPortalUser($customer, $email);
            $userCreated = true;
        }
        if (! $user) {
            throw ValidationException::withMessages([
                'user' => 'No portal user exists for this email. Create the account first, or set HERO_WEBHOOK_AUTO_CREATE_USERS=true.',
            ]);
        }

        $membershipNumber = $this->resolveMembershipNumber($payload, $subscriptionId);
        $existing = Membership::query()->where('billing_subscription_id', $subscriptionId)->first();
        $status = $this->mapStatus((string) ($payload['status'] ?? ''), $existing);
        [$coverageStart, $coverageEnd] = $this->resolveCoverageDates($payload);
        $billingTimeline = $this->resolveBillingTimeline($payload);
        $billingProvider = $this->resolveBillingProvider($payload);
        $lifecycle = app(MembershipLifecycleService::class);
        $isPaidLifecycleStatus = in_array($status, [
            Membership::STATUS_PENDING_ENROLLMENT,
            Membership::STATUS_PENDING_ACTIVATION,
            Membership::STATUS_SCHEDULED,
            Membership::STATUS_ACTIVE,
        ], true);

        $result = DB::transaction(function () use (
            $payload,
            $plan,
            $user,
            $subscriptionId,
            $membershipNumber,
            $status,
            $coverageStart,
            $coverageEnd,
            $customer,
            $billingTimeline,
            $billingProvider,
            $existing,
            $lifecycle,
            $isPaidLifecycleStatus,
        ) {
            $customerId = (string) ($payload['customer_id'] ?? Arr::get($customer, 'customer_id') ?? '');

            $attributes = [
                'membership_number' => $membershipNumber,
                'plan_id' => $plan->id,
                'account_user_id' => $user->id,
                'auto_renew' => $this->inferAutoRenew($payload),
                'status' => $status,
                'billing_provider' => $billingProvider,
                'billing_customer_id' => $customerId !== '' ? $customerId : null,
                'billing_subscription_created_at' => $billingTimeline['billing_subscription_created_at'],
                'billing_next_billing_at' => $billingTimeline['billing_next_billing_at'],
                'billing_last_billing_at' => $billingTimeline['billing_last_billing_at'],
                'billing_auto_collect' => $billingTimeline['billing_auto_collect'],
            ];

            // New / unpaid→paid: do not set coverage dates from payment — enrollment + 120h decides start.
            if ($existing && $lifecycle->hasStartedEnrollmentLifecycle($existing)) {
                $attributes['coverage_starts_on'] = $existing->coverage_starts_on ?? $coverageStart;
                $attributes['coverage_ends_on'] = $existing->coverage_ends_on ?? $coverageEnd;
            } elseif ($status === Membership::STATUS_PENDING_ENROLLMENT) {
                $attributes['coverage_starts_on'] = null;
                $attributes['coverage_ends_on'] = null;
                $attributes['paid_at'] = $existing?->paid_at ?? now();
            } else {
                $attributes['coverage_starts_on'] = $coverageStart;
                $attributes['coverage_ends_on'] = $coverageEnd;
            }

            $membership = Membership::query()->updateOrCreate(
                ['billing_subscription_id' => $subscriptionId],
                $attributes
            );

            $created = $membership->wasRecentlyCreated;
            if ($isPaidLifecycleStatus && $membership->status === Membership::STATUS_PENDING_ENROLLMENT) {
                $lifecycle->markPaid($membership);
                $membership = $membership->fresh();
            }

            $this->syncPrimaryMember($membership, $customer, $user);

            return ['membership' => $membership, 'created' => $created];
        });

        $membership = $result['membership']->fresh(['plan']);

        $paymentInfo = $this->extractPaymentInfo($payload);

        if (config('heroportal.webhook_new_membership_mail')) {
            if ($result['created']) {
                $this->notifyMembershipCreated($membership, $user, $userCreated, $paymentInfo);
            } else {
                $this->notifyMembershipUpdated($membership, $user, $paymentInfo);
            }
        }

        return [
            'membership' => $membership,
            'created' => $result['created'],
            'user' => $user,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{
     *     amount:?float,
     *     tax:?float,
     *     currency:string,
     *     transaction_id:?string,
     *     gateway:string
     * }
     */
    private function extractPaymentInfo(array $payload): array
    {
        $payment = $this->decodeJsonMaybe($payload['payment'] ?? null);
        $payment = is_array($payment) ? $payment : [];

        $amount = Arr::get($payment, 'amount', Arr::get($payload, 'amount'));
        $tax = Arr::get($payment, 'tax', Arr::get($payload, 'tax'));
        $transactionId = trim((string) (
            Arr::get($payment, 'transaction_id')
            ?? Arr::get($payment, 'transactionid')
            ?? Arr::get($payload, 'transaction_id')
            ?? ''
        ));

        return [
            'amount' => is_numeric($amount) ? (float) $amount : null,
            'tax' => is_numeric($tax) ? (float) $tax : null,
            'currency' => strtoupper(trim((string) (Arr::get($payment, 'currency') ?? 'USD'))) ?: 'USD',
            'transaction_id' => $transactionId !== '' ? $transactionId : null,
            'gateway' => $this->resolveBillingProvider($payload) === 'usa_payments' ? 'USA Payments' : ucfirst((string) ($payload['billing_provider'] ?? 'billing gateway')),
        ];
    }

    /**
     * @param  array{amount:?float,tax:?float,currency:string,transaction_id:?string,gateway:string}  $paymentInfo
     * @return list<string>
     */
    private function paymentDetailLines(array $paymentInfo): array
    {
        $lines = [];
        if ($paymentInfo['amount'] !== null) {
            $lines[] = 'Payment received: $'.number_format($paymentInfo['amount'], 2).' '.$paymentInfo['currency'];
        }
        if ($paymentInfo['tax'] !== null) {
            $lines[] = 'Tax: $'.number_format($paymentInfo['tax'], 2).' '.$paymentInfo['currency'];
        }
        $lines[] = 'Gateway: '.$paymentInfo['gateway'];
        if ($paymentInfo['transaction_id']) {
            $lines[] = 'Gateway transaction ID: '.$paymentInfo['transaction_id'];
        }
        $lines[] = 'Date: '.now()->format('m.d.Y');

        return $lines;
    }

    /**
     * @param  array{amount:?float,tax:?float,currency:string,transaction_id:?string,gateway:string}  $paymentInfo
     */
    private function notifyMembershipCreated(Membership $membership, User $user, bool $userCreated, array $paymentInfo = []): void
    {
        $lifecycle = app(MembershipLifecycleService::class);

        if ($membership->status === Membership::STATUS_PENDING_ENROLLMENT) {
            $lifecycle->sendPaidPendingEnrollmentInvite($user, $membership, issueNewPassword: $userCreated);
        } elseif ($userCreated) {
            PortalInvite::sendCredentialsInvite(
                user: $user,
                subject: 'Your HERO membership portal invitation',
                headline: 'Your membership is ready in the portal.',
                detailLines: [
                    'Membership #: '.$membership->membership_number,
                    'Plan: '.($membership->plan?->name ?? '—'),
                    'Status: '.$lifecycle->statusLabel((string) $membership->status),
                    'A portal account was created for this email from your subscription.',
                ],
                issueNewPassword: true,
                actionLabel: 'Sign in to the portal',
                footerNote: 'If you did not request this, contact HERO support immediately.',
            );
        } else {
            Mail::to($user->email)->queue(new UserMembershipEventMail(
                user: $user,
                subjectLine: 'Your HERO membership was updated',
                headline: 'Your membership was updated in the portal.',
                membershipNumber: $membership->membership_number,
                planName: $membership->plan?->name,
                detailLines: [
                    'Status: '.$lifecycle->statusLabel((string) $membership->status),
                    'Your existing portal account has been linked to this subscription.',
                ],
                actionUrl: route('customer.membership', [], true),
                actionLabel: 'Open My membership',
                footerNote: 'If you did not request this, contact HERO support immediately.',
            ));
        }

        $this->notifyAdmins(
            subject: 'Admin alert: online payment / new membership — '.$user->email,
            headline: 'You received a membership payment sync in the HERO portal.',
            detailLines: array_values(array_filter(array_merge([
                'Member: '.$user->name.' <'.$user->email.'>',
                'Membership #: '.$membership->membership_number,
                'Plan: '.($membership->plan?->name ?? '—'),
                'Portal user newly created: '.($userCreated ? 'yes' : 'no'),
                'Billing subscription ID: '.($membership->billing_subscription_id ?: '—'),
            ], $this->paymentDetailLines($paymentInfo)))),
            membership: $membership,
        );
    }

    /**
     * @param  array{amount:?float,tax:?float,currency:string,transaction_id:?string,gateway:string}  $paymentInfo
     */
    private function notifyMembershipUpdated(Membership $membership, User $user, array $paymentInfo = []): void
    {
        Mail::to($user->email)->queue(new UserMembershipEventMail(
            user: $user,
            subjectLine: 'Your HERO membership was updated',
            headline: 'Your membership details were updated from billing sync.',
            membershipNumber: $membership->membership_number,
            planName: $membership->plan?->name,
            detailLines: [
                'Status: '.ucfirst((string) $membership->status),
                'Coverage start: '.($membership->coverage_starts_on?->toDateString() ?? '—'),
                'Coverage end: '.($membership->coverage_ends_on?->toDateString() ?? '—'),
                'Next billing date: '.($membership->billing_next_billing_at?->toDateString() ?? '—'),
            ],
            actionUrl: route('customer.membership', [], true),
            actionLabel: 'Review membership',
            footerNote: 'If these details are unexpected, contact HERO support.',
        ));

        $this->notifyAdmins(
            subject: 'Admin alert: membership payment / update — '.$user->email,
            headline: 'A membership payment or subscription update was synced to the HERO portal.',
            detailLines: array_values(array_filter(array_merge([
                'Member: '.$user->name.' <'.$user->email.'>',
                'Membership #: '.$membership->membership_number,
                'Plan: '.($membership->plan?->name ?? '—'),
                'Status: '.ucfirst((string) $membership->status),
                'Billing subscription ID: '.($membership->billing_subscription_id ?: '—'),
            ], $this->paymentDetailLines($paymentInfo)))),
            membership: $membership,
        );
    }

    private function notifyAdmins(string $subject, string $headline, array $detailLines, Membership $membership): void
    {
        $adminEmails = User::role('admin')
            ->whereNotNull('email')
            ->pluck('email')
            ->filter(fn ($email) => is_string($email) && $email !== '')
            ->unique()
            ->values()
            ->all();

        foreach ($adminEmails as $adminEmail) {
            Mail::to($adminEmail)->queue(new AdminMembershipEventMail(
                subjectLine: $subject,
                headline: $headline,
                detailLines: $detailLines,
                actionUrl: route('portal.membership.show', ['membership' => $membership->id], true),
                actionLabel: 'Open membership record',
            ));
        }
    }

    private function resolvePlanCode(array $payload): ?string
    {
        foreach (['plan_code', 'gateway_plan_code', 'membership_plan_code', 'plan_identifier', 'product_code', 'sku'] as $key) {
            $value = trim((string) ($payload[$key] ?? ''));
            if ($value !== '') {
                return $value;
            }
        }

        $lineItems = $this->decodeJsonMaybe($payload['line_items'] ?? null);
        if (is_array($lineItems) && isset($lineItems[0]) && is_array($lineItems[0])) {
            foreach (['code', 'plan_code', 'product_code', 'sku'] as $key) {
                $value = trim((string) ($lineItems[0][$key] ?? ''));
                if ($value !== '') {
                    return $value;
                }
            }
        }

        $plan = $this->decodeJsonMaybe($payload['plan'] ?? null);
        if (is_array($plan)) {
            foreach (['plan_code', 'code', 'product_code', 'sku'] as $key) {
                $value = trim((string) ($plan[$key] ?? ''));
                if ($value !== '') {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function resolveCoverageDates(array $payload): array
    {
        $start = $this->parseDate((string) ($payload['coverage_starts_on'] ?? $payload['start_date'] ?? $payload['activated_at'] ?? $payload['membership_start_date'] ?? ''));
        $end = $this->parseDate((string) ($payload['coverage_ends_on'] ?? $payload['current_term_ends_at'] ?? $payload['expires_at'] ?? $payload['membership_end_date'] ?? ''));

        return [$start, $end];
    }

    private function parseDate(string $value): ?Carbon
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{
     *     billing_subscription_created_at: ?Carbon,
     *     billing_next_billing_at: ?Carbon,
     *     billing_last_billing_at: ?Carbon,
     *     billing_auto_collect: ?bool
     * }
     */
    private function resolveBillingTimeline(array $payload): array
    {
        $createdAt = null;
        $createdTime = trim((string) ($payload['created_time'] ?? ''));
        if ($createdTime !== '') {
            try {
                $createdAt = Carbon::parse($createdTime);
            } catch (\Throwable) {
                $createdAt = null;
            }
        }
        if ($createdAt === null) {
            $createdAt = $this->parseDate((string) ($payload['created_at'] ?? $payload['created_date'] ?? ''));
        }

        $next = $this->parseDate((string) ($payload['next_billing_at'] ?? ''));
        $last = $this->parseDate((string) ($payload['last_billing_at'] ?? ''));
        $autoCollect = $this->parseBool($payload['auto_collect'] ?? null);

        return [
            'billing_subscription_created_at' => $createdAt,
            'billing_next_billing_at' => $next,
            'billing_last_billing_at' => $last,
            'billing_auto_collect' => $autoCollect,
        ];
    }

    private function parseBool(mixed $value): ?bool
    {
        if ($value === null) {
            return null;
        }
        if (is_bool($value)) {
            return $value;
        }
        $s = strtolower(trim((string) $value));

        return match ($s) {
            '1', 'true', 'yes', 'on' => true,
            '0', 'false', 'no', 'off' => false,
            default => null,
        };
    }

    private function mapStatus(string $status, ?Membership $existing = null): string
    {
        $mapped = match (strtolower(trim($status))) {
            'live', 'active', 'paid', 'success', 'succeeded', 'completed' => Membership::STATUS_PENDING_ENROLLMENT,
            'cancelled', 'canceled' => Membership::STATUS_CANCELLED,
            'expired' => Membership::STATUS_EXPIRED,
            'paused', 'unpaid', 'past_due', 'inactive' => Membership::STATUS_INACTIVE,
            default => Membership::STATUS_INACTIVE,
        };

        // Renewals / updates: do not reset enrolled or active members back to pending enrollment.
        if ($existing && app(MembershipLifecycleService::class)->hasStartedEnrollmentLifecycle($existing)) {
            if (! in_array($mapped, [Membership::STATUS_CANCELLED, Membership::STATUS_EXPIRED], true)) {
                return (string) $existing->status;
            }
        }

        return $mapped;
    }

    private function inferAutoRenew(array $payload): bool
    {
        $scheduledCancel = trim((string) ($payload['scheduled_cancellation_date'] ?? ''));
        if ($scheduledCancel !== '') {
            return false;
        }

        $status = strtolower((string) ($payload['status'] ?? ''));
        if ($status === 'cancelled' || $status === 'canceled' || $status === 'expired') {
            return false;
        }

        return true;
    }

    private function resolveBillingProvider(array $payload): string
    {
        $raw = strtolower(trim((string) ($payload['billing_provider'] ?? $payload['provider'] ?? $payload['source'] ?? 'manual')));

        return match ($raw) {
            'stripe' => 'stripe',
            'usa_payments', 'usa payments', 'usapayments' => 'usa_payments',
            'manual' => 'manual',
            default => 'manual',
        };
    }

    private function resolveMembershipNumber(array $payload, string $subscriptionId): string
    {
        $existing = Membership::query()->where('billing_subscription_id', $subscriptionId)->value('membership_number');
        if (is_string($existing) && $existing !== '') {
            return strtoupper($existing);
        }

        $direct = strtoupper(trim((string) ($payload['membership_number'] ?? '')));
        if ($direct !== '' && ! Membership::query()->where('membership_number', $direct)->exists()) {
            return $direct;
        }

        $subNo = trim((string) ($payload['subscription_number'] ?? ''));
        if ($subNo !== '') {
            $candidate = str_starts_with(strtoupper($subNo), 'SUB-')
                ? 'HERO-'.strtoupper($subNo)
                : 'HERO-SUB-'.strtoupper($subNo);
            if (! Membership::query()->where('membership_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'HERO-SUB-'.strtoupper(substr(sha1($subscriptionId), 0, 12));
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    private function syncPrimaryMember(Membership $membership, array $customer, User $user): void
    {
        $display = trim((string) (Arr::get($customer, 'display_name') ?: $user->name));
        $parts = preg_split('/\s+/', $display, 2, PREG_SPLIT_NO_EMPTY) ?: [];
        $first = $parts[0] ?? 'Member';
        $last = $parts[1] ?? 'Member';

        $primary = Member::query()->firstOrNew([
            'membership_id' => $membership->id,
            'is_primary' => true,
        ]);

        $primary->fill([
            'first_name' => $first,
            'last_name' => $last,
            'email' => $user->email,
            'phone' => trim((string) (Arr::get($customer, 'phone') ?? '')) ?: null,
            'country' => trim((string) (Arr::get($customer, 'country') ?? '')) ?: $primary->country,
            'city' => trim((string) (Arr::get($customer, 'city') ?? '')) ?: $primary->city,
        ]);

        if (! $primary->qr_token) {
            $primary->qr_token = (string) Str::uuid();
        }
        $primary->save();
    }

    /**
     * @param  array<string, mixed>  $customer
     */
    private function createPortalUser(array $customer, string $email): User
    {
        $display = trim((string) (Arr::get($customer, 'display_name') ?: $email));
        $name = $display !== '' ? $display : $email;

        $user = User::create([
            'name' => $name,
            'email' => $email,
            'password' => Str::password(32),
            'email_verified_at' => now(),
        ]);
        $user->assignRole('customer');

        return $user;
    }

    private function normalizeEmail(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $email = strtolower(trim($value));

        return $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private function decodeJsonMaybe(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        $trim = trim($value);
        if ($trim === '' || ($trim[0] !== '{' && $trim[0] !== '[')) {
            return $value;
        }

        $decoded = json_decode($value, true);

        return json_last_error() === JSON_ERROR_NONE ? $decoded : $value;
    }
}
