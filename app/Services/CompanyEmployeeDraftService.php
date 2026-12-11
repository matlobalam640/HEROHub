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
                    'cart_discount_amount' => null,
                ])->save();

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
