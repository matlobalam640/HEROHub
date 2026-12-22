<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyEmployeeDraft;
use App\Models\CompanyPayment;
use App\Models\Plan;
use App\Models\User;
use App\Services\UsaPayments\UsaPaymentsSubscriptionService;
use App\Support\PortalInvite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessPlanCheckoutService
{
    /** @var list<string> */
    public const ALLOWED_CATEGORIES = ['retail', 'business', 'corporate'];

    public function __construct(
        private readonly UsaPaymentsMembershipCheckoutService $checkoutService = new UsaPaymentsMembershipCheckoutService(),
        private readonly CompanyBillingService $billingService = new CompanyBillingService(),
        private readonly CompanyEmployeeDraftService $draftService = new CompanyEmployeeDraftService(),
        private readonly CompanyEmployeeProvisionService $provisionService = new CompanyEmployeeProvisionService(),
        private readonly CompanyPlanSeatService $seatService = new CompanyPlanSeatService(),
    ) {}

    public function assertBusinessPlan(Plan $plan): void
    {
        if (! $plan->active || ! in_array($plan->category, self::ALLOWED_CATEGORIES, true)) {
            throw ValidationException::withMessages([
                'plan_id' => 'Select an active Retail, Small Business, or Corporate plan.',
            ]);
        }
    }

    public function seatLimitForPlan(Plan $plan): ?int
    {
        if ($plan->max_members !== null && (int) $plan->max_members > 0) {
            return (int) $plan->max_members;
        }

        if ($plan->min_members !== null && (int) $plan->min_members > 0) {
            return (int) $plan->min_members;
        }

        if ($plan->included_members !== null && (int) $plan->included_members > 0) {
            return (int) $plan->included_members;
        }

        if (($plan->category ?? '') === 'retail') {
            return 1;
        }

        return null;
    }

    public function purchasedSeatCount(Plan $plan): int
    {
        return max(1, (int) ($plan->min_members ?: 1));
    }

    /**
     * @return array{base: float, tax: float, total: float, seats: int, rate: float, exempt: bool}|null
     */
    public function checkoutAmounts(Plan $plan, string $interval, ?Company $company = null): ?array
    {
        $line = $this->draftService->lineAmounts($plan, $interval, $company);
        if ($line === null) {
            return null;
        }

        $seats = $this->purchasedSeatCount($plan);
        $base = round($line['base'] * $seats, 2);
        $split = \App\Support\TcaTax::split($base, $company);

        return [
            'base' => $split['base'],
            'tax' => $split['tax'],
            'total' => $split['total'],
            'seats' => $seats,
            'rate' => $split['rate'],
            'exempt' => $split['exempt'],
        ];
    }

    public function canCheckoutPlan(Plan $plan, string $interval, ?Company $company = null): bool
    {
        if (! UsaPaymentsMembershipCheckoutService::isEnabled()) {
            return false;
        }

        if (! in_array($plan->category, self::ALLOWED_CATEGORIES, true) || ! $plan->active) {
            return false;
        }

        return $this->resolveGatewayPlanId($plan, $interval) !== null
            && $this->checkoutAmounts($plan, $interval, $company) !== null;
    }

    public function resolveGatewayPlanId(Plan $plan, string $interval): ?string
    {
        $mapped = $this->checkoutService->usaPaymentsPlanId($plan, $interval);
        if ($mapped) {
            return $mapped;
        }

        $code = trim((string) ($plan->code ?? ''));

        return $code !== '' ? $code : null;
    }

    /**
     * Resolve gateway plan id for a multi-employee cart.
     *
     * @param  \Illuminate\Support\Collection<int, CompanyEmployeeDraft>  $drafts
     */
    public function resolveCartGatewayPlanId($drafts, string $interval): ?string
    {
        $configured = trim((string) config('usa_payments.b2b_cart_plan_id', ''));
        if ($configured !== '') {
            return $configured;
        }

        $planIds = $drafts->pluck('plan_id')->unique()->values();
        if ($planIds->count() === 1) {
            $plan = Plan::query()->find($planIds->first());

            return $plan ? $this->resolveGatewayPlanId($plan, $interval) : null;
        }

        // Mixed plans without a configured cart plan: use the first draft's mapped gateway id.
        $first = $drafts->first()?->plan;
        if ($first) {
            return $this->resolveGatewayPlanId($first, $interval);
        }

        return null;
    }

    /**
     * Charge the employee draft cart and provision memberships.
     *
     * @param  array<string, mixed>  $billingAddress
     * @return array{company: Company, provisioned: int, invited: int, amounts: array{base: float, tax: float, total: float}}
     */
    public function processCartCheckout(
        Company $company,
        User $owner,
        string $paymentToken,
        array $billingAddress,
    ): array {
        $cart = $this->draftService->assertCartReady($company);
        $interval = (string) $cart['interval'];
        $gatewayPlanId = $this->resolveCartGatewayPlanId($cart['drafts'], $interval);

        if ($gatewayPlanId === null) {
            throw ValidationException::withMessages([
                'payment' => 'USA Payments cart plan is not configured for this employee mix. Set USA_PAYMENTS_B2B_CART_PLAN_ID or use one plan for all employees.',
            ]);
        }

        $firstName = trim((string) ($billingAddress['first_name'] ?? ''));
        $lastName = trim((string) ($billingAddress['last_name'] ?? ''));
        $email = strtolower(trim((string) ($billingAddress['email'] ?? $owner->email)));
        if ($firstName === '' || $lastName === '' || $email === '') {
            throw ValidationException::withMessages([
                'first_name' => 'Billing name and email are required.',
            ]);
        }

        $amounts = [
            'base' => $cart['base'],
            'discount' => $cart['discount'],
            'tax' => $cart['tax'],
            'total' => $cart['total'],
        ];

        $response = app(UsaPaymentsSubscriptionService::class)->addSubscription(
            token: $paymentToken,
            planId: $gatewayPlanId,
            email: $email,
            firstName: $firstName,
            lastName: $lastName,
            amount: $amounts['total'],
            tax: $amounts['tax'],
            description: $company->name.' — employee cart ('.$cart['count'].')',
        );

        $parsed = $response->getParsedResponse();
        if (! $response->isApproved()) {
            Log::warning('B2B cart USA Payments checkout declined.', [
                'company_id' => $company->id,
                'response_code' => $parsed['response_code'] ?? null,
            ]);

            throw ValidationException::withMessages([
                'payment' => $parsed['response_code_text'] ?: 'Payment was declined. Please check your card details and try again.',
            ]);
        }

        $subscriptionId = trim((string) ($parsed['subscription_id'] ?? $parsed['transactionid'] ?? ''));
        if ($subscriptionId === '') {
            $subscriptionId = 'usa-biz-'.Str::uuid()->toString();
        }

        return DB::transaction(function () use ($company, $owner, $subscriptionId, $amounts, $cart, $interval) {
            $company->forceFill([
                'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
                'activated_at' => $company->activated_at ?? now(),
                'billing_provider' => 'usa_payments',
                'billing_subscription_id' => $subscriptionId,
                'subscribed_interval' => $interval ?: $company->subscribed_interval,
                'cart_discount_amount' => null,
            ])->save();

            $invoiceNumber = sprintf('BIZ-%d-%s', $company->id, now()->format('YmdHis'));
            $paidAt = now();

            $payment = CompanyPayment::create([
                'company_id' => $company->id,
                'invoice_number' => $invoiceNumber,
                'description' => 'Employee cart activation ('.$cart['count'].' seat'.($cart['count'] === 1 ? '' : 's').')',
                'employee_count' => (int) $cart['count'],
                'billing_interval' => $interval,
                'subtotal' => $amounts['base'],
                'discount' => $amounts['discount'] ?? 0,
                'tax' => $amounts['tax'],
                'amount' => $amounts['total'],
                'currency' => 'USD',
                'status' => 'paid',
                'provider' => 'usa_payments',
                'provider_reference' => $subscriptionId,
                'paid_at' => $paidAt,
            ]);

            // Overage purchase: add prepaid inventory and mark seats used as we provision.
            $seatLines = [];
            foreach ($cart['drafts'] as $draft) {
                $seatLines[] = [
                    'plan_id' => (int) $draft->plan_id,
                    'qty' => 1,
                    'billing_interval' => $draft->billing_interval,
                ];
            }
            $this->seatService->grantAndConsume($company->fresh(), $seatLines, (string) $interval, $payment);

            $result = $this->provisionService->provisionPendingDrafts($company->fresh());
            $this->draftService->closeOpenCartInvoices($company->fresh(), $invoiceNumber);

            PortalInvite::notifyAdmins(
                subject: 'Admin alert: online payment received — '.$company->name,
                headline: 'You received an online company payment in the HERO portal.',
                detailLines: [
                    'Company: '.$company->name,
                    'Invoice #: '.$invoiceNumber,
                    'Date: '.$paidAt->format('m.d.Y'),
                    'Payment received: $'.number_format($amounts['total'], 2).' USD',
                    'Subtotal: $'.number_format($amounts['base'], 2).' · '.\App\Support\TcaTax::taxLineLabel($company).': $'.number_format($amounts['tax'], 2),
                    'Gateway: USA Payments',
                    'Gateway transaction / subscription ID: '.$subscriptionId,
                    'Payer (HR): '.$owner->name.' <'.$owner->email.'>',
                    'Billing email: '.($company->billing_email ?: $owner->email),
                    'Employees provisioned: '.$result['provisioned'],
                    'Invites emailed (temp passwords): '.$result['invited'],
                    'Billing interval: '.$interval,
                    'Seats purchased in this cart: '.$cart['count'],
                    'Company seat limit now: '.(string) ($company->fresh()->seat_limit ?? '—'),
                ],
                actionUrl: route('admin.companies.show', $company, true),
                actionLabel: 'Open company in admin',
            );

            return [
                'company' => $company->fresh(['ownerUser']),
                'provisioned' => $result['provisioned'],
                'invited' => $result['invited'],
                'amounts' => $amounts,
            ];
        });
    }

    /**
     * Legacy single-plan checkout (kept for compatibility; prefer processCartCheckout).
     *
     * @param  array<string, mixed>  $billingAddress
     */
    public function processCheckout(
        Company $company,
        Plan $plan,
        string $interval,
        User $owner,
        string $paymentToken,
        array $billingAddress,
    ): Company {
        if (! $company->isPendingPayment()) {
            throw ValidationException::withMessages([
                'company' => 'This company is already activated.',
            ]);
        }

        $this->assertBusinessPlan($plan);

        $gatewayPlanId = $this->resolveGatewayPlanId($plan, $interval);
        $amounts = $this->checkoutAmounts($plan, $interval, $company);
        if ($gatewayPlanId === null || $amounts === null) {
            throw ValidationException::withMessages([
                'plan_id' => 'This plan is not available for USA Payments checkout.',
            ]);
        }

        $firstName = trim((string) ($billingAddress['first_name'] ?? ''));
        $lastName = trim((string) ($billingAddress['last_name'] ?? ''));
        $email = strtolower(trim((string) ($billingAddress['email'] ?? $owner->email)));
        if ($firstName === '' || $lastName === '' || $email === '') {
            throw ValidationException::withMessages([
                'first_name' => 'Billing name and email are required.',
            ]);
        }

        $response = app(UsaPaymentsSubscriptionService::class)->addSubscription(
            token: $paymentToken,
            planId: $gatewayPlanId,
            email: $email,
            firstName: $firstName,
            lastName: $lastName,
            amount: $amounts['total'],
            tax: $amounts['tax'],
            description: $company->name.' — '.$plan->name,
        );

        $parsed = $response->getParsedResponse();
        if (! $response->isApproved()) {
            Log::warning('B2B USA Payments checkout declined.', [
                'company_id' => $company->id,
                'plan_code' => $plan->code,
                'response_code' => $parsed['response_code'] ?? null,
            ]);

            throw ValidationException::withMessages([
                'payment' => $parsed['response_code_text'] ?: 'Payment was declined. Please check your card details and try again.',
            ]);
        }

        $subscriptionId = trim((string) ($parsed['subscription_id'] ?? $parsed['transactionid'] ?? ''));
        if ($subscriptionId === '') {
            $subscriptionId = 'usa-biz-'.Str::uuid()->toString();
        }

        return DB::transaction(function () use ($company, $plan, $interval, $owner, $subscriptionId, $amounts) {
            $seatLimit = $this->seatLimitForPlan($plan);

            $company->forceFill([
                'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
                'activated_at' => now(),
                'default_plan_id' => null,
                'seat_limit' => $seatLimit,
                'billing_provider' => 'usa_payments',
                'billing_subscription_id' => $subscriptionId,
                'subscribed_interval' => $interval,
            ])->save();

            $this->billingService->recalculate($company->fresh());

            PortalInvite::notifyAdmins(
                subject: 'Admin alert: B2B company activated',
                headline: 'A company completed USA Payments checkout and is now active.',
                detailLines: [
                    'Company: '.$company->name,
                    'Plan: '.$plan->name.' ('.$plan->code.')',
                    'Interval: '.$interval,
                    'Charged (incl. tax): $'.number_format($amounts['total'], 2),
                    'Employee seat limit: '.($seatLimit ?? 'unlimited'),
                    'HR: '.$owner->email,
                    'Subscription ID: '.$subscriptionId,
                ],
                actionUrl: route('admin.companies.index', [], true),
                actionLabel: 'Open companies list',
            );

            return $company->fresh(['ownerUser']);
        });
    }
}
