<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyPayment;
use App\Support\PortalInvite;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class RecurringCompanyInvoiceService
{
    public function __construct(
        private readonly CompanyBillingService $billingService = new CompanyBillingService(),
    ) {}

    /**
     * Create due recurring invoices for companies with active employees.
     * Amount = plan pricing × active employees (override or each employee plan).
     *
     * @return array{created: int, emailed: int, skipped: int}
     */
    public function generateDueInvoices(?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $created = 0;
        $emailed = 0;
        $skipped = 0;

        $companies = Company::query()
            ->with('ownerUser')
            ->whereHas('memberships', fn ($q) => $q->where('status', 'active'))
            ->orderBy('id')
            ->get();

        foreach ($companies as $company) {
            $result = $this->generateForCompany($company, $asOf);
            $created += $result['created'];
            $emailed += $result['emailed'];
            $skipped += $result['skipped'];
        }

        return compact('created', 'emailed', 'skipped');
    }

    /**
     * @return array{created: int, emailed: int, skipped: int}
     */
    public function generateForCompany(Company $company, ?Carbon $asOf = null): array
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $created = 0;
        $emailed = 0;
        $skipped = 0;

        if ($this->resolveInterval($company) === 'onetime') {
            return ['created' => 0, 'emailed' => 0, 'skipped' => 1];
        }

        $dueDate = $this->nextDueDate($company, $asOf);
        if ($dueDate === null || $dueDate->greaterThan($asOf)) {
            return ['created' => 0, 'emailed' => 0, 'skipped' => 1];
        }

        $interval = $this->resolveInterval($company);
        $invoiceNumber = $this->invoiceNumberFor($company, $dueDate);

        if (CompanyPayment::query()->where('invoice_number', $invoiceNumber)->exists()) {
            return ['created' => 0, 'emailed' => 0, 'skipped' => 1];
        }

        $amounts = $this->billingService->activeEmployeeInvoiceAmounts($company, $interval);
        if ($amounts['employee_count'] < 1 || $amounts['total'] <= 0) {
            return ['created' => 0, 'emailed' => 0, 'skipped' => 1];
        }

        $this->billingService->recalculate($company);

        $payment = CompanyPayment::create([
            'company_id' => $company->id,
            'invoice_number' => $invoiceNumber,
            'description' => 'Recurring company invoice — '.$amounts['unit_label'].' ('.$interval.')',
            'employee_count' => $amounts['employee_count'],
            'billing_interval' => $interval,
            'subtotal' => $amounts['subtotal'],
            'tax' => $amounts['tax'],
            'amount' => $amounts['total'],
            'currency' => 'USD',
            'status' => CompanyPayment::STATUS_DUE,
            'provider' => 'recurring',
            'provider_reference' => null,
            'paid_at' => null,
            'due_at' => $dueDate->copy()->startOfDay(),
        ]);

        $created++;

        if ($this->notifyHrInvoiceDue($company, $payment, $amounts)) {
            $emailed++;
        }

        Log::info('recurring_company_invoice.created', [
            'company_id' => $company->id,
            'invoice_number' => $invoiceNumber,
            'amount' => $payment->amount,
            'due_at' => $dueDate->toDateString(),
        ]);

        return compact('created', 'emailed', 'skipped');
    }

    /**
     * Create (or return) the next recurring invoice as payable status=due,
     * including early payment of an upcoming cycle that is not yet past due.
     */
    public function openUpcomingInvoice(Company $company): CompanyPayment
    {
        $preview = $this->previewNextInvoice($company);
        if ($preview === null) {
            $existingDue = CompanyPayment::query()
                ->where('company_id', $company->id)
                ->where('status', CompanyPayment::STATUS_DUE)
                ->orderByDesc('due_at')
                ->orderByDesc('id')
                ->first();

            if ($existingDue) {
                return $existingDue;
            }

            throw \Illuminate\Validation\ValidationException::withMessages([
                'invoice' => 'No upcoming invoice is available to open for payment.',
            ]);
        }

        $existing = CompanyPayment::query()
            ->where('invoice_number', $preview['invoice_number'])
            ->first();
        if ($existing) {
            return $existing;
        }

        $this->billingService->recalculate($company);

        $payment = CompanyPayment::create([
            'company_id' => $company->id,
            'invoice_number' => $preview['invoice_number'],
            'description' => 'Recurring company invoice — '.$preview['unit_label'].' ('.$preview['interval'].')',
            'employee_count' => $preview['employee_count'],
            'billing_interval' => $preview['interval'],
            'subtotal' => $preview['subtotal'],
            'tax' => $preview['tax'],
            'amount' => $preview['total'],
            'currency' => 'USD',
            'status' => CompanyPayment::STATUS_DUE,
            'provider' => CompanyPayment::PROVIDER_RECURRING,
            'provider_reference' => null,
            'paid_at' => null,
            'due_at' => $preview['due_at']->copy()->startOfDay(),
        ]);

        Log::info('recurring_company_invoice.opened_for_payment', [
            'company_id' => $company->id,
            'invoice_number' => $payment->invoice_number,
            'amount' => $payment->amount,
            'due_at' => $payment->due_at?->toDateString(),
        ]);

        return $payment;
    }

    /**
     * Preview the next recurring invoice (due or upcoming) without creating a row.
     *
     * @return array{
     *     due_at: Carbon,
     *     interval: string,
     *     invoice_number: string,
     *     employee_count: int,
     *     subtotal: float,
     *     tax: float,
     *     total: float,
     *     unit_label: string,
     *     is_due: bool
     * }|null
     */
    public function previewNextInvoice(Company $company, ?Carbon $asOf = null): ?array
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $interval = $this->resolveInterval($company);
        if ($interval === 'onetime') {
            return null;
        }

        $dueDate = $this->nextDueDate($company, $asOf);
        $isDue = $dueDate !== null;

        if ($dueDate === null) {
            $dueDate = $this->upcomingDueDate($company, $asOf);
        }

        if ($dueDate === null) {
            return null;
        }

        $invoiceNumber = $this->invoiceNumberFor($company, $dueDate);
        if (CompanyPayment::query()->where('invoice_number', $invoiceNumber)->exists()) {
            return null;
        }

        $amounts = $this->billingService->activeEmployeeInvoiceAmounts($company, $interval);
        if ($amounts['employee_count'] < 1 || $amounts['total'] <= 0) {
            return null;
        }

        return [
            'due_at' => $dueDate->copy()->startOfDay(),
            'interval' => $interval,
            'invoice_number' => $invoiceNumber,
            'employee_count' => $amounts['employee_count'],
            'subtotal' => $amounts['subtotal'],
            'tax' => $amounts['tax'],
            'total' => $amounts['total'],
            'unit_label' => $amounts['unit_label'],
            'is_due' => $isDue,
        ];
    }

    /**
     * Next recurring due date after the latest invoice, even if still in the future.
     */
    public function upcomingDueDate(Company $company, ?Carbon $asOf = null): ?Carbon
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $interval = $this->resolveInterval($company);

        $anchor = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->orderByDesc('due_at')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->first();

        if ($anchor) {
            $from = $anchor->due_at?->copy()
                ?? $anchor->paid_at?->copy()
                ?? $anchor->created_at?->copy();
            if (! $from) {
                return null;
            }

            $candidate = $this->advance($from->startOfDay(), $interval);
            for ($i = 0; $i < 36; $i++) {
                $exists = CompanyPayment::query()
                    ->where('company_id', $company->id)
                    ->where(function ($query) use ($company, $candidate) {
                        $query->where('invoice_number', $this->invoiceNumberFor($company, $candidate))
                            ->orWhere(function ($inner) use ($candidate) {
                                $inner->whereDate('due_at', $candidate->toDateString())
                                    ->orWhereDate('paid_at', $candidate->toDateString());
                            });
                    })
                    ->exists();

                if (! $exists) {
                    return $candidate;
                }

                $candidate = $this->advance($candidate, $interval);
            }

            return null;
        }

        $created = $company->created_at?->copy()?->startOfDay();
        if (! $created) {
            return null;
        }

        return $this->advance($created, $interval);
    }

    /**
     * Next invoice due date on or before $asOf (null if not due yet / cannot determine).
     */
    public function nextDueDate(Company $company, Carbon $asOf): ?Carbon
    {
        $anchor = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->orderByDesc('due_at')
            ->orderByDesc('paid_at')
            ->orderByDesc('id')
            ->first();

        $interval = $this->resolveInterval($company);

        if ($anchor) {
            $from = $anchor->due_at?->copy()
                ?? $anchor->paid_at?->copy()
                ?? $anchor->created_at?->copy();
            if (! $from) {
                return null;
            }

            $candidate = $this->advance($from->startOfDay(), $interval);

            // Walk forward through missed periods until we find one that still needs an invoice.
            for ($i = 0; $i < 36; $i++) {
                if ($candidate->gt($asOf)) {
                    return null;
                }

                $exists = CompanyPayment::query()
                    ->where('company_id', $company->id)
                    ->where(function ($query) use ($company, $candidate) {
                        $query->where('invoice_number', $this->invoiceNumberFor($company, $candidate))
                            ->orWhere(function ($inner) use ($candidate) {
                                $inner->whereDate('due_at', $candidate->toDateString())
                                    ->orWhereDate('paid_at', $candidate->toDateString());
                            });
                    })
                    ->exists();

                if (! $exists) {
                    return $candidate;
                }

                $candidate = $this->advance($candidate, $interval);
            }

            return null;
        }

        // First recurring cycle: use company created day-of-month starting next period after create.
        $created = $company->created_at?->copy()?->startOfDay();
        if (! $created) {
            return null;
        }

        $candidate = $this->advance($created, $interval);
        while ($candidate->lt($asOf)) {
            $candidate = $this->advance($candidate, $interval);
        }

        return $candidate->lte($asOf) ? $candidate : null;
    }

    private function resolveInterval(Company $company): string
    {
        $interval = strtolower((string) ($company->subscribed_interval ?: ''));
        if (in_array($interval, ['monthly', 'yearly', 'onetime'], true)) {
            return $interval;
        }

        $fromMembership = $this->majorityInterval(
            $company->memberships()
                ->where('status', 'active')
                ->whereNotNull('payment_billing_interval')
                ->pluck('payment_billing_interval')
                ->all()
        );
        if ($fromMembership !== null) {
            return $fromMembership;
        }

        $fromDraft = $this->majorityInterval(
            $company->employeeDrafts()
                ->whereIn('status', ['pending', 'provisioned'])
                ->whereNotNull('billing_interval')
                ->orderByDesc('id')
                ->pluck('billing_interval')
                ->all()
        );
        if ($fromDraft !== null) {
            return $fromDraft;
        }

        $fromPayment = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->whereNotNull('billing_interval')
            ->orderByDesc('id')
            ->value('billing_interval');

        $fromPayment = strtolower((string) $fromPayment);
        if (in_array($fromPayment, ['monthly', 'yearly', 'onetime'], true)) {
            return $fromPayment;
        }

        $planIntervals = $company->memberships()
            ->where('status', 'active')
            ->with('plan')
            ->get()
            ->map(function ($membership) {
                $planInterval = strtolower((string) ($membership->plan?->billing_interval ?: ''));

                return $planInterval === 'one_time' ? 'onetime' : $planInterval;
            })
            ->all();
        $fromPlan = $this->majorityInterval($planIntervals);
        if ($fromPlan !== null) {
            return $fromPlan;
        }

        return 'monthly';
    }

    /**
     * @param  list<mixed>  $intervals
     */
    private function majorityInterval(array $intervals): ?string
    {
        $counts = [];
        foreach ($intervals as $interval) {
            $normalized = strtolower(trim((string) $interval));
            if ($normalized === 'one_time') {
                $normalized = 'onetime';
            }
            if (! in_array($normalized, ['monthly', 'yearly', 'onetime'], true)) {
                continue;
            }
            $counts[$normalized] = ($counts[$normalized] ?? 0) + 1;
        }

        if ($counts === []) {
            return null;
        }

        arsort($counts);

        return (string) array_key_first($counts);
    }

    private function advance(Carbon $from, string $interval): Carbon
    {
        $date = $from->copy()->startOfDay();

        return match ($interval) {
            'yearly' => $date->addYear(),
            'onetime' => $date->addYears(100), // effectively never auto-renew
            default => $date->addMonthNoOverflow(),
        };
    }

    private function invoiceNumberFor(Company $company, Carbon $dueDate): string
    {
        return 'BIZ-RECUR-'.$company->id.'-'.$dueDate->format('Y-m');
    }

    /**
     * @param  array{employee_count:int, interval:string, subtotal:float, tax:float, total:float, unit_label:string}  $amounts
     */
    private function notifyHrInvoiceDue(Company $company, CompanyPayment $payment, array $amounts): bool
    {
        $owner = $company->ownerUser;
        if (! $owner?->email) {
            return false;
        }

        PortalInvite::sendUserInvite(
            user: $owner,
            subject: 'HERO invoice due — '.$company->name,
            headline: 'A recurring company invoice is due for '.$company->name.'.',
            detailLines: [
                'Invoice #: '.$payment->invoice_number,
                'Due date: '.$payment->due_at?->toFormattedDateString(),
                'Employees: '.$amounts['employee_count'],
                'Pricing: '.$amounts['unit_label'],
                'Subtotal: $'.number_format($amounts['subtotal'], 2),
                'Tax: $'.number_format($amounts['tax'], 2),
                'Total due: $'.number_format($amounts['total'], 2),
                'Sign in to the company portal to review Payment history & invoices.',
            ],
            actionUrl: route('business.payments.index', [], true),
            actionLabel: 'View invoices',
            footerNote: 'This invoice was generated automatically from active employee plan pricing.',
        );

        return true;
    }
}
