<?php

namespace App\Services;

use App\Models\Member;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Support\MembershipNumberGenerator;
use App\Support\EnrollmentTotalDiscount;
use App\Support\TcaTax;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class WalkInEnrollmentService
{
    /** @var list<string> */
    public const WALK_IN_PLAN_CATEGORIES = ['retail', 'business', 'corporate'];

    public const PAYMENT_LINK_TTL_HOURS = 72;

    public function __construct(
        private readonly MembershipNumberGenerator $membershipNumberGenerator = new MembershipNumberGenerator(),
        private readonly UsaPaymentsMembershipCheckoutService $checkoutService = new UsaPaymentsMembershipCheckoutService(),
    ) {}

    /**
     * @param  array{
     *     first_name: string,
     *     last_name: string,
     *     email: string,
     *     phone?: ?string,
     *     plan_id: int,
     * }  $data
     * @return array{user: User, membership: Membership, plan: Plan, user_created: bool, amounts: array{base: float, tax: float, total: float}}
     */
    public function createPendingRetailEnrollment(array $data, string $interval = 'yearly', string $paymentMethod = 'usa_payments'): array
    {
        return DB::transaction(function () use ($data, $interval, $paymentMethod) {
            $plan = $this->resolveWalkInPlan((int) $data['plan_id']);
            // tax_exempt may only be set by an admin controller (never customer self-serve).
            $taxExempt = (bool) ($data['tax_exempt'] ?? false);
            $discount = EnrollmentTotalDiscount::normalize(
                isset($data['discount_amount']) ? (string) $data['discount_amount'] : null
            );
            $amounts = $this->requireAmounts($plan, $interval, $taxExempt, $discount);
            $email = strtolower(trim($data['email']));
            [$user, $userCreated] = $this->resolveOrCreateCustomer($email, trim($data['first_name']), trim($data['last_name']));

            $membership = Membership::create([
                'membership_number' => $this->membershipNumberGenerator->nextWalkInNumber(),
                'plan_id' => $plan->id,
                'account_user_id' => $user->id,
                'company_id' => null,
                'partner_id' => null,
                'coverage_starts_on' => now()->toDateString(),
                'coverage_ends_on' => null,
                'auto_renew' => false,
                'status' => 'inactive',
                'billing_provider' => $paymentMethod === 'email_link' ? 'usa_payments' : 'manual',
                'enrollment_payment_method' => $paymentMethod,
                'payment_base_amount' => $amounts['base'],
                'payment_discount_amount' => $amounts['discount'],
                'payment_tax_amount' => $amounts['tax'],
                'payment_total_amount' => $amounts['total'],
                'payment_billing_interval' => $interval,
            ]);

            if ($taxExempt) {
                $membership->forceFill([
                    'tax_exempt' => true,
                    'tax_exempt_set_at' => now(),
                    'tax_exempt_set_by' => $data['tax_exempt_set_by'] ?? null,
                ])->save();
            }

            Member::create([
                'membership_id' => $membership->id,
                'is_primary' => true,
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'phone' => isset($data['phone']) ? trim((string) $data['phone']) ?: null : null,
                'email' => $email,
                'qr_token' => (string) Str::uuid(),
            ]);

            return [
                'user' => $user,
                'membership' => $membership->fresh(['members', 'plan']),
                'plan' => $plan,
                'user_created' => $userCreated,
                'amounts' => $amounts,
            ];
        });
    }

    /**
     * @param  array{
     *     first_name: string,
     *     last_name: string,
     *     email: string,
     *     phone?: ?string,
     *     plan_id: int,
     *     interval?: string,
     * }  $data
     * @return array{membership: Membership, amounts: array{base: float, tax: float, total: float}}
     */
    public function enrollRetailWithManualPayment(array $data, string $interval = 'yearly'): array
    {
        $result = DB::transaction(function () use ($data, $interval) {
            $plan = $this->resolveWalkInPlan((int) $data['plan_id']);
            $taxExempt = (bool) ($data['tax_exempt'] ?? false);
            $discount = EnrollmentTotalDiscount::normalize(
                isset($data['discount_amount']) ? (string) $data['discount_amount'] : null
            );
            $amounts = $this->requireAmounts($plan, $interval, $taxExempt, $discount);
            $email = strtolower(trim($data['email']));
            [$user, $userCreated] = $this->resolveOrCreateCustomer($email, trim($data['first_name']), trim($data['last_name']));

            $membership = Membership::create([
                'membership_number' => $this->membershipNumberGenerator->nextWalkInNumber(),
                'plan_id' => $plan->id,
                'account_user_id' => $user->id,
                'company_id' => null,
                'partner_id' => null,
                'coverage_starts_on' => null,
                'coverage_ends_on' => null,
                'auto_renew' => true,
                'status' => Membership::STATUS_PENDING_ENROLLMENT,
                'paid_at' => now(),
                'billing_provider' => 'manual',
                'enrollment_payment_method' => 'manual',
                'payment_base_amount' => $amounts['base'],
                'payment_discount_amount' => $amounts['discount'],
                'payment_tax_amount' => $amounts['tax'],
                'payment_total_amount' => $amounts['total'],
                'payment_billing_interval' => $interval,
            ]);

            if ($taxExempt) {
                $membership->forceFill([
                    'tax_exempt' => true,
                    'tax_exempt_set_at' => now(),
                    'tax_exempt_set_by' => $data['tax_exempt_set_by'] ?? null,
                ])->save();
            }

            Member::create([
                'membership_id' => $membership->id,
                'is_primary' => true,
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'phone' => isset($data['phone']) ? trim((string) $data['phone']) ?: null : null,
                'email' => $email,
                'qr_token' => (string) Str::uuid(),
            ]);

            return [
                'membership' => $membership->fresh(['members', 'plan']),
                'user' => $user,
                'user_created' => $userCreated,
                'amounts' => $amounts,
            ];
        });

        $this->sendWalkInInvite(
            $result['user'],
            $result['membership'],
            alwaysSend: true,
        );

        return [
            'membership' => $result['membership'],
            'amounts' => $result['amounts'],
        ];
    }

    /**
     * Create pending membership and email a guest USA Payments link.
     *
     * @param  array<string, mixed>  $data
     * @return array{membership: Membership, amounts: array{base: float, tax: float, total: float}, payment_url: string}
     */
    public function enrollWithEmailPaymentLink(array $data, string $interval = 'yearly'): array
    {
        if (! UsaPaymentsMembershipCheckoutService::isEnabled()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Online payments are not configured.',
            ]);
        }

        $created = $this->createPendingRetailEnrollment($data, $interval, 'email_link');
        $paymentUrl = $this->issuePaymentLink($created['membership']);
        $this->sendPaymentLinkEmail($created['user'], $created['membership'], $paymentUrl, $created['amounts']);

        return [
            'membership' => $created['membership']->fresh(['members', 'plan', 'accountUser']),
            'amounts' => $created['amounts'],
            'payment_url' => $paymentUrl,
        ];
    }

    public function issuePaymentLink(Membership $membership): string
    {
        $token = Str::random(64);
        $membership->forceFill([
            'payment_link_token' => $token,
            'payment_link_expires_at' => now()->addHours(self::PAYMENT_LINK_TTL_HOURS),
        ])->save();

        return route('walk-in.pay.show', ['token' => $token], true);
    }

    /**
     * @param  array{base: float, tax: float, total: float}  $amounts
     */
    public function sendPaymentLinkEmail(User $user, Membership $membership, string $paymentUrl, array $amounts): void
    {
        $membership->loadMissing('plan');
        $taxLine = TcaTax::taxLineLabel(membership: $membership).': $'.number_format((float) $amounts['tax'], 2);
        $discountLine = ((float) ($amounts['discount'] ?? 0)) > 0
            ? 'Discount: -$'.number_format((float) $amounts['discount'], 2)
            : null;

        Mail::to($user->email)->queue(new \App\Mail\Membership\UserMembershipEventMail(
            user: $user,
            subjectLine: 'Complete your HERO membership payment',
            headline: 'Your membership is reserved — complete payment to activate coverage.',
            membershipNumber: (string) $membership->membership_number,
            planName: $membership->plan?->name,
            detailLines: array_values(array_filter([
                'Membership #: '.$membership->membership_number,
                $membership->plan?->name ? 'Plan: '.$membership->plan->name : null,
                'Subtotal: $'.number_format((float) $amounts['base'], 2),
                $discountLine,
                $taxLine,
                'Total due: $'.number_format((float) $amounts['total'], 2),
                'This secure payment link expires in '.self::PAYMENT_LINK_TTL_HOURS.' hours.',
            ])),
            actionUrl: $paymentUrl,
            actionLabel: 'Pay now',
            footerNote: 'After payment succeeds, you will receive a separate email to create your portal password.',
        ));
    }

    public function findPayableByToken(string $token): ?Membership
    {
        $membership = Membership::query()
            ->with(['plan', 'members', 'accountUser'])
            ->where('payment_link_token', $token)
            ->first();

        if (! $membership) {
            return null;
        }

        if (in_array($membership->status, [
            Membership::STATUS_ACTIVE,
            Membership::STATUS_PENDING_ENROLLMENT,
            Membership::STATUS_PENDING_ACTIVATION,
            Membership::STATUS_SCHEDULED,
        ], true) && $membership->paid_at) {
            return $membership;
        }

        if ($membership->payment_link_expires_at && $membership->payment_link_expires_at->isPast()) {
            return null;
        }

        if ($membership->status !== Membership::STATUS_INACTIVE) {
            return null;
        }

        return $membership;
    }

    public function clearPaymentLink(Membership $membership): void
    {
        $membership->forceFill([
            'payment_link_token' => null,
            'payment_link_expires_at' => null,
        ])->save();
    }

    /**
     * Convert a pending walk-in (online / email-link) into an active cash/check membership
     * and send portal credentials.
     *
     * @return array{membership: Membership, user: User}
     */
    public function activatePendingWithManualPayment(Membership $membership): array
    {
        $membership->loadMissing(['plan', 'accountUser', 'members']);

        if (in_array($membership->status, [
            Membership::STATUS_ACTIVE,
            Membership::STATUS_PENDING_ACTIVATION,
            Membership::STATUS_SCHEDULED,
        ], true)) {
            throw ValidationException::withMessages([
                'membership' => 'This membership is already paid / enrolled.',
            ]);
        }

        if (! in_array($membership->status, [Membership::STATUS_INACTIVE, Membership::STATUS_PENDING_ENROLLMENT], true)) {
            throw ValidationException::withMessages([
                'membership' => 'Only pending walk-in memberships can be marked paid for cash/check.',
            ]);
        }

        if ($membership->company_id) {
            throw ValidationException::withMessages([
                'membership' => 'This action is only for individual walk-in memberships.',
            ]);
        }

        $user = $membership->accountUser;
        if (! $user) {
            throw ValidationException::withMessages([
                'membership' => 'This membership has no portal account to invite.',
            ]);
        }

        $plan = $membership->plan;
        if (! $plan) {
            throw ValidationException::withMessages([
                'membership' => 'This membership has no plan assigned.',
            ]);
        }

        $membership->forceFill([
            'auto_renew' => true,
            'billing_provider' => 'manual',
            'enrollment_payment_method' => 'manual',
            'payment_link_token' => null,
            'payment_link_expires_at' => null,
            'billing_subscription_id' => null,
            'billing_auto_collect' => false,
        ])->save();

        app(MembershipLifecycleService::class)->markPaid($membership->fresh());

        $this->sendWalkInInvite($user, $membership->fresh(['plan']), alwaysSend: true);

        return [
            'membership' => $membership->fresh(['plan', 'accountUser', 'members']),
            'user' => $user,
        ];
    }

    public function sendWalkInInvite(User $user, Membership $membership, bool $alwaysSend = true): void
    {
        if (! $alwaysSend) {
            return;
        }

        $membership->loadMissing('plan');

        app(MembershipLifecycleService::class)->sendPaidPendingEnrollmentInvite(
            $user,
            $membership,
            issueNewPassword: true,
        );
    }

    /**
     * @return array{base: float, discount: float, taxable: float, tax: float, total: float, rate: float, exempt: bool}
     */
    public function requireAmounts(Plan $plan, string $interval, bool $taxExempt = false, float $discountAmount = 0.0): array
    {
        $probe = null;
        if ($taxExempt) {
            $probe = new Membership;
            $probe->forceFill(['tax_exempt' => true]);
        }
        $amounts = $this->checkoutService->checkoutAmounts($plan, $interval, $probe);
        if ($amounts === null) {
            throw ValidationException::withMessages([
                'plan_id' => 'This plan does not have a valid price for the selected billing interval.',
            ]);
        }

        return EnrollmentTotalDiscount::apply((float) $amounts['base'], $discountAmount, null, $probe);
    }

    private function resolveWalkInPlan(int $planId): Plan
    {
        $plan = Plan::query()
            ->whereKey($planId)
            ->whereIn('category', self::WALK_IN_PLAN_CATEGORIES)
            ->where('active', true)
            ->first();

        if (! $plan) {
            throw ValidationException::withMessages([
                'plan_id' => 'Select a valid active plan.',
            ]);
        }

        return $plan;
    }

    /**
     * @return array{0: User, 1: bool}
     */
    private function resolveOrCreateCustomer(string $email, string $firstName, string $lastName): array
    {
        $user = User::query()->where('email', $email)->first();

        if ($user) {
            if ($user->hasRole('admin')) {
                throw ValidationException::withMessages([
                    'email' => 'This email cannot be used for a new enrollment.',
                ]);
            }

            $hasActive = Membership::query()
                ->where('account_user_id', $user->id)
                ->where('status', 'active')
                ->exists();

            if ($hasActive) {
                throw ValidationException::withMessages([
                    'email' => 'This person already has an active membership.',
                ]);
            }

            if (! $user->hasRole('customer')) {
                $user->assignRole('customer');
            }

            return [$user, false];
        }

        $user = User::create([
            'name' => trim($firstName.' '.$lastName),
            'email' => $email,
            'password' => Hash::make(Str::password(32)),
            'email_verified_at' => now(),
        ]);
        $user->assignRole('customer');

        return [$user, true];
    }

    private function coverageEndsOn(CarbonInterface $start, Plan $plan, string $interval): CarbonInterface
    {
        if ($plan->billing_interval === 'one_time' && $plan->coverage_days) {
            return $start->copy()->addDays((int) $plan->coverage_days);
        }

        if ($interval === 'monthly' || $plan->billing_interval === 'monthly') {
            return $start->copy()->addMonth();
        }

        return $start->copy()->addYear();
    }
}
