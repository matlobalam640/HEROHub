<?php

namespace App\Services;

use App\Models\Company;
use App\Models\HouseholdOrder;
use App\Models\HouseholdOrderLine;
use App\Models\Member;
use App\Models\MemberDependent;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Services\UsaPayments\UsaPaymentsSubscriptionService;
use App\Support\DependentAgePolicy;
use App\Support\HouseholdDependentFormOptions;
use App\Support\MembershipNumberGenerator;
use App\Support\EnrollmentTotalDiscount;
use App\Support\TcaTax;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HouseholdEnrollmentService
{
    public const PAYMENT_LINK_TTL_HOURS = 72;

    public function __construct(
        private readonly MembershipNumberGenerator $membershipNumberGenerator = new MembershipNumberGenerator(),
        private readonly UsaPaymentsMembershipCheckoutService $checkoutService = new UsaPaymentsMembershipCheckoutService(),
    ) {}

    /**
     * Persist a household package as draft — no portal invite, no payment email.
     *
     * @param  array{
     *     payer_first_name: string,
     *     payer_last_name: string,
     *     payer_email: string,
     *     payer_phone?: ?string,
     *     payment_method?: ?string,
     *     tax_exempt?: bool,
     *     tax_exempt_set_by?: ?int,
     *     notes?: ?string,
     *     created_by?: ?int,
     *     lines: list<array{
     *         plan_id: int,
     *         billing_interval?: string,
     *         auto_renew?: bool,
     *         covered_people: list<array<string, mixed>>
     *     }>
     * }  $data
     */
    public function saveDraft(array $data, ?HouseholdOrder $existing = null): HouseholdOrder
    {
        if ($existing && ! $existing->isStaffEditable()) {
            throw ValidationException::withMessages([
                'draft' => 'Only draft or unpaid household packages can be edited this way.',
            ]);
        }

        $paymentMethod = $data['payment_method'] ?? null;
        if ($paymentMethod !== null && $paymentMethod !== '' && ! in_array($paymentMethod, ['manual', 'email_link', 'usa_payments'], true)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Choose a valid payment method.',
            ]);
        }

        $normalizedLines = $this->normalizeAndValidateLines($data['lines'] ?? [], (bool) ($data['tax_exempt'] ?? false));
        if ($normalizedLines === []) {
            throw ValidationException::withMessages([
                'lines' => 'Add at least one plan line with covered people.',
            ]);
        }

        $subtotal = round(collect($normalizedLines)->sum('line_total'), 2);
        $probe = null;
        if (! empty($data['tax_exempt'])) {
            $probe = new Membership;
            $probe->forceFill(['tax_exempt' => true]);
        }
        $discount = EnrollmentTotalDiscount::normalize(
            isset($data['discount_amount']) ? (string) $data['discount_amount'] : null
        );
        $taxSplit = EnrollmentTotalDiscount::apply($subtotal, $discount, null, $probe);
        $email = strtolower(trim($data['payer_email']));

        return DB::transaction(function () use ($data, $normalizedLines, $taxSplit, $paymentMethod, $email, $existing) {
            $keepAwaiting = $existing?->isAwaitingPayment() ?? false;
            $accountUserId = $existing?->account_user_id;

            if ($keepAwaiting) {
                [$user] = $this->resolveOrCreatePayer(
                    $email,
                    trim($data['payer_first_name']),
                    trim($data['payer_last_name']),
                );
                $accountUserId = $user->id;
                $user->forceFill([
                    'name' => trim(trim($data['payer_first_name']).' '.trim($data['payer_last_name'])),
                    'email' => $email,
                ])->save();
            }

            $payerType = ($data['payer_type'] ?? HouseholdOrder::PAYER_TYPE_INDIVIDUAL) === HouseholdOrder::PAYER_TYPE_COMPANY
                ? HouseholdOrder::PAYER_TYPE_COMPANY
                : HouseholdOrder::PAYER_TYPE_INDIVIDUAL;
            $companyName = $payerType === HouseholdOrder::PAYER_TYPE_COMPANY
                ? (trim((string) ($data['payer_company_name'] ?? '')) ?: null)
                : null;

            $attrs = [
                'status' => $keepAwaiting
                    ? HouseholdOrder::STATUS_AWAITING_PAYMENT
                    : HouseholdOrder::STATUS_DRAFT,
                'payer_first_name' => trim($data['payer_first_name']),
                'payer_last_name' => trim($data['payer_last_name']),
                'payer_email' => $email,
                'payer_phone' => isset($data['payer_phone']) ? trim((string) $data['payer_phone']) ?: null : null,
                'payer_type' => $payerType,
                'payer_company_name' => $companyName,
                'account_user_id' => $accountUserId,
                'payment_method' => $paymentMethod ?: ($existing?->payment_method),
                'payment_status' => 'unpaid',
                // Changing lines/totals invalidates any outstanding guest payment link.
                'payment_link_token' => null,
                'payment_link_expires_at' => null,
                'subtotal' => $taxSplit['base'],
                'discount_amount' => $taxSplit['discount'],
                'tax_amount' => $taxSplit['tax'],
                'total_amount' => $taxSplit['total'],
                'tax_exempt' => (bool) ($data['tax_exempt'] ?? false),
                'tax_exempt_set_at' => ! empty($data['tax_exempt']) ? now() : null,
                'tax_exempt_set_by' => $data['tax_exempt_set_by'] ?? null,
                'paid_at' => null,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
            ];

            if ($existing) {
                $existing->forceFill($attrs)->save();
                $order = $existing;
                $order->lines()->delete();
            } else {
                $order = HouseholdOrder::create(array_merge($attrs, [
                    'reference' => 'HH-'.strtoupper(Str::random(10)),
                    'created_by' => $data['created_by'] ?? null,
                ]));
            }

            foreach ($normalizedLines as $index => $line) {
                HouseholdOrderLine::create([
                    'household_order_id' => $order->id,
                    'sort_order' => $index,
                    'plan_id' => $line['plan_id'],
                    'billing_interval' => $line['billing_interval'],
                    'qty' => 1,
                    'auto_renew' => $line['auto_renew'],
                    'unit_price' => $line['unit_price'],
                    'line_total' => $line['line_total'],
                    'covered_people' => $line['covered_people'],
                ]);
            }

            $this->syncCompanyForPayer($order, $data);

            return $order->fresh(['lines.plan', 'createdBy', 'accountUser', 'company']);
        });
    }

    /**
     * @param  array{
     *     payer_first_name: string,
     *     payer_last_name: string,
     *     payer_email: string,
     *     payer_phone?: ?string,
     *     payment_method: string,
     *     tax_exempt?: bool,
     *     tax_exempt_set_by?: ?int,
     *     notes?: ?string,
     *     created_by?: ?int,
     *     lines: list<array{
     *         plan_id: int,
     *         billing_interval?: string,
     *         auto_renew?: bool,
     *         covered_people: list<array<string, mixed>>
     *     }>
     * }  $data
     * @return array{order: HouseholdOrder, payment_url?: string}
     */
    public function submit(array $data, ?HouseholdOrder $draft = null): array
    {
        if ($draft && ! $draft->isStaffEditable()) {
            throw ValidationException::withMessages([
                'draft' => 'This household package can no longer be edited.',
            ]);
        }

        $paymentMethod = (string) ($data['payment_method'] ?? 'manual');
        if (! in_array($paymentMethod, ['manual', 'email_link', 'usa_payments'], true)) {
            throw ValidationException::withMessages([
                'payment_method' => 'Choose a valid payment method.',
            ]);
        }

        if ($paymentMethod !== 'manual' && ! UsaPaymentsMembershipCheckoutService::isEnabled()) {
            throw ValidationException::withMessages([
                'payment_method' => 'Online payments are not configured.',
            ]);
        }

        $normalizedLines = $this->normalizeAndValidateLines($data['lines'] ?? [], (bool) ($data['tax_exempt'] ?? false));
        if ($normalizedLines === []) {
            throw ValidationException::withMessages([
                'lines' => 'Add at least one plan line with covered people.',
            ]);
        }

        $subtotal = round(collect($normalizedLines)->sum('line_total'), 2);
        $probe = null;
        if (! empty($data['tax_exempt'])) {
            $probe = new Membership;
            $probe->forceFill(['tax_exempt' => true]);
        }
        $discount = EnrollmentTotalDiscount::normalize(
            isset($data['discount_amount']) ? (string) $data['discount_amount'] : null
        );
        $taxSplit = EnrollmentTotalDiscount::apply($subtotal, $discount, null, $probe);

        $order = DB::transaction(function () use ($data, $normalizedLines, $taxSplit, $paymentMethod, $draft) {
            $email = strtolower(trim($data['payer_email']));
            [$user] = $this->resolveOrCreatePayer(
                $email,
                trim($data['payer_first_name']),
                trim($data['payer_last_name']),
            );

            $payerType = ($data['payer_type'] ?? HouseholdOrder::PAYER_TYPE_INDIVIDUAL) === HouseholdOrder::PAYER_TYPE_COMPANY
                ? HouseholdOrder::PAYER_TYPE_COMPANY
                : HouseholdOrder::PAYER_TYPE_INDIVIDUAL;
            $companyName = $payerType === HouseholdOrder::PAYER_TYPE_COMPANY
                ? (trim((string) ($data['payer_company_name'] ?? '')) ?: null)
                : null;

            $attrs = [
                'status' => $paymentMethod === 'manual'
                    ? HouseholdOrder::STATUS_PAID
                    : HouseholdOrder::STATUS_AWAITING_PAYMENT,
                'payer_first_name' => trim($data['payer_first_name']),
                'payer_last_name' => trim($data['payer_last_name']),
                'payer_email' => $email,
                'payer_phone' => isset($data['payer_phone']) ? trim((string) $data['payer_phone']) ?: null : null,
                'payer_type' => $payerType,
                'payer_company_name' => $companyName,
                'account_user_id' => $user->id,
                'payment_method' => $paymentMethod,
                'payment_status' => $paymentMethod === 'manual' ? 'paid' : 'unpaid',
                'subtotal' => $taxSplit['base'],
                'discount_amount' => $taxSplit['discount'],
                'tax_amount' => $taxSplit['tax'],
                'total_amount' => $taxSplit['total'],
                'tax_exempt' => (bool) ($data['tax_exempt'] ?? false),
                'tax_exempt_set_at' => ! empty($data['tax_exempt']) ? now() : null,
                'tax_exempt_set_by' => $data['tax_exempt_set_by'] ?? null,
                'paid_at' => $paymentMethod === 'manual' ? now() : null,
                'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
            ];

            if ($draft) {
                $draft->forceFill($attrs)->save();
                $order = $draft;
                $order->lines()->delete();
            } else {
                $order = HouseholdOrder::create(array_merge($attrs, [
                    'reference' => 'HH-'.strtoupper(Str::random(10)),
                    'created_by' => $data['created_by'] ?? null,
                ]));
            }

            foreach ($normalizedLines as $index => $line) {
                HouseholdOrderLine::create([
                    'household_order_id' => $order->id,
                    'sort_order' => $index,
                    'plan_id' => $line['plan_id'],
                    'billing_interval' => $line['billing_interval'],
                    'qty' => 1,
                    'auto_renew' => $line['auto_renew'],
                    'unit_price' => $line['unit_price'],
                    'line_total' => $line['line_total'],
                    'covered_people' => $line['covered_people'],
                ]);
            }

            $this->syncCompanyForPayer($order, $data);

            return $order->fresh(['lines.plan', 'accountUser', 'company']);
        });

        if ($paymentMethod === 'manual') {
            $this->fulfillPaidOrder($order->fresh(['lines.plan', 'accountUser']), [
                'payment_provider' => 'manual',
                'payment_reference' => 'cash-check',
            ]);

            return ['order' => $order->fresh(['lines.plan', 'memberships', 'accountUser'])];
        }

        if ($paymentMethod === 'email_link') {
            $paymentUrl = $this->issuePaymentLink($order);
            $this->sendPaymentLinkEmail($order->fresh(['lines.plan', 'accountUser']), $paymentUrl);

            return [
                'order' => $order->fresh(['lines.plan', 'accountUser']),
                'payment_url' => $paymentUrl,
            ];
        }

        // Card-on-device: order stays awaiting_payment until checkout completes.
        return ['order' => $order->fresh(['lines.plan', 'accountUser'])];
    }

    public function issuePaymentLink(HouseholdOrder $order): string
    {
        $token = Str::random(64);
        $order->forceFill([
            'payment_link_token' => $token,
            'payment_link_expires_at' => now()->addHours(self::PAYMENT_LINK_TTL_HOURS),
            'status' => HouseholdOrder::STATUS_AWAITING_PAYMENT,
            'payment_status' => 'unpaid',
        ])->save();

        return route('household.pay.show', ['token' => $token], true);
    }

    public function sendPaymentLinkEmail(HouseholdOrder $order, string $paymentUrl): void
    {
        $user = $order->accountUser;
        if (! $user) {
            return;
        }

        $order->loadMissing('lines.plan');
        $planSummary = $order->lines
            ->map(fn (HouseholdOrderLine $line) => ($line->plan?->name ?? 'Plan').' × 1')
            ->implode(', ');

        Mail::to($user->email)->queue(new \App\Mail\Membership\UserMembershipEventMail(
            user: $user,
            subjectLine: 'Complete your HERO household membership payment',
            headline: 'Your household package is reserved — complete payment to activate coverage.',
            membershipNumber: $order->reference,
            planName: 'Household package',
            detailLines: array_values(array_filter([
                'Reference: '.$order->reference,
                $planSummary !== '' ? 'Plans: '.$planSummary : null,
                'Subtotal: $'.number_format((float) $order->subtotal, 2),
                ((float) $order->discount_amount > 0)
                    ? 'Discount: -$'.number_format((float) $order->discount_amount, 2)
                    : null,
                ($order->tax_exempt ? 'Tax exempt' : ('TCA: $'.number_format((float) $order->tax_amount, 2))),
                'Total due: $'.number_format((float) $order->total_amount, 2),
                'This secure payment link expires in '.self::PAYMENT_LINK_TTL_HOURS.' hours.',
            ])),
            actionUrl: $paymentUrl,
            actionLabel: 'Pay now',
            footerNote: 'After payment succeeds, you will receive a separate email to create your portal password. All memberships in this package appear under one login.',
        ));
    }

    public function findPayableByToken(string $token): ?HouseholdOrder
    {
        $order = HouseholdOrder::query()
            ->with(['lines.plan', 'accountUser'])
            ->where('payment_link_token', $token)
            ->first();

        if (! $order) {
            return null;
        }

        if ($order->isPaid()) {
            return $order;
        }

        if ($order->payment_link_expires_at && $order->payment_link_expires_at->isPast()) {
            return null;
        }

        if (! $order->isAwaitingPayment()) {
            return null;
        }

        return $order;
    }

    /**
     * @param  array<string, mixed>  $billingAddress
     */
    public function processCardPayment(HouseholdOrder $order, string $paymentToken, array $billingAddress): HouseholdOrder
    {
        if ($order->isPaid()) {
            return $order->fresh(['lines.plan', 'memberships', 'accountUser']);
        }

        if (! UsaPaymentsMembershipCheckoutService::isEnabled()) {
            throw ValidationException::withMessages([
                'payment' => 'Online payment is temporarily unavailable.',
            ]);
        }

        $order->loadMissing(['lines.plan', 'accountUser']);
        $firstPlan = $order->lines->first()?->plan;
        $interval = (string) ($order->lines->first()?->billing_interval ?: 'yearly');
        $gatewayPlanId = $firstPlan
            ? $this->checkoutService->usaPaymentsPlanId($firstPlan, $interval)
            : null;
        if ($gatewayPlanId === null) {
            $gatewayPlanId = trim((string) config('usa_payments.b2b_cart_plan_id', '')) ?: null;
        }
        if ($gatewayPlanId === null) {
            throw ValidationException::withMessages([
                'payment' => 'Payment plan is not configured for this household package.',
            ]);
        }

        $firstName = trim((string) ($billingAddress['first_name'] ?? $order->payer_first_name));
        $lastName = trim((string) ($billingAddress['last_name'] ?? $order->payer_last_name));
        $email = strtolower(trim((string) ($billingAddress['email'] ?? $order->payer_email)));
        if ($firstName === '' || $lastName === '' || $email === '') {
            throw ValidationException::withMessages([
                'first_name' => 'Billing name and email are required.',
            ]);
        }

        $anyAutoRenew = $order->lines->contains(fn (HouseholdOrderLine $line) => $line->auto_renew);
        $gateway = app(UsaPaymentsSubscriptionService::class);
        $billing = $this->gatewayBillingFromAddress($billingAddress);

        if ($anyAutoRenew) {
            $response = $gateway->addSubscription(
                token: $paymentToken,
                planId: $gatewayPlanId,
                email: $email,
                firstName: $firstName,
                lastName: $lastName,
                amount: (float) $order->total_amount,
                tax: (float) $order->tax_amount,
                description: 'Household package '.$order->reference,
                billing: $billing,
            );
        } else {
            $response = $gateway->sale(
                token: $paymentToken,
                email: $email,
                firstName: $firstName,
                lastName: $lastName,
                amount: (float) $order->total_amount,
                tax: (float) $order->tax_amount,
                description: 'Household package '.$order->reference,
                orderId: $order->reference,
                billing: $billing,
            );
        }

        $parsed = $response->getParsedResponse();
        if (! $response->isApproved()) {
            $gatewayText = trim((string) ($parsed['responsetext'] ?? ''));
            Log::warning('Household USA Payments declined.', [
                'reference' => $order->reference,
                'response_code' => $parsed['response_code'] ?? null,
                'responsetext' => $gatewayText !== '' ? $gatewayText : null,
            ]);
            throw ValidationException::withMessages([
                'payment' => $this->formatGatewayDeclineMessage($parsed),
            ]);
        }

        $paymentRef = trim((string) ($parsed['subscription_id'] ?? $parsed['transactionid'] ?? ''));
        if ($paymentRef === '') {
            $paymentRef = 'usa-hh-'.Str::uuid()->toString();
        }

        return $this->fulfillPaidOrder($order->fresh(['lines.plan', 'accountUser']), [
            'payment_provider' => 'usa_payments',
            'payment_reference' => $paymentRef,
            'payment_method' => $order->payment_method ?: 'usa_payments',
        ]);
    }

    /**
     * @param  array{payment_provider?: string, payment_reference?: string, payment_method?: string}  $paymentMeta
     */
    public function fulfillPaidOrder(HouseholdOrder $order, array $paymentMeta = []): HouseholdOrder
    {
        if ($order->memberships()->exists() && $order->isPaid()) {
            return $order->fresh(['lines.plan', 'memberships.plan', 'accountUser']);
        }

        return DB::transaction(function () use ($order, $paymentMeta) {
            $order->loadMissing(['lines.plan', 'accountUser']);
            $user = $order->accountUser;
            if (! $user) {
                throw ValidationException::withMessages([
                    'payer_email' => 'Household order has no portal account.',
                ]);
            }

            $lineCount = max(1, $order->lines->count());
            $taxPerLine = round(((float) $order->tax_amount) / $lineCount, 2);
            $discountPerLine = round(((float) $order->discount_amount) / $lineCount, 2);
            $taxAssigned = 0.0;
            $discountAssigned = 0.0;

            foreach ($order->lines as $index => $line) {
                $isLast = $index === $order->lines->count() - 1;
                $lineTax = $isLast
                    ? round(((float) $order->tax_amount) - $taxAssigned, 2)
                    : $taxPerLine;
                $lineDiscount = $isLast
                    ? round(((float) $order->discount_amount) - $discountAssigned, 2)
                    : $discountPerLine;
                $taxAssigned += $lineTax;
                $discountAssigned += $lineDiscount;
                $lineTotal = round((float) $line->line_total - $lineDiscount + $lineTax, 2);

                $membership = $this->createMembershipFromLine(
                    order: $order,
                    line: $line,
                    user: $user,
                    paymentMeta: $paymentMeta,
                    amounts: [
                        'base' => (float) $line->line_total,
                        'discount' => $lineDiscount,
                        'tax' => $lineTax,
                        'total' => $lineTotal,
                    ],
                );

                $line->forceFill(['membership_id' => $membership->id])->save();
            }

            $order->forceFill([
                'status' => HouseholdOrder::STATUS_PAID,
                'payment_status' => 'paid',
                'paid_at' => $order->paid_at ?? now(),
                'payment_provider' => $paymentMeta['payment_provider'] ?? $order->payment_provider,
                'payment_reference' => $paymentMeta['payment_reference'] ?? $order->payment_reference,
                'payment_method' => $paymentMeta['payment_method'] ?? $order->payment_method,
                'payment_link_token' => null,
                'payment_link_expires_at' => null,
            ])->save();

            $created = $order->memberships()->with('plan')->orderBy('id')->get();
            if ($created->isNotEmpty()) {
                app(MembershipLifecycleService::class)->sendHouseholdPendingEnrollmentInvite(
                    $user,
                    $created,
                    issueNewPassword: true,
                );
            }

            return $order->fresh(['lines.plan', 'memberships.plan', 'accountUser']);
        });
    }

    /**
     * @param  array{payment_provider?: string, payment_reference?: string, payment_method?: string}  $paymentMeta
     */
    private function resolveBillingSubscriptionId(HouseholdOrderLine $line, string $provider, array $paymentMeta): ?string
    {
        if ($provider !== 'usa_payments' || ! $line->auto_renew) {
            return null;
        }

        $ref = trim((string) ($paymentMeta['payment_reference'] ?? ''));
        if ($ref === '') {
            return null;
        }

        $alreadyUsed = Membership::query()
            ->where('billing_subscription_id', $ref)
            ->exists();

        return $alreadyUsed ? null : $ref;
    }

    /**
     * @param  array{base: float, tax: float, total: float}  $amounts
     * @param  array{payment_provider?: string, payment_reference?: string, payment_method?: string}  $paymentMeta
     */
    private function createMembershipFromLine(
        HouseholdOrder $order,
        HouseholdOrderLine $line,
        User $user,
        array $paymentMeta,
        array $amounts,
    ): Membership {
        $plan = $line->plan;
        if (! $plan) {
            throw ValidationException::withMessages([
                'lines' => 'A household line is missing its plan.',
            ]);
        }

        $people = $line->covered_people ?? [];
        $primary = $line->primaryPerson() ?? [
            'first_name' => $order->payer_first_name,
            'last_name' => $order->payer_last_name,
            'email' => $order->payer_email,
            'phone' => $order->payer_phone,
        ];

        $paymentMethod = $paymentMeta['payment_method'] ?? $order->payment_method ?? 'manual';
        $provider = $paymentMeta['payment_provider'] ?? ($paymentMethod === 'manual' ? 'manual' : 'usa_payments');

        $membership = Membership::create([
            'membership_number' => $this->membershipNumberGenerator->nextWalkInNumber(),
            'plan_id' => $plan->id,
            'account_user_id' => $user->id,
            'company_id' => $order->company_id,
            'partner_id' => null,
            'household_order_id' => $order->id,
            'coverage_starts_on' => null,
            'coverage_ends_on' => null,
            'auto_renew' => (bool) $line->auto_renew,
            'status' => Membership::STATUS_PENDING_ENROLLMENT,
            'paid_at' => now(),
            'billing_provider' => $provider === 'usa_payments' ? 'usa_payments' : 'manual',
            'billing_auto_collect' => (bool) $line->auto_renew && $provider === 'usa_payments',
            // Gateway subscription ids are unique. Combined household checkout yields one
            // gateway reference — attach it to the first auto-renew line only; others keep
            // auto_renew=true for follow-up per-membership subscriptions.
            'billing_subscription_id' => $this->resolveBillingSubscriptionId($line, $provider, $paymentMeta),
            'enrollment_payment_method' => $paymentMethod,
            'payment_base_amount' => $amounts['base'],
            'payment_discount_amount' => $amounts['discount'] ?? 0,
            'payment_tax_amount' => $amounts['tax'],
            'payment_total_amount' => $amounts['total'],
            'payment_billing_interval' => $line->billing_interval,
        ]);

        if ($order->tax_exempt) {
            $membership->forceFill([
                'tax_exempt' => true,
                'tax_exempt_set_at' => $order->tax_exempt_set_at ?? now(),
                'tax_exempt_set_by' => $order->tax_exempt_set_by,
            ])->save();
        }

        app(MembershipLifecycleService::class)->markPaid($membership->fresh());

        Member::create([
            'membership_id' => $membership->id,
            'is_primary' => true,
            'first_name' => trim((string) ($primary['first_name'] ?? $order->payer_first_name)),
            'last_name' => trim((string) ($primary['last_name'] ?? $order->payer_last_name)),
            'phone' => isset($primary['phone']) ? trim((string) $primary['phone']) ?: null : $order->payer_phone,
            'email' => isset($primary['email']) ? strtolower(trim((string) $primary['email'])) ?: $order->payer_email : $order->payer_email,
            'date_of_birth' => filled($primary['date_of_birth'] ?? null) ? $primary['date_of_birth'] : null,
            'gender' => isset($primary['gender']) ? trim((string) $primary['gender']) ?: null : null,
            'qr_token' => (string) Str::uuid(),
        ]);

        if ($plan->allowsFamilyDependents() || $plan->coverageFormVariant() === 'family') {
            foreach ($people as $person) {
                $relationship = strtolower(trim((string) ($person['relationship'] ?? $person['role'] ?? '')));
                $isPrimaryPerson = (bool) ($person['is_primary'] ?? false)
                    || in_array($relationship, ['primary', 'member', ''], true);

                if ($isPrimaryPerson) {
                    continue;
                }

                DependentAgePolicy::assertChildEligible(
                    $relationship,
                    $person['date_of_birth'] ?? null,
                );

                MemberDependent::create([
                    'membership_id' => $membership->id,
                    'relationship' => $relationship !== '' ? $relationship : 'dependent',
                    'first_name' => trim((string) ($person['first_name'] ?? '')),
                    'last_name' => trim((string) ($person['last_name'] ?? '')),
                    'date_of_birth' => filled($person['date_of_birth'] ?? null) ? $person['date_of_birth'] : null,
                    'gender' => isset($person['gender']) ? trim((string) $person['gender']) ?: null : null,
                    'phone' => isset($person['phone']) ? trim((string) $person['phone']) ?: null : null,
                ]);
            }
        }

        return $membership->fresh(['plan', 'members', 'dependents']);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{plan_id:int,billing_interval:string,auto_renew:bool,unit_price:float,line_total:float,covered_people:list<array<string,mixed>>}>
     */
    private function normalizeAndValidateLines(array $lines, bool $taxExempt): array
    {
        $normalized = [];

        foreach (array_values($lines) as $index => $raw) {
            $planId = (int) ($raw['plan_id'] ?? 0);
            $plan = Plan::query()
                ->whereKey($planId)
                ->whereIn('category', WalkInEnrollmentService::WALK_IN_PLAN_CATEGORIES)
                ->where('active', true)
                ->first();

            if (! $plan) {
                throw ValidationException::withMessages([
                    "lines.$index.plan_id" => 'Select a valid active plan for each line.',
                ]);
            }

            $interval = (string) ($raw['billing_interval'] ?? 'yearly');
            if (! in_array($interval, ['monthly', 'yearly', 'onetime'], true)) {
                $interval = $plan->billing_interval === 'monthly' ? 'monthly' : 'yearly';
            }
            if ($plan->billing_interval === 'one_time') {
                $interval = 'onetime';
            }

            $probe = null;
            if ($taxExempt) {
                $probe = new Membership;
                $probe->forceFill(['tax_exempt' => true]);
            }
            $amounts = $this->checkoutService->checkoutAmounts($plan, $interval, $probe);
            if ($amounts === null) {
                throw ValidationException::withMessages([
                    "lines.$index.plan_id" => 'Plan '.$plan->code.' has no price for the selected interval.',
                ]);
            }

            $people = $this->normalizePeople($raw['covered_people'] ?? [], $index);
            if ($people === []) {
                throw ValidationException::withMessages([
                    "lines.$index.covered_people" => 'Add at least one covered person for each plan line.',
                ]);
            }

            $isFamily = $plan->allowsFamilyDependents() || $plan->coverageFormVariant() === 'family';
            if ($isFamily) {
                HouseholdDependentFormOptions::assertFamilyCoveredPeople($people, "lines.$index.covered_people");
                DependentAgePolicy::assertCoveredPeopleEligible($people);
                $capacity = $plan->householdMemberCapacity();
                if (count($people) > $capacity) {
                    throw ValidationException::withMessages([
                        "lines.$index.covered_people" => 'This family plan covers up to '.$capacity.' people. Move adult children to Individual plans.',
                    ]);
                }
            } elseif (count($people) > 1) {
                throw ValidationException::withMessages([
                    "lines.$index.covered_people" => 'Individual plans cover one person each.',
                ]);
            }

            $autoRenew = array_key_exists('auto_renew', $raw)
                ? (bool) $raw['auto_renew']
                : $interval !== 'onetime';

            $normalized[] = [
                'plan_id' => $plan->id,
                'billing_interval' => $interval,
                'auto_renew' => $autoRenew,
                'unit_price' => (float) $amounts['base'],
                'line_total' => (float) $amounts['base'],
                'covered_people' => $people,
            ];
        }

        return $normalized;
    }

    /**
     * @param  mixed  $people
     * @return list<array<string, mixed>>
     */
    private function normalizePeople(mixed $people, int $lineIndex): array
    {
        if (! is_array($people)) {
            return [];
        }

        $out = [];
        foreach (array_values($people) as $pIndex => $person) {
            if (! is_array($person)) {
                continue;
            }
            $first = trim((string) ($person['first_name'] ?? ''));
            $last = trim((string) ($person['last_name'] ?? ''));
            if ($first === '' || $last === '') {
                throw ValidationException::withMessages([
                    "lines.$lineIndex.covered_people.$pIndex.first_name" => 'Each covered person needs a first and last name.',
                ]);
            }

            $dob = trim((string) ($person['date_of_birth'] ?? ''));
            if ($dob === '') {
                throw ValidationException::withMessages([
                    "lines.$lineIndex.covered_people.$pIndex.date_of_birth" => 'Date of birth is required for each covered person.',
                ]);
            }

            $out[] = [
                'first_name' => $first,
                'last_name' => $last,
                'date_of_birth' => $dob,
                'gender' => isset($person['gender']) ? trim((string) $person['gender']) ?: null : null,
                'relationship' => isset($person['relationship']) ? trim((string) $person['relationship']) ?: null : null,
                'role' => isset($person['role']) ? trim((string) $person['role']) ?: null : null,
                'is_primary' => (bool) ($person['is_primary'] ?? false),
                'phone' => isset($person['phone']) ? trim((string) $person['phone']) ?: null : null,
                'email' => isset($person['email']) ? strtolower(trim((string) $person['email'])) ?: null : null,
            ];
        }

        if ($out !== [] && ! collect($out)->contains(fn ($p) => ! empty($p['is_primary']) || in_array(strtolower((string) ($p['role'] ?? '')), ['primary', ''], true))) {
            $out[0]['is_primary'] = true;
            $out[0]['role'] = $out[0]['role'] ?: 'primary';
        }

        return $out;
    }

    /**
     * @return array{0: User, 1: bool}
     */
    private function resolveOrCreatePayer(string $email, string $firstName, string $lastName): array
    {
        $user = User::query()->where('email', $email)->first();

        if ($user) {
            if ($user->hasRole('admin')) {
                throw ValidationException::withMessages([
                    'payer_email' => 'This email cannot be used for a new enrollment.',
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

    /**
     * Map guest checkout billing fields onto USA Payments / NMI sale parameters.
     *
     * @param  array<string, mixed>  $billingAddress
     * @return array{
     *     phone?: ?string,
     *     company?: ?string,
     *     address1?: ?string,
     *     city?: ?string,
     *     state?: ?string,
     *     zip?: ?string,
     *     country?: ?string
     * }
     */
    private function gatewayBillingFromAddress(array $billingAddress): array
    {
        return [
            'phone' => isset($billingAddress['phone']) ? trim((string) $billingAddress['phone']) ?: null : null,
            'company' => isset($billingAddress['company']) ? trim((string) $billingAddress['company']) ?: null : null,
            'address1' => isset($billingAddress['street']) ? trim((string) $billingAddress['street']) ?: null : null,
            'city' => isset($billingAddress['city']) ? trim((string) $billingAddress['city']) ?: null : null,
            'state' => isset($billingAddress['state']) ? trim((string) $billingAddress['state']) ?: null : null,
            'zip' => isset($billingAddress['zip_code']) ? trim((string) $billingAddress['zip_code']) ?: null : null,
            'country' => isset($billingAddress['country']) ? trim((string) $billingAddress['country']) ?: null : null,
        ];
    }

    /**
     * Prefer the gateway's raw responsetext when it adds detail beyond the mapped code label.
     *
     * @param  array<string, mixed>  $parsed
     */
    private function formatGatewayDeclineMessage(array $parsed): string
    {
        $codeText = trim((string) ($parsed['response_code_text'] ?? ''));
        $rawText = trim((string) ($parsed['responsetext'] ?? ''));

        if ($rawText !== '' && strcasecmp($rawText, $codeText) !== 0) {
            if ($codeText !== '') {
                return $codeText.': '.$rawText;
            }

            return $rawText;
        }

        return $codeText !== ''
            ? $codeText
            : 'Payment was declined. Please check your card details and try again.';
    }

    /**
     * When the household payer is a company, ensure a Companies directory row exists and is linked.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncCompanyForPayer(HouseholdOrder $order, array $data): void
    {
        $payerType = ($data['payer_type'] ?? $order->payer_type) === HouseholdOrder::PAYER_TYPE_COMPANY
            ? HouseholdOrder::PAYER_TYPE_COMPANY
            : HouseholdOrder::PAYER_TYPE_INDIVIDUAL;

        if ($payerType !== HouseholdOrder::PAYER_TYPE_COMPANY) {
            if ($order->company_id !== null) {
                $order->forceFill(['company_id' => null])->save();
            }

            return;
        }

        $companyName = trim((string) ($data['payer_company_name'] ?? $order->payer_company_name ?? ''));
        if ($companyName === '') {
            throw ValidationException::withMessages([
                'payer_company_name' => 'Company name is required when the payer is a company.',
            ]);
        }

        $email = strtolower(trim((string) ($data['payer_email'] ?? $order->payer_email ?? '')));
        $firstName = trim((string) ($data['payer_first_name'] ?? $order->payer_first_name ?? ''));
        $lastName = trim((string) ($data['payer_last_name'] ?? $order->payer_last_name ?? ''));
        $phone = isset($data['payer_phone'])
            ? (trim((string) $data['payer_phone']) ?: null)
            : $order->payer_phone;

        $company = null;
        if ($order->company_id) {
            $company = Company::query()->find($order->company_id);
        }

        if (! $company && $email !== '') {
            $company = Company::query()
                ->whereRaw('LOWER(billing_email) = ?', [$email])
                ->orderByDesc('id')
                ->first();
        }

        $attrs = [
            'name' => $companyName,
            'billing_email' => $email !== '' ? $email : null,
            'billing_contact_first_name' => $firstName !== '' ? $firstName : null,
            'billing_contact_last_name' => $lastName !== '' ? $lastName : null,
            'billing_phone' => $phone,
            'phone' => $phone,
            'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
            'activated_at' => now(),
        ];

        if ($order->account_user_id && ! ($company?->owner_user_id)) {
            $attrs['owner_user_id'] = $order->account_user_id;
        }

        if ($company) {
            if (! $company->activated_at) {
                $attrs['activated_at'] = now();
            } else {
                unset($attrs['activated_at']);
            }
            $company->forceFill($attrs)->save();
        } else {
            $company = Company::create($attrs);
        }

        if ($order->company_id !== $company->id) {
            $order->forceFill(['company_id' => $company->id])->save();
        }

        if (! empty($data['tax_exempt'])) {
            $company->forceFill([
                'tax_exempt' => true,
                'tax_exempt_set_at' => $company->tax_exempt_set_at ?? now(),
                'tax_exempt_set_by' => $data['tax_exempt_set_by'] ?? $company->tax_exempt_set_by,
            ])->save();
        }
    }
}
