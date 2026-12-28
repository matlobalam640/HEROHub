<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyEmployeeDraft;
use App\Models\CompanyPayment;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CompanyEmployeeDraftService
{
    /**
     * @param  array{
     *     first_name: string,
     *     last_name: string,
     *     email: string,
     *     phone?: ?string,
     *     date_of_birth?: ?string,
     *     arrival_date?: ?string,
     *     payment_decision?: string,
     *     invoice_reference?: ?string,
     *     payment_source?: ?string,
     *     plan_id: int|string,
     *     billing_interval?: string,
     * }  $data
     */
    public function createDraft(Company $company, array $data, ?User $actor = null): CompanyEmployeeDraft
    {
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $plan = $this->assertCheckoutablePlan((int) $data['plan_id'], $data['billing_interval'] ?? 'yearly', $company);
        $interval = strtolower((string) ($data['billing_interval'] ?? 'yearly'));
        $paymentDecision = strtolower(trim((string) ($data['payment_decision'] ?? CompanyEmployeeDraft::PAYMENT_NEEDS_COLLECT)));
        if (! in_array($paymentDecision, [CompanyEmployeeDraft::PAYMENT_NEEDS_COLLECT, CompanyEmployeeDraft::PAYMENT_ALREADY_PAID], true)) {
            $paymentDecision = CompanyEmployeeDraft::PAYMENT_NEEDS_COLLECT;
        }

        $invoiceReference = trim((string) ($data['invoice_reference'] ?? ''));
        $paymentSource = trim((string) ($data['payment_source'] ?? ''));
        if ($paymentDecision === CompanyEmployeeDraft::PAYMENT_ALREADY_PAID) {
            if ($invoiceReference === '' || $paymentSource === '') {
                throw ValidationException::withMessages([
                    'invoice_reference' => 'Invoice reference and payment source are required when payment is already paid.',
                ]);
            }
        } else {
            $invoiceReference = '';
            $paymentSource = '';
        }

        $this->assertUniquePendingEmail($company, $email);
        $this->assertCompatibleInterval($company, $interval);

        return CompanyEmployeeDraft::create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'billing_interval' => $interval,
            'first_name' => trim($data['first_name']),
            'last_name' => trim($data['last_name']),
            'email' => $email !== '' ? $email : null,
            'phone' => isset($data['phone']) ? (trim((string) $data['phone']) ?: null) : null,
            'position' => isset($data['position']) ? (trim((string) $data['position']) ?: null) : null,
            'duty_station' => isset($data['duty_station']) ? (trim((string) $data['duty_station']) ?: null) : null,
            'date_of_birth' => $data['date_of_birth'] ?? null,
            'arrival_date' => $this->normalizeOptionalDate($data['arrival_date'] ?? null),
            'payment_decision' => $paymentDecision,
            'invoice_reference' => $invoiceReference !== '' ? $invoiceReference : null,
            'payment_source' => $paymentSource !== '' ? $paymentSource : null,
            'status' => CompanyEmployeeDraft::STATUS_PENDING,
            'created_by_user_id' => $actor?->id,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<CompanyEmployeeDraft>
     */
    public function createDraftsFromRows(Company $company, array $rows, ?User $actor = null): array
    {
        $created = [];
        foreach ($rows as $row) {
            $first = trim((string) ($row['first_name'] ?? ''));
            $last = trim((string) ($row['last_name'] ?? ''));
            $email = strtolower(trim((string) ($row['email'] ?? '')));
            if ($first === '' || $last === '') {
                continue;
            }

            $created[] = $this->createDraft($company, [
                'first_name' => $first,
                'last_name' => $last,
                'email' => $email !== '' ? $email : null,
                'phone' => $row['phone'] ?? null,
                'position' => $row['position'] ?? null,
                'duty_station' => $row['duty_station'] ?? null,
                'date_of_birth' => $row['date_of_birth'] ?? null,
                'arrival_date' => $row['arrival_date'] ?? null,
                'payment_decision' => $row['payment_decision'] ?? CompanyEmployeeDraft::PAYMENT_NEEDS_COLLECT,
                'invoice_reference' => $row['invoice_reference'] ?? null,
                'payment_source' => $row['payment_source'] ?? null,
                'plan_id' => $row['plan_id'],
                'billing_interval' => $row['billing_interval'] ?? 'yearly',
            ], $actor)->load('plan');
        }

        return $created;
    }

    /**
     * Record an external/advance payment and provision the given drafts as active memberships.
     *
     * @param  list<CompanyEmployeeDraft>  $drafts
     * @return array{provisioned: int, invited: int, payment: CompanyPayment, amounts: array{base: float, tax: float, total: float}}
     */
    public function activateAlreadyPaidDrafts(
        Company $company,
        array $drafts,
        string $invoiceReference,
        string $paymentSource,
        ?User $actor = null,
        ?UploadedFile $receipt = null,
        ?string $paymentNotes = null,
        float $discountAmount = 0.0,
    ): array {
        $invoiceReference = trim($invoiceReference);
        $paymentSource = trim($paymentSource);
        if ($invoiceReference === '' || $paymentSource === '') {
            throw ValidationException::withMessages([
                'invoice_reference' => 'Invoice reference and payment source are required for already-paid employees.',
            ]);
        }

        if (CompanyPayment::query()->where('invoice_number', $invoiceReference)->exists()) {
            throw ValidationException::withMessages([
                'invoice_reference' => 'This invoice reference is already recorded in the portal.',
            ]);
        }

        $drafts = collect($drafts)
            ->filter(fn ($draft) => $draft instanceof CompanyEmployeeDraft && $draft->isPending())
            ->unique('id')
            ->values();
        $draftIds = $drafts->pluck('id')->all();
        if ($draftIds === []) {
            throw ValidationException::withMessages([
                'employees' => 'No employee drafts to activate.',
            ]);
        }

        $base = 0.0;
        $interval = null;
        foreach ($drafts as $draft) {
            $amounts = $this->lineAmounts($draft->plan ?? Plan::query()->find($draft->plan_id), $draft->billing_interval, $company);
            if ($amounts === null) {
                throw ValidationException::withMessages([
                    'employees' => 'Plan pricing is missing for '.$draft->fullName().'.',
                ]);
            }
            $interval ??= $draft->billing_interval;
            $base += $amounts['base'];
        }

        $amounts = \App\Support\EnrollmentTotalDiscount::apply($base, $discountAmount, $company);

        $receiptPath = null;
        if ($receipt) {
            $receiptPath = $receipt->store('company-invoice-receipts/'.$company->id, 'local');
        }

        try {
            return DB::transaction(function () use (
                $company,
                $draftIds,
                $invoiceReference,
                $paymentSource,
                $amounts,
                $interval,
                $actor,
                $receiptPath,
                $paymentNotes,
            ) {
                CompanyEmployeeDraft::query()
                    ->whereIn('id', $draftIds)
                    ->update([
                        'payment_decision' => CompanyEmployeeDraft::PAYMENT_ALREADY_PAID,
                        'invoice_reference' => $invoiceReference,
                        'payment_source' => $paymentSource,
                    ]);

                $payment = CompanyPayment::create([
                    'company_id' => $company->id,
                    'invoice_number' => $invoiceReference,
                    'description' => 'External / advance payment ('.$paymentSource.') — '.count($draftIds).' employee(s)'
                        .($actor ? ' · recorded by '.$actor->name : ''),
                    'employee_count' => count($draftIds),
                    'billing_interval' => $interval,
                    'subtotal' => $amounts['base'],
                    'discount' => $amounts['discount'],
                    'tax' => $amounts['tax'],
                    'amount' => $amounts['total'],
                    'currency' => 'USD',
                    'status' => CompanyPayment::STATUS_PAID,
                    'provider' => CompanyPayment::PROVIDER_EXTERNAL,
                    'provider_reference' => $paymentSource,
                    'receipt_path' => $receiptPath,
                    'payment_notes' => $paymentNotes ? Str::limit(trim($paymentNotes), 500, '') : null,
                    'paid_at' => now(),
                ]);

                $result = (new CompanyEmployeeProvisionService())->provisionPendingDrafts($company->fresh(), $draftIds);

                $freshCompany = $company->fresh();
                $activeSeats = $freshCompany->memberships()->count();
                $freshCompany->forceFill([
                    'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
                    'activated_at' => $freshCompany->activated_at ?? now(),
                    'seat_limit' => max((int) ($freshCompany->seat_limit ?? 0), $activeSeats),
                    'subscribed_interval' => $interval ?: $freshCompany->subscribed_interval,
                    'cart_discount_amount' => null,
                ])->save();

                $this->closeOpenCartInvoices($freshCompany, $payment->invoice_number);

                return [
                    'provisioned' => $result['provisioned'],
                    'invited' => $result['invited'],
                    'payment' => $payment,
                    'amounts' => $amounts,
                ];
            });
        } catch (\Throwable $e) {
            if ($receiptPath) {
                Storage::disk('local')->delete($receiptPath);
            }
            throw $e;
        }
    }

    /**
     * Activate every pending (needs-collect) cart draft after admin records external payment.
     *
     * @return array{provisioned: int, invited: int, payment: CompanyPayment, amounts: array{base: float, tax: float, total: float}}
     */
    public function activatePendingCartAsPaid(
        Company $company,
        string $invoiceReference,
        string $paymentSource,
        ?User $actor = null,
        ?UploadedFile $receipt = null,
        ?string $paymentNotes = null,
    ): array {
        $drafts = $this->pendingDrafts($company)->all();
        if ($drafts === []) {
            throw ValidationException::withMessages([
                'employees' => 'There are no pending employees to activate for this company.',
            ]);
        }

        return $this->activateAlreadyPaidDrafts(
            company: $company,
            drafts: $drafts,
            invoiceReference: $invoiceReference,
            paymentSource: $paymentSource,
            actor: $actor,
            receipt: $receipt,
            paymentNotes: $paymentNotes,
            discountAmount: (float) ($company->cart_discount_amount ?? 0),
        );
    }

    /**
     * @param  array{
     *     first_name?: string,
     *     last_name?: string,
     *     email?: string,
     *     phone?: ?string,
     *     date_of_birth?: ?string,
     *     arrival_date?: ?string,
     *     plan_id?: int|string,
     *     billing_interval?: string,
     * }  $data
     */
    public function updateDraft(CompanyEmployeeDraft $draft, array $data): CompanyEmployeeDraft
    {
        if (! $draft->isPending()) {
            throw ValidationException::withMessages([
                'draft' => 'Only pending draft employees can be updated.',
            ]);
        }

        $company = $draft->company;
        $email = array_key_exists('email', $data)
            ? strtolower(trim((string) $data['email']))
            : (string) ($draft->email ?? '');
        $interval = strtolower((string) ($data['billing_interval'] ?? $draft->billing_interval));
        $planId = (int) ($data['plan_id'] ?? $draft->plan_id);

        $this->assertCheckoutablePlan($planId, $interval, $company);
        if ($email !== (string) ($draft->email ?? '')) {
            $this->assertUniquePendingEmail($company, $email, $draft->id);
        }
        $this->assertCompatibleInterval($company, $interval, $draft->id);

        $draft->fill([
            'first_name' => array_key_exists('first_name', $data) ? trim((string) $data['first_name']) : $draft->first_name,
            'last_name' => array_key_exists('last_name', $data) ? trim((string) $data['last_name']) : $draft->last_name,
            'email' => $email !== '' ? $email : null,
            'phone' => array_key_exists('phone', $data)
                ? (trim((string) ($data['phone'] ?? '')) ?: null)
                : $draft->phone,
            'date_of_birth' => array_key_exists('date_of_birth', $data)
                ? ($data['date_of_birth'] ?: null)
                : $draft->date_of_birth,
            'arrival_date' => array_key_exists('arrival_date', $data)
                ? $this->normalizeOptionalDate($data['arrival_date'] ?? null)
                : $draft->arrival_date,
            'plan_id' => $planId,
            'billing_interval' => $interval,
        ])->save();

        return $draft->fresh(['plan']);
    }

    private function normalizeOptionalDate(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    public function updatePendingDraftPlan(Company $company, CompanyEmployeeDraft $draft, int $planId, string $interval): CompanyEmployeeDraft
    {
        if ((int) $draft->company_id !== (int) $company->id || ! $draft->isPending()) {
            throw ValidationException::withMessages([
                'draft' => 'Only pending employee drafts can change plan before payment.',
            ]);
        }

        $interval = strtolower(trim($interval));
        $plan = $this->assertCheckoutablePlan($planId, $interval, $company);
        $this->assertCompatibleInterval($company, $interval, $draft->id);

        $draft->forceFill([
            'plan_id' => $plan->id,
            'billing_interval' => $interval,
        ])->save();

        return $draft->fresh(['plan']);
    }

    public function refreshOpenCartInvoice(Company $company): ?CompanyPayment
    {
        $companyId = (int) $company->id;
        $existing = CompanyPayment::query()
            ->where('company_id', $companyId)
            ->where('status', CompanyPayment::STATUS_DUE)
            ->orderByDesc('id')
            ->get()
            ->first(fn (CompanyPayment $payment) => $payment->isCartInvoice());

        if (! $existing) {
            return null;
        }

        if ($this->pendingDrafts($company)->isEmpty()) {
            $existing->forceFill([
                'status' => CompanyPayment::STATUS_CANCELLED,
                'payment_link_token' => null,
                'payment_link_expires_at' => null,
                'payment_notes' => trim(($existing->payment_notes ? $existing->payment_notes.' · ' : '').'Closed because the unpaid employee cart was emptied.'),
            ])->save();

            return null;
        }

        $dueAt = $existing->due_at;
        $payment = $this->issueCartInvoice($company->fresh());
        if ($dueAt) {
            $payment->forceFill(['due_at' => $dueAt])->save();
        }
        app(CompanyInvoicePaymentService::class)->ensurePaymentLink($payment);

        return $payment->fresh();
    }

    public function cancelDraft(CompanyEmployeeDraft $draft): void
    {
        if (! $draft->isPending()) {
            throw ValidationException::withMessages([
                'draft' => 'Only pending draft employees can be removed.',
            ]);
        }

        $draft->forceFill(['status' => CompanyEmployeeDraft::STATUS_CANCELLED])->save();
    }

    /**
     * @return Collection<int, CompanyEmployeeDraft>
     */
    public function pendingDrafts(Company $company): Collection
    {
        return $company->pendingEmployeeDrafts()
            ->with('plan')
            ->where(function ($query) {
                $query->where('payment_decision', CompanyEmployeeDraft::PAYMENT_NEEDS_COLLECT)
                    ->orWhereNull('payment_decision');
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * Unit price for one employee seat (not company package min_members multiplier).
     *
     * @return array{base: float, tax: float, total: float, rate?: float, exempt?: bool}|null
     */
    public function lineAmounts(Plan $plan, string $interval, ?\App\Models\Company $company = null): ?array
    {
        $interval = strtolower($interval);
        $unit = null;

        if ($company && $company->billing_per_employee_override !== null) {
            $monthly = (float) $company->billing_per_employee_override;
            if ($monthly > 0) {
                $unit = match ($interval) {
                    'yearly' => round($monthly * 12, 2),
                    default => $monthly,
                };
            }
        }

        if ($unit === null) {
            if ($interval === 'onetime') {
                $unit = (float) ($plan->price ?? 0);
            } elseif ($interval === 'monthly') {
                $unit = (float) ($plan->price_monthly ?? 0);
                if ($unit <= 0) {
                    $unit = (float) ($plan->price ?? 0);
                }
            } else {
                $unit = (float) ($plan->price ?? 0);
                if ($unit <= 0 && (float) ($plan->price_monthly ?? 0) > 0) {
                    $unit = round((float) $plan->price_monthly * 12, 2);
                }
            }
        }

        if ($unit <= 0) {
            return null;
        }

        $base = round($unit, 2);

        return \App\Support\TcaTax::split($base, $company);
    }

    /**
     * @return array{
     *     drafts: Collection<int, CompanyEmployeeDraft>,
     *     lines: list<array{draft: CompanyEmployeeDraft, base: float, tax: float, total: float}>,
     *     base: float,
     *     discount: float,
     *     taxable: float,
     *     tax: float,
     *     total: float,
     *     interval: string|null,
     *     count: int
     * }
     */
    public function cartSummary(Company $company, ?float $discountAmount = null): array
    {
        $drafts = $this->pendingDrafts($company);
        $lines = [];
        $base = 0.0;
        $interval = null;

        foreach ($drafts as $draft) {
            $amounts = $this->lineAmounts($draft->plan, $draft->billing_interval, $company);
            if ($amounts === null) {
                throw ValidationException::withMessages([
                    'drafts' => 'Plan pricing is missing for '.$draft->fullName().'.',
                ]);
            }

            $interval ??= $draft->billing_interval;
            $lines[] = [
                'draft' => $draft,
                'base' => $amounts['base'],
                'tax' => $amounts['tax'],
                'total' => $amounts['total'],
            ];
            $base += $amounts['base'];
        }

        $discount = $discountAmount ?? (float) ($company->cart_discount_amount ?? 0);
        $priced = \App\Support\EnrollmentTotalDiscount::apply($base, $discount, $company);

        return [
            'drafts' => $drafts,
            'lines' => $lines,
            'base' => $priced['base'],
            'discount' => $priced['discount'],
            'taxable' => $priced['taxable'],
            'tax' => $priced['tax'],
            'total' => $priced['total'],
            'interval' => $interval,
            'count' => $drafts->count(),
            'exempt' => (bool) $company->tax_exempt,
            'tax_label' => \App\Support\TcaTax::taxLineLabel($company),
        ];
    }

    /**
     * Create or refresh a due invoice for the pending employee cart so admin/HR can download and pay it.
     */
    public function issueCartInvoice(Company $company): CompanyPayment
    {
        $cart = $this->assertCartReady($company);
        $names = $cart['drafts']
            ->map(function (CompanyEmployeeDraft $draft) {
                $plan = $draft->plan?->name ?: 'plan';

                return trim($draft->fullName().' · '.$plan);
            })
            ->filter()
            ->take(4)
            ->implode(', ');
        if ($cart['count'] > 4) {
            $names .= ' +'.($cart['count'] - 4).' more';
        }

        $description = 'Employee cart invoice — '.$cart['count'].' employee'
            .($cart['count'] === 1 ? '' : 's')
            .($names !== '' ? ' · '.$names : '')
            .' ('.($cart['interval'] ?: 'yearly').')';

        $companyId = (int) $company->id;
        $existing = CompanyPayment::query()
            ->where('company_id', $companyId)
            ->where('status', CompanyPayment::STATUS_DUE)
            ->where(function ($query) use ($companyId) {
                $query->where('provider', CompanyPayment::PROVIDER_CART)
                    ->orWhere('invoice_number', 'like', 'BIZ-CART-'.$companyId.'-%');
            })
            ->orderByDesc('id')
            ->first();

        $payload = [
            'description' => $description,
            'employee_count' => (int) $cart['count'],
            'billing_interval' => $cart['interval'],
            'subtotal' => $cart['base'],
            'discount' => $cart['discount'],
            'tax' => $cart['tax'],
            'amount' => $cart['total'],
            'currency' => 'USD',
            'status' => CompanyPayment::STATUS_DUE,
            'provider' => CompanyPayment::PROVIDER_CART,
            'due_at' => now()->startOfDay(),
            'payment_notes' => 'cart_draft_ids:'.$cart['drafts']->pluck('id')->implode(','),
        ];

        if ($existing) {
            $existing->forceFill($payload)->save();

            return $existing->fresh();
        }

        return CompanyPayment::create($payload + [
            'company_id' => $company->id,
            'invoice_number' => sprintf('BIZ-CART-%d-%s', $company->id, now()->format('YmdHis')),
        ]);
    }

    /**
     * After a cart invoice is paid, activate the pending employees it covers.
     *
     * @return array{provisioned: int, invited: int}
     */
    public function settlePaidCartInvoice(CompanyPayment $payment): array
    {
        if (! $payment->isCartInvoice() || ! $payment->isPaid()) {
            return ['provisioned' => 0, 'invited' => 0];
        }

        $company = $payment->company ?: Company::query()->find($payment->company_id);
        if (! $company) {
            return ['provisioned' => 0, 'invited' => 0];
        }

        $draftIds = $this->cartDraftIdsFromPayment($payment);
        $pending = $this->pendingDrafts($company);
        if ($draftIds !== []) {
            $pending = $pending->whereIn('id', $draftIds)->values();
        }

        if ($pending->isEmpty()) {
            return ['provisioned' => 0, 'invited' => 0];
        }

        $result = (new CompanyEmployeeProvisionService())->provisionPendingDrafts(
            $company->fresh(),
            $pending->pluck('id')->all(),
        );

        $freshCompany = $company->fresh();
        $interval = strtolower((string) ($payment->billing_interval ?: $freshCompany->subscribed_interval ?: ''));
        $freshCompany->forceFill([
            'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
            'activated_at' => $freshCompany->activated_at ?? now(),
            'seat_limit' => max((int) ($freshCompany->seat_limit ?? 0), $freshCompany->memberships()->count()),
            'subscribed_interval' => in_array($interval, ['yearly', 'monthly', 'onetime'], true)
                ? $interval
                : $freshCompany->subscribed_interval,
            'cart_discount_amount' => null,
        ])->save();

        (new CompanyBillingService())->recalculate($freshCompany->fresh());

        return $result;
    }

    public function closeOpenCartInvoices(Company $company, ?string $exceptInvoiceNumber = null): void
    {
        $companyId = (int) $company->id;
        CompanyPayment::query()
            ->where('company_id', $companyId)
            ->where('status', CompanyPayment::STATUS_DUE)
            ->where(function ($query) use ($companyId) {
                $query->where('provider', CompanyPayment::PROVIDER_CART)
                    ->orWhere('invoice_number', 'like', 'BIZ-CART-'.$companyId.'-%');
            })
            ->when($exceptInvoiceNumber, fn ($query) => $query->where('invoice_number', '!=', $exceptInvoiceNumber))
            ->get()
            ->each(function (CompanyPayment $payment) {
                $payment->forceFill([
                    'status' => 'cancelled',
                    'payment_link_token' => null,
                    'payment_link_expires_at' => null,
                    'payment_notes' => trim(($payment->payment_notes ? $payment->payment_notes.' · ' : '').'Closed because the employee cart was paid another way.'),
                ])->save();
            });
    }

    /**
     * @return list<int>
     */
    private function cartDraftIdsFromPayment(CompanyPayment $payment): array
    {
        $notes = (string) ($payment->payment_notes ?? '');
        if (! preg_match('/cart_draft_ids:([0-9,]+)/', $notes, $matches)) {
            return [];
        }

        return collect(explode(',', $matches[1]))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();
    }

    public function assertCartReady(Company $company, ?float $discountAmount = null): array
    {
        $cart = $this->cartSummary($company, $discountAmount);
        if ($cart['count'] < 1) {
            throw ValidationException::withMessages([
                'drafts' => 'Add at least one employee with a plan before paying.',
            ]);
        }

        $intervals = $cart['drafts']->pluck('billing_interval')->unique()->values();
        if ($intervals->count() > 1) {
            throw ValidationException::withMessages([
                'drafts' => 'All draft employees must share the same billing interval before checkout.',
            ]);
        }

        return $cart;
    }

    private function assertCheckoutablePlan(int $planId, string $interval, ?Company $company = null): Plan
    {
        $plan = Plan::query()->whereKey($planId)->where('active', true)->first();
        if (! $plan || ! in_array($plan->category, BusinessPlanCheckoutService::ALLOWED_CATEGORIES, true)) {
            throw ValidationException::withMessages([
                'plan_id' => 'Select an active Retail, Small Business, or Corporate plan.',
            ]);
        }

        if ($this->lineAmounts($plan, $interval, $company) === null) {
            throw ValidationException::withMessages([
                'plan_id' => 'This plan has no price for the selected interval.',
            ]);
        }

        return $plan;
    }

    private function assertUniquePendingEmail(Company $company, string $email, ?int $ignoreId = null): void
    {
        if ($email === '') {
            return;
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages([
                'email' => 'Enter a valid employee email, or leave it blank.',
            ]);
        }

        $exists = CompanyEmployeeDraft::query()
            ->where('company_id', $company->id)
            ->where('status', CompanyEmployeeDraft::STATUS_PENDING)
            ->where('email', $email)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'email' => 'This email is already on the pending employee list.',
            ]);
        }
    }

    private function assertCompatibleInterval(Company $company, string $interval, ?int $ignoreId = null): void
    {
        if (! in_array($interval, ['yearly', 'monthly', 'onetime'], true)) {
            throw ValidationException::withMessages([
                'billing_interval' => 'Choose yearly, monthly, or onetime billing.',
            ]);
        }

        $existing = CompanyEmployeeDraft::query()
            ->where('company_id', $company->id)
            ->where('status', CompanyEmployeeDraft::STATUS_PENDING)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->value('billing_interval');

        if ($existing && $existing !== $interval) {
            throw ValidationException::withMessages([
                'billing_interval' => 'All draft employees must use the same billing interval (currently '.$existing.').',
            ]);
        }
    }
}
