<?php

namespace App\Services;

use App\Mail\Membership\AdminMembershipEventMail;
use App\Models\Company;
use App\Models\CompanyPayment;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Partner;
use App\Models\PartnerSale;
use App\Models\Plan;
use App\Models\User;
use App\Services\UsaPayments\UsaPaymentsSubscriptionService;
use App\Support\PortalInvite;
use App\Support\TcaTax;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrganizationEnrollmentRequestService
{
    /**
     * @param  array{
     *     segment?: string,
     *     company_name: string,
     *     industry?: ?string,
     *     contact_name: string,
     *     contact_position?: ?string,
     *     contact_email: string,
     *     contact_phone?: ?string,
     *     address?: ?string,
     *     employee_count?: ?int,
     *     billing_cycle?: string,
     *     notes?: ?string,
     *     plan_quantities: array<int, array{plan_id:int, qty:int}>,
     *     authorized: bool,
     *     payment_preference?: string,
     *     source?: ?string,
     *     ip_address?: ?string,
     *     user_agent?: ?string,
     * }  $data
     */
    public function submit(array $data): OrganizationEnrollmentRequest
    {
        $employeeCount = isset($data['employee_count']) ? (int) $data['employee_count'] : null;
        $segment = $this->resolveSegment($data['segment'] ?? null, $employeeCount);
        $category = $segment === OrganizationEnrollmentRequest::SEGMENT_CORPORATE ? 'corporate' : 'business';
        $billingCycle = ($data['billing_cycle'] ?? 'yearly') === 'monthly' ? 'monthly' : 'yearly';
        $preference = ($data['payment_preference'] ?? OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_CARD) === OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE
            ? OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE
            : OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_CARD;

        $priced = $this->pricePlanQuantities(
            planQuantities: $data['plan_quantities'] ?? [],
            category: $category,
            billingCycle: $billingCycle,
        );
        $isWire = $preference === OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE;

        $record = OrganizationEnrollmentRequest::create([
            'reference' => 'OER-'.strtoupper(Str::random(10)),
            'segment' => $segment,
            'status' => OrganizationEnrollmentRequest::STATUS_SUBMITTED,
            'company_name' => trim($data['company_name']),
            'industry' => isset($data['industry']) ? trim((string) $data['industry']) ?: null : null,
            'contact_name' => trim($data['contact_name']),
            'contact_position' => isset($data['contact_position']) ? trim((string) $data['contact_position']) ?: null : null,
            'contact_email' => strtolower(trim($data['contact_email'])),
            'contact_phone' => isset($data['contact_phone']) ? trim((string) $data['contact_phone']) ?: null : null,
            'address' => isset($data['address']) ? trim((string) $data['address']) ?: null : null,
            'employee_count' => $employeeCount ?? $priced['seat_count'],
            'billing_cycle' => $billingCycle,
            'notes' => isset($data['notes']) ? trim((string) $data['notes']) ?: null : null,
            'plan_quantities' => $priced['lines'],
            'subtotal' => $priced['tax_split']['base'],
            'tax_amount' => $priced['tax_split']['tax'],
            'total_amount' => $priced['tax_split']['total'],
            'authorized' => (bool) ($data['authorized'] ?? false),
            'payment_preference' => $preference,
            'payment_token' => $isWire ? null : Str::random(48),
            'payment_status' => $isWire ? 'awaiting_wire' : 'unpaid',
            'source' => $data['source'] ?? 'website',
            'ip_address' => $data['ip_address'] ?? null,
            'user_agent' => isset($data['user_agent']) ? Str::limit((string) $data['user_agent'], 500, '') : null,
        ]);

        if ($isWire) {
            $this->notifyWireLead($record);
        }

        return $record;
    }

    public function notifyWireLead(OrganizationEnrollmentRequest $request): void
    {
        $to = trim((string) config('mail.org_lead_notify', 'hunter@halofirm.com'));
        if ($to === '') {
            return;
        }

        $planSummary = collect($request->plan_quantities ?? [])
            ->map(fn ($line) => ($line['code'] ?? 'Plan').' × '.(int) ($line['qty'] ?? 0))
            ->filter()
            ->implode(', ');

        try {
            Mail::to($to)->queue(new AdminMembershipEventMail(
                subjectLine: 'New organization lead — '.$request->company_name,
                headline: 'A new organization lead is waiting in the portal. Please review and assign a salesperson.',
                detailLines: [
                    'Company: '.$request->company_name,
                    'Reference: '.$request->reference,
                    'Segment: '.$request->segmentLabel(),
                    'Contact: '.$request->contact_name.' <'.$request->contact_email.'>',
                    'Phone: '.($request->contact_phone ?: '—'),
                    'Employees: '.(string) ($request->employee_count ?? '—'),
                    'Billing: '.$request->billing_cycle,
                    'Estimated total: $'.number_format((float) $request->total_amount, 2).' USD',
                    'Plans: '.($planSummary !== '' ? $planSummary : '—'),
                    'Payment preference: Wire / Check',
                ],
                actionUrl: route('admin.organization-enrollment-requests.show', $request, true),
                actionLabel: 'Open organization lead',
            ));
        } catch (\Throwable $e) {
            Log::warning('Failed to queue organization lead notification', [
                'reference' => $request->reference,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function findPayableByToken(string $token): ?OrganizationEnrollmentRequest
    {
        $token = trim($token);
        if ($token === '') {
            return null;
        }

        return OrganizationEnrollmentRequest::query()
            ->where('payment_token', $token)
            ->where('payment_status', 'unpaid')
            ->first();
    }

    /**
     * Charge USA Payments, create company portal, send HR invite, generate invoice record.
     *
     * @param  array<string, mixed>  $billingAddress
     * @return array{request: OrganizationEnrollmentRequest, company: Company, owner: User}
     */
    public function completePayment(OrganizationEnrollmentRequest $request, string $paymentToken, array $billingAddress): array
    {
        if ($request->isPaid() && $request->converted_company_id) {
            throw ValidationException::withMessages([
                'payment' => 'This enrollment is already paid.',
            ]);
        }

        if (! UsaPaymentsMembershipCheckoutService::isEnabled()) {
            throw ValidationException::withMessages([
                'payment' => 'Online payment is temporarily unavailable.',
            ]);
        }

        $gatewayPlanId = $this->resolveGatewayPlanId($request);
        if ($gatewayPlanId === null) {
            throw ValidationException::withMessages([
                'payment' => 'Payment plan is not configured for this enrollment. Contact HERO support.',
            ]);
        }

        $firstName = trim((string) ($billingAddress['first_name'] ?? ''));
        $lastName = trim((string) ($billingAddress['last_name'] ?? ''));
        $email = strtolower(trim((string) ($billingAddress['email'] ?? $request->contact_email)));
        if ($firstName === '' || $lastName === '' || $email === '') {
            throw ValidationException::withMessages([
                'first_name' => 'Billing name and email are required.',
            ]);
        }

        $amounts = [
            'base' => (float) $request->subtotal,
            'tax' => (float) $request->tax_amount,
            'total' => (float) $request->total_amount,
        ];

        $response = app(UsaPaymentsSubscriptionService::class)->addSubscription(
            token: $paymentToken,
            planId: $gatewayPlanId,
            email: $email,
            firstName: $firstName,
            lastName: $lastName,
            amount: $amounts['total'],
            tax: $amounts['tax'],
            description: $request->company_name.' — organization enrollment '.$request->reference,
        );

        $parsed = $response->getParsedResponse();
        if (! $response->isApproved()) {
            Log::warning('Organization enrollment USA Payments declined.', [
                'reference' => $request->reference,
                'response_code' => $parsed['response_code'] ?? null,
            ]);
            $request->forceFill(['payment_status' => 'failed'])->save();

            throw ValidationException::withMessages([
                'payment' => $parsed['response_code_text'] ?: 'Payment was declined. Please check your card details and try again.',
            ]);
        }

        $subscriptionId = trim((string) ($parsed['subscription_id'] ?? $parsed['transactionid'] ?? ''));
        if ($subscriptionId === '') {
            $subscriptionId = 'usa-org-'.Str::uuid()->toString();
        }

        return DB::transaction(function () use ($request, $subscriptionId, $amounts, $firstName, $lastName, $email, $billingAddress) {
            $seatCount = collect($request->plan_quantities ?? [])->sum(fn ($line) => (int) ($line['qty'] ?? 0));

            $result = app(BusinessEnrollmentService::class)->enrollPendingCompany([
                'company_name' => $request->company_name,
                'billing_email' => $email,
                'company_phone' => $request->contact_phone,
                'address_line1' => $request->address,
                'hr_first_name' => $firstName,
                'hr_last_name' => $lastName,
                'hr_email' => $request->contact_email,
                'hr_phone' => $request->contact_phone,
                'employees' => [],
            ]);

            /** @var Company $company */
            $company = $result['company'];
            $company->forceFill([
                'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
                'activated_at' => now(),
                'seat_limit' => max(1, (int) $seatCount),
                'billing_provider' => 'usa_payments',
                'billing_subscription_id' => $subscriptionId,
                'subscribed_interval' => $request->billing_cycle,
                'partner_id' => $request->partner_id,
                'partner_assigned_at' => $request->partner_id ? now() : null,
            ])->save();

            $invoiceNumber = sprintf('ORG-%d-%s', $company->id, now()->format('YmdHis'));
            $paidAt = now();

            $payment = CompanyPayment::create([
                'company_id' => $company->id,
                'invoice_number' => $invoiceNumber,
                'description' => 'Organization enrollment '.$request->reference.' ('.$seatCount.' seat'.($seatCount === 1 ? '' : 's').')',
                'employee_count' => max(1, (int) $seatCount),
                'billing_interval' => $request->billing_cycle,
                'subtotal' => $amounts['base'],
                'tax' => $amounts['tax'],
                'amount' => $amounts['total'],
                'currency' => 'USD',
                'status' => 'paid',
                'provider' => 'usa_payments',
                'provider_reference' => $subscriptionId,
                'paid_at' => $paidAt,
            ]);

            $request->forceFill([
                'payment_status' => 'paid',
                'payment_provider' => 'usa_payments',
                'payment_reference' => $subscriptionId,
                'paid_at' => $paidAt,
                'invoice_number' => $invoiceNumber,
                'status' => OrganizationEnrollmentRequest::STATUS_CONVERTED,
                'converted_company_id' => $company->id,
                'converted_at' => $paidAt,
            ])->save();

            // Prepaid per-plan inventory for HR to assign without re-charging.
            app(CompanyPlanSeatService::class)->grantFromEnrollment(
                $company->fresh(),
                $request->fresh(),
                $payment,
            );

            if ($request->partner_id) {
                $this->recordLeadCommission($request->fresh(), $company);
            }

            PortalInvite::notifyAdmins(
                subject: 'Admin alert: organization enrollment paid — '.$company->name,
                headline: 'A website organization enrollment was paid and the company portal was created.',
                detailLines: [
                    'Company: '.$company->name,
                    'Reference: '.$request->reference,
                    'Segment: '.$request->segmentLabel(),
                    'Invoice #: '.$invoiceNumber,
                    'Payment: $'.number_format($amounts['total'], 2).' USD',
                    'HR: '.$result['owner']->name.' <'.$result['owner']->email.'>',
                    'Billing cycle: '.$request->billing_cycle,
                ],
                actionUrl: route('admin.companies.show', $company, true),
                actionLabel: 'Open company in admin',
            );

            return [
                'request' => $request->fresh(),
                'company' => $company->fresh(['ownerUser']),
                'owner' => $result['owner'],
            ];
        });
    }

    public function partnerForUser(User $user): Partner
    {
        $partner = Partner::query()->firstOrNew(['user_id' => $user->id]);
        $partner->name = $user->name;
        $partner->active = true;
        if (! $partner->exists || $partner->commission_percent === null) {
            $partner->commission_percent = 8;
        }
        $partner->save();

        return $partner;
    }

    public function assignPartner(OrganizationEnrollmentRequest $request, ?Partner $partner, User $actor): OrganizationEnrollmentRequest
    {
        $request->forceFill([
            'partner_id' => $partner?->id,
            'assigned_by' => $actor->id,
            'partner_assigned_at' => $partner ? now() : null,
            'status' => $request->status === OrganizationEnrollmentRequest::STATUS_SUBMITTED
                ? OrganizationEnrollmentRequest::STATUS_IN_REVIEW
                : $request->status,
        ])->save();

        if ($request->converted_company_id) {
            Company::query()->whereKey($request->converted_company_id)->update([
                'partner_id' => $partner?->id,
                'partner_assigned_at' => $partner ? now() : null,
            ]);
        }

        if ($partner && $request->isPaid() && $request->converted_company_id) {
            $this->recordLeadCommission($request->fresh(), Company::query()->find($request->converted_company_id));
        }

        return $request->fresh(['partner']);
    }

    /**
     * Update selected plans / employee counts on an open lead and recalculate totals.
     *
     * @param  array{
     *     billing_cycle?: string,
     *     plan_quantities: array<int, array{plan_id:int, qty:int, billing_interval?:string, auto_renew?:bool}>,
     * }  $data
     */
    public function updatePlanQuantities(OrganizationEnrollmentRequest $request, array $data): OrganizationEnrollmentRequest
    {
        if ($request->isPaid()) {
            throw ValidationException::withMessages([
                'plan_quantities' => 'Plans cannot be changed after payment.',
            ]);
        }

        if ($request->status === OrganizationEnrollmentRequest::STATUS_DECLINED) {
            throw ValidationException::withMessages([
                'plan_quantities' => 'Declined leads cannot be edited.',
            ]);
        }

        $payment = $this->unpaidInvoiceFor($request);
        $converted = (bool) ($request->converted_company_id || $request->status === OrganizationEnrollmentRequest::STATUS_CONVERTED);
        if ($converted && ! $payment) {
            throw ValidationException::withMessages([
                'plan_quantities' => 'Plans can be changed only while this company invoice is unpaid.',
            ]);
        }

        $company = $payment?->company ?: ($request->converted_company_id
            ? Company::query()->find($request->converted_company_id)
            : null);

        $billingCycle = $this->normalizeInterval((string) ($data['billing_cycle'] ?? $request->billing_cycle ?? 'yearly'));
        $priced = $this->pricePlanQuantities(
            planQuantities: $data['plan_quantities'] ?? [],
            category: $request->planCategory(),
            billingCycle: $billingCycle,
            company: $company,
        );

        // Prefer the first priced line's interval as the company-level billing cycle.
        $primaryInterval = $this->normalizeInterval(
            (string) ($priced['lines'][0]['billing_interval'] ?? $billingCycle)
        );

        $previousLines = $request->plan_quantities ?? [];
        $previousInterval = $this->normalizeInterval((string) ($request->billing_cycle ?: 'yearly'));

        return DB::transaction(function () use ($request, $priced, $primaryInterval, $payment, $company, $previousLines, $previousInterval) {
            $request->forceFill([
                'billing_cycle' => $primaryInterval,
                'plan_quantities' => $priced['lines'],
                'employee_count' => $priced['seat_count'],
                'subtotal' => $priced['tax_split']['base'],
                'tax_amount' => $priced['tax_split']['tax'],
                'total_amount' => $priced['tax_split']['total'],
                'status' => $request->status === OrganizationEnrollmentRequest::STATUS_SUBMITTED
                    ? OrganizationEnrollmentRequest::STATUS_IN_REVIEW
                    : $request->status,
            ])->save();

            if ($payment && $company) {
                $seatCount = max(1, (int) $priced['seat_count']);
                $payment->forceFill([
                    'description' => 'Organization enrollment '.$request->reference.' ('.$seatCount.' seat'.($seatCount === 1 ? '' : 's').')',
                    'employee_count' => $seatCount,
                    'billing_interval' => $primaryInterval,
                    'subtotal' => $priced['tax_split']['base'],
                    'tax' => $priced['tax_split']['tax'],
                    'amount' => $priced['tax_split']['total'],
                ])->save();

                app(CompanyPlanSeatService::class)->syncUnpaidEnrollmentSeats(
                    $company->fresh(),
                    $previousLines,
                    $priced['lines'],
                    $previousInterval,
                    $request->fresh(),
                    $payment->fresh(),
                );

                $firstPlanId = (int) ($priced['lines'][0]['plan_id'] ?? 0);
                $company->forceFill([
                    'subscribed_interval' => $primaryInterval,
                    'default_plan_id' => $firstPlanId > 0 ? $firstPlanId : $company->default_plan_id,
                ])->save();

                app(CompanyInvoicePaymentService::class)->ensurePaymentLink($payment->fresh());
            }

            return $request->fresh();
        });
    }

    public function unpaidInvoiceFor(OrganizationEnrollmentRequest $request): ?CompanyPayment
    {
        if ($request->isPaid() || ! filled($request->invoice_number) || ! $request->converted_company_id) {
            return null;
        }

        $payment = CompanyPayment::query()
            ->where('company_id', $request->converted_company_id)
            ->where('invoice_number', $request->invoice_number)
            ->first();

        return $payment && $payment->isDue() ? $payment : null;
    }

    /**
     * Create the company portal and a due invoice from a wire/check lead.
     *
     * @return array{request: OrganizationEnrollmentRequest, company: Company, owner: User, payment: CompanyPayment}
     */
    public function convertToInvoice(OrganizationEnrollmentRequest $request, User $actor): array
    {
        if ($request->status === OrganizationEnrollmentRequest::STATUS_CONVERTED && $request->converted_company_id) {
            throw ValidationException::withMessages([
                'status' => 'This lead was already converted to an invoice.',
            ]);
        }

        if ($request->converted_company_id || filled($request->invoice_number)) {
            throw ValidationException::withMessages([
                'status' => 'This lead already has a company invoice.',
            ]);
        }

        if ($request->isPaid()) {
            throw ValidationException::withMessages([
                'payment' => 'This enrollment is already paid. Use convert after payment is recorded.',
            ]);
        }

        if ($request->status === OrganizationEnrollmentRequest::STATUS_DECLINED) {
            throw ValidationException::withMessages([
                'status' => 'Declined leads cannot be converted.',
            ]);
        }

        $seatCount = (int) collect($request->plan_quantities ?? [])->sum(fn ($line) => (int) ($line['qty'] ?? 0));
        if ($seatCount < 1) {
            throw ValidationException::withMessages([
                'plan_quantities' => 'Add at least one plan with employees before converting to an invoice.',
            ]);
        }

        $nameParts = preg_split('/\s+/', trim($request->contact_name), 2) ?: [];
        $first = $nameParts[0] ?? 'HR';
        $last = $nameParts[1] ?? 'Contact';

        return DB::transaction(function () use ($request, $actor, $seatCount, $first, $last) {
            $result = app(BusinessEnrollmentService::class)->enrollPendingCompany([
                'company_name' => $request->company_name,
                'billing_email' => $request->contact_email,
                'company_phone' => $request->contact_phone,
                'address_line1' => $request->address,
                'hr_first_name' => $first,
                'hr_last_name' => $last,
                'hr_email' => $request->contact_email,
                'hr_phone' => $request->contact_phone,
                'employees' => [],
            ], $actor);

            /** @var Company $company */
            $company = $result['company'];
            $company->forceFill([
                'partner_id' => $request->partner_id,
                'partner_assigned_at' => $request->partner_id ? ($request->partner_assigned_at ?? now()) : null,
                'seat_limit' => max(1, $seatCount),
                'subscribed_interval' => $request->billing_cycle,
                'billing_provider' => CompanyPayment::PROVIDER_WIRE,
            ])->save();

            $invoiceNumber = sprintf('ORG-%d-%s', $company->id, now()->format('YmdHis'));
            $payment = CompanyPayment::create([
                'company_id' => $company->id,
                'invoice_number' => $invoiceNumber,
                'description' => 'Organization enrollment '.$request->reference.' ('.$seatCount.' seat'.($seatCount === 1 ? '' : 's').')',
                'employee_count' => max(1, $seatCount),
                'billing_interval' => $request->billing_cycle ?: 'yearly',
                'subtotal' => (float) $request->subtotal,
                'tax' => (float) $request->tax_amount,
                'amount' => (float) $request->total_amount,
                'currency' => 'USD',
                'status' => CompanyPayment::STATUS_DUE,
                'provider' => CompanyPayment::PROVIDER_WIRE,
                'due_at' => now()->addDays(30),
            ]);

            // Guest pay link so WhatsApp / email shares work without a business-role login.
            app(CompanyInvoicePaymentService::class)->issuePaymentLink($payment);

            $request->forceFill([
                'invoice_number' => $invoiceNumber,
                'payment_status' => 'awaiting_wire',
                'status' => OrganizationEnrollmentRequest::STATUS_CONVERTED,
                'converted_company_id' => $company->id,
                'converted_by' => $actor->id,
                'converted_at' => now(),
            ])->save();

            // Prepaid seats are available once the invoice is issued; payment remains due.
            app(CompanyPlanSeatService::class)->grantFromEnrollment(
                $company->fresh(),
                $request->fresh(),
                $payment,
            );

            PortalInvite::notifyAdmins(
                subject: 'Admin alert: organization lead invoiced — '.$company->name,
                headline: 'An organization enrollment lead was converted into a due invoice.',
                detailLines: [
                    'Company: '.$company->name,
                    'Reference: '.$request->reference,
                    'Segment: '.$request->segmentLabel(),
                    'Invoice #: '.$invoiceNumber,
                    'Amount due: $'.number_format((float) $request->total_amount, 2).' USD',
                    'HR: '.$result['owner']->name.' <'.$result['owner']->email.'>',
                    'Billing cycle: '.$request->billing_cycle,
                ],
                actionUrl: route('admin.companies.show', $company, true),
                actionLabel: 'Open company in admin',
            );

            return [
                'request' => $request->fresh(['convertedCompany']),
                'company' => $company->fresh(['ownerUser']),
                'owner' => $result['owner'],
                'payment' => $payment,
            ];
        });
    }

    /**
     * When a due org-enrollment invoice is marked paid, sync the lead + commission.
     */
    public function syncLeadPaidFromInvoice(CompanyPayment $payment): void
    {
        if (! $payment->isPaid() || ! filled($payment->invoice_number)) {
            return;
        }

        $request = OrganizationEnrollmentRequest::query()
            ->where('invoice_number', $payment->invoice_number)
            ->first();
        if (! $request || $request->isPaid()) {
            return;
        }

        $request->forceFill([
            'payment_status' => 'paid',
            'payment_provider' => $payment->provider ?: CompanyPayment::PROVIDER_WIRE,
            'payment_reference' => $payment->provider_reference,
            'paid_at' => $payment->paid_at ?? now(),
        ])->save();

        if ($request->partner_id && $request->converted_company_id) {
            $this->recordLeadCommission(
                $request->fresh(['partner']),
                Company::query()->find($request->converted_company_id),
            );
        }
    }

    public function convertToCompany(OrganizationEnrollmentRequest $request, User $actor): array
    {
        if ($request->status === OrganizationEnrollmentRequest::STATUS_CONVERTED && $request->converted_company_id) {
            throw ValidationException::withMessages([
                'status' => 'This request was already converted.',
            ]);
        }

        if (! $request->isPaid()) {
            throw ValidationException::withMessages([
                'payment' => 'Convert only after payment, or ask the customer to complete /enroll/organization/pay/'.$request->payment_token,
            ]);
        }

        $nameParts = preg_split('/\s+/', trim($request->contact_name), 2) ?: [];
        $first = $nameParts[0] ?? 'HR';
        $last = $nameParts[1] ?? 'Contact';

        $result = app(BusinessEnrollmentService::class)->enrollPendingCompany([
            'company_name' => $request->company_name,
            'billing_email' => $request->contact_email,
            'company_phone' => $request->contact_phone,
            'address_line1' => $request->address,
            'hr_first_name' => $first,
            'hr_last_name' => $last,
            'hr_email' => $request->contact_email,
            'hr_phone' => $request->contact_phone,
            'employees' => [],
        ], $actor);

        /** @var Company $company */
        $company = $result['company'];
        $seatCount = collect($request->plan_quantities ?? [])->sum(fn ($line) => (int) ($line['qty'] ?? 0));
        $company->forceFill([
            'partner_id' => $request->partner_id,
            'partner_assigned_at' => $request->partner_id ? ($request->partner_assigned_at ?? now()) : null,
            'seat_limit' => max(1, (int) $seatCount),
            'subscribed_interval' => $request->billing_cycle,
        ])->save();

        $request->forceFill([
            'status' => OrganizationEnrollmentRequest::STATUS_CONVERTED,
            'converted_company_id' => $company->id,
            'converted_by' => $actor->id,
            'converted_at' => now(),
        ])->save();

        $payment = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->where('invoice_number', $request->invoice_number)
            ->first();
        app(CompanyPlanSeatService::class)->grantFromEnrollment($company->fresh(), $request->fresh(), $payment);

        if ($request->partner_id) {
            $this->recordLeadCommission($request->fresh(['partner']), $company);
        }

        return $result + ['request' => $request->fresh()];
    }

    public function recordLeadCommission(OrganizationEnrollmentRequest $request, ?Company $company): ?PartnerSale
    {
        if (! $request->partner_id || ! $company) {
            return null;
        }

        $existing = PartnerSale::query()
            ->where('organization_enrollment_request_id', $request->id)
            ->first();
        if ($existing) {
            return $existing;
        }

        $partner = Partner::query()->find($request->partner_id);
        if (! $partner) {
            return null;
        }

        $planId = (int) (($request->plan_quantities[0]['plan_id'] ?? 0));
        if ($planId <= 0) {
            $planId = (int) Plan::query()->where('active', true)->value('id');
        }
        if ($planId <= 0) {
            return null;
        }

        $percent = (float) ($partner->commission_percent ?? 8.0);
        $saleAmount = (float) $request->subtotal;

        return PartnerSale::create([
            'partner_id' => $partner->id,
            'sale_channel' => $request->segment === OrganizationEnrollmentRequest::SEGMENT_CORPORATE
                ? 'corporate'
                : 'small_business',
            'membership_id' => null,
            'company_id' => $company->id,
            'organization_enrollment_request_id' => $request->id,
            'plan_id' => $planId,
            'sale_amount' => $saleAmount,
            'commission_percent' => $percent,
            'commission_amount' => round($saleAmount * ($percent / 100), 2),
            'sold_at' => now(),
        ]);
    }

    public function assignMembershipPartner(int $membershipId, ?Partner $partner, User $actor): void
    {
        $membership = \App\Models\Membership::query()->findOrFail($membershipId);
        $membership->forceFill([
            'partner_id' => $partner?->id,
        ])->save();

        if (! $partner) {
            return;
        }

        $exists = PartnerSale::query()
            ->where('membership_id', $membership->id)
            ->where('partner_id', $partner->id)
            ->exists();
        if ($exists) {
            return;
        }

        $membership->loadMissing('plan');
        $saleAmount = (float) ($membership->plan?->price ?? 0);
        $percent = (float) ($partner->commission_percent ?? 8.0);

        PartnerSale::create([
            'partner_id' => $partner->id,
            'sale_channel' => 'website',
            'membership_id' => $membership->id,
            'company_id' => $membership->company_id,
            'plan_id' => $membership->plan_id,
            'sale_amount' => $saleAmount,
            'commission_percent' => $percent,
            'commission_amount' => round($saleAmount * ($percent / 100), 2),
            'sold_at' => now(),
        ]);
    }

    /**
     * @param  array<int, array{plan_id?:int|string, qty?:int|string, family_size?:int|string, billing_interval?:string, auto_renew?:bool|int|string}>  $planQuantities
     * @return array{
     *     lines: list<array{plan_id:int, code:string, name:string, qty:int, family_size:?int, billing_interval:string, auto_renew:bool, unit_price:float, line_total:float}>,
     *     tax_split: array{base:float, tax:float, total:float},
     *     seat_count: int
     * }
     */
    private function pricePlanQuantities(array $planQuantities, string $category, string $billingCycle, ?Company $company = null): array
    {
        $defaultInterval = $this->normalizeInterval($billingCycle);
        $quantities = collect($planQuantities)
            ->filter(fn ($row) => (int) ($row['qty'] ?? 0) > 0)
            ->values();

        if ($quantities->isEmpty()) {
            throw ValidationException::withMessages([
                'plan_quantities' => 'Select at least one plan with a quantity greater than zero.',
            ]);
        }

        $planIds = $quantities->pluck('plan_id')->map(fn ($id) => (int) $id)->unique()->all();
        $catalogPrefix = $category === 'corporate' ? 'HC-' : 'HB-';
        $plans = Plan::query()
            ->whereIn('id', $planIds)
            ->where('category', $category)
            ->where('active', true)
            ->where('code', 'like', $catalogPrefix.'%')
            ->get()
            ->keyBy('id');

        if ($plans->count() !== count($planIds)) {
            throw ValidationException::withMessages([
                'plan_quantities' => 'One or more selected plans are invalid for this enrollment type.',
            ]);
        }

        $lines = [];
        $subtotal = 0.0;
        foreach ($quantities as $index => $row) {
            $plan = $plans->get((int) $row['plan_id']);
            $qty = (int) $row['qty'];
            $interval = $this->normalizeInterval((string) ($row['billing_interval'] ?? $defaultInterval));
            $familySize = isset($row['family_size']) ? (int) $row['family_size'] : null;

            if ($plan->isOrganizationFamilyPlan()) {
                $allowedSizes = $plan->organizationFamilySizes();
                if ($familySize === null || $familySize < 1) {
                    // Legacy single-qty rows without family_size default to the included size (of 4).
                    $familySize = $allowedSizes[0] ?? 4;
                }
                if (! in_array($familySize, $allowedSizes, true)) {
                    throw ValidationException::withMessages([
                        "plan_quantities.$index.family_size" => 'Choose Family of '.implode(', ', $allowedSizes).' for '.$plan->code.'.',
                    ]);
                }
                $unit = $plan->unitPriceForFamilySize($familySize, $interval);
                $displayName = $plan->name.' — '.$plan->familySizeLabel($familySize);
            } else {
                $familySize = null;
                $unit = $interval === 'monthly'
                    ? (float) ($plan->price_monthly ?: $plan->price)
                    : (float) ($plan->price ?: (($plan->price_monthly ?? 0) * 12));
                $displayName = $plan->name;
            }

            $lineTotal = round($unit * $qty, 2);
            $subtotal += $lineTotal;
            $autoRenew = $interval === 'onetime'
                ? false
                : (array_key_exists('auto_renew', $row)
                    ? filter_var($row['auto_renew'], FILTER_VALIDATE_BOOLEAN)
                    : true);
            $lines[] = [
                'plan_id' => $plan->id,
                'code' => $plan->code,
                'name' => $displayName,
                'qty' => $qty,
                'family_size' => $familySize,
                'billing_interval' => $interval,
                'auto_renew' => $autoRenew,
                'unit_price' => round($unit, 2),
                'line_total' => $lineTotal,
            ];
        }

        return [
            'lines' => $lines,
            'tax_split' => TcaTax::split($subtotal, $company),
            'seat_count' => (int) collect($lines)->sum('qty'),
        ];
    }

    private function normalizeInterval(string $interval): string
    {
        $interval = strtolower(trim($interval));

        return in_array($interval, ['yearly', 'monthly', 'onetime'], true)
            ? $interval
            : 'yearly';
    }

    private function resolveSegment(?string $segment, ?int $employeeCount): string
    {
        if ($employeeCount !== null) {
            return $employeeCount >= 400
                ? OrganizationEnrollmentRequest::SEGMENT_CORPORATE
                : OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS;
        }

        return $segment === OrganizationEnrollmentRequest::SEGMENT_CORPORATE
            ? OrganizationEnrollmentRequest::SEGMENT_CORPORATE
            : OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS;
    }

    private function resolveGatewayPlanId(OrganizationEnrollmentRequest $request): ?string
    {
        $configured = trim((string) config('usa_payments.b2b_cart_plan_id', ''));
        if ($configured !== '') {
            return $configured;
        }

        $lines = $request->plan_quantities ?? [];
        $firstPlanId = (int) ($lines[0]['plan_id'] ?? 0);
        if ($firstPlanId <= 0) {
            return null;
        }

        $plan = Plan::query()->find($firstPlanId);
        if (! $plan) {
            return null;
        }

        return app(UsaPaymentsMembershipCheckoutService::class)
            ->usaPaymentsPlanId($plan, $request->billing_cycle)
            ?: trim((string) $plan->code) ?: null;
    }
}
