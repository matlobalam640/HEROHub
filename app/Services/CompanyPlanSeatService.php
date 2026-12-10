<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyPayment;
use App\Models\CompanyPlanSeat;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Plan;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CompanyPlanSeatService
{
    /**
     * @param  list<array{plan_id:int, qty:int, billing_interval?:string}>  $lines
     */
    public function grant(
        Company $company,
        array $lines,
        string $defaultInterval = 'yearly',
        ?OrganizationEnrollmentRequest $enrollment = null,
        ?CompanyPayment $payment = null,
    ): void {
        DB::transaction(function () use ($company, $lines, $defaultInterval, $enrollment, $payment) {
            foreach ($lines as $line) {
                $planId = (int) ($line['plan_id'] ?? 0);
                $qty = (int) ($line['qty'] ?? 0);
                if ($planId < 1 || $qty < 1) {
                    continue;
                }

                $interval = strtolower((string) ($line['billing_interval'] ?? $defaultInterval));
                if (! in_array($interval, ['yearly', 'monthly', 'onetime'], true)) {
                    $interval = 'yearly';
                }

                $seat = CompanyPlanSeat::query()->firstOrNew([
                    'company_id' => $company->id,
                    'plan_id' => $planId,
                    'billing_interval' => $interval,
                ]);

                $seat->purchased_qty = (int) $seat->purchased_qty + $qty;
                if ($enrollment && ! $seat->source_enrollment_request_id) {
                    $seat->source_enrollment_request_id = $enrollment->id;
                }
                if ($payment) {
                    $seat->source_payment_id = $payment->id;
                }
                $seat->save();
            }

            $this->syncSeatLimit($company->fresh());
        });
    }

    public function remaining(Company $company, int $planId, string $interval): int
    {
        $interval = strtolower($interval);
        $seat = CompanyPlanSeat::query()
            ->where('company_id', $company->id)
            ->where('plan_id', $planId)
            ->where('billing_interval', $interval)
            ->first();

        return $seat ? $seat->remaining() : 0;
    }

    /**
     * @return Collection<int, CompanyPlanSeat>
     */
    public function inventory(Company $company): Collection
    {
        return CompanyPlanSeat::query()
            ->with('plan')
            ->where('company_id', $company->id)
            ->orderBy('plan_id')
            ->get();
    }

    public function consume(Company $company, int $planId, string $interval, int $qty = 1): void
    {
        $interval = strtolower($interval);
        $qty = max(1, $qty);

        DB::transaction(function () use ($company, $planId, $interval, $qty) {
            $seat = CompanyPlanSeat::query()
                ->where('company_id', $company->id)
                ->where('plan_id', $planId)
                ->where('billing_interval', $interval)
                ->lockForUpdate()
                ->first();

            if (! $seat || $seat->remaining() < $qty) {
                throw ValidationException::withMessages([
                    'plan_id' => 'No prepaid seats remaining for this plan. Add the employee to the cart to purchase an additional seat.',
                ]);
            }

            $seat->used_qty = (int) $seat->used_qty + $qty;
            $seat->save();
        });
    }

    /**
     * Purchase additional seats (overage) and mark them used in one step.
     *
     * @param  list<array{plan_id:int, qty:int, billing_interval?:string}>  $lines
     */
    public function grantAndConsume(
        Company $company,
        array $lines,
        string $defaultInterval = 'yearly',
        ?CompanyPayment $payment = null,
    ): void {
        DB::transaction(function () use ($company, $lines, $defaultInterval, $payment) {
            foreach ($lines as $line) {
                $planId = (int) ($line['plan_id'] ?? 0);
                $qty = (int) ($line['qty'] ?? 0);
                if ($planId < 1 || $qty < 1) {
                    continue;
                }

                $interval = strtolower((string) ($line['billing_interval'] ?? $defaultInterval));
                if (! in_array($interval, ['yearly', 'monthly', 'onetime'], true)) {
                    $interval = 'yearly';
                }

                $seat = CompanyPlanSeat::query()
                    ->where('company_id', $company->id)
                    ->where('plan_id', $planId)
                    ->where('billing_interval', $interval)
                    ->lockForUpdate()
                    ->first();

                if (! $seat) {
                    $seat = new CompanyPlanSeat([
                        'company_id' => $company->id,
                        'plan_id' => $planId,
                        'billing_interval' => $interval,
                        'purchased_qty' => 0,
                        'used_qty' => 0,
                    ]);
                }

                $seat->purchased_qty = (int) $seat->purchased_qty + $qty;
                $seat->used_qty = (int) $seat->used_qty + $qty;
                if ($payment) {
                    $seat->source_payment_id = $payment->id;
                }
                $seat->save();
            }

            $this->syncSeatLimit($company->fresh());
        });
    }

    public function syncSeatLimit(Company $company): void
    {
        $purchased = (int) CompanyPlanSeat::query()
            ->where('company_id', $company->id)
            ->sum('purchased_qty');

        $company->forceFill([
            'seat_limit' => max($purchased, (int) ($company->seat_limit ?? 0), $company->memberships()->count()),
        ])->save();
    }

    public function preferredPlanId(Company $company): ?int
    {
        if ($company->default_plan_id) {
            return (int) $company->default_plan_id;
        }

        $seat = $this->inventory($company)
            ->filter(fn (CompanyPlanSeat $s) => $s->remaining() > 0)
            ->sortByDesc(fn (CompanyPlanSeat $s) => $s->remaining())
            ->first();

        return $seat?->plan_id;
    }

    public function preferredInterval(Company $company): string
    {
        if (filled($company->subscribed_interval)) {
            return strtolower((string) $company->subscribed_interval);
        }

        $seat = $this->inventory($company)
            ->filter(fn (CompanyPlanSeat $s) => $s->remaining() > 0)
            ->first();

        return $seat?->billing_interval ?: 'yearly';
    }

    /**
     * Grant seats from a paid organization enrollment request snapshot.
     */
    public function grantFromEnrollment(Company $company, OrganizationEnrollmentRequest $request, ?CompanyPayment $payment = null): void
    {
        $defaultInterval = strtolower((string) ($request->billing_cycle ?: 'yearly'));
        if (! in_array($defaultInterval, ['yearly', 'monthly', 'onetime'], true)) {
            $defaultInterval = 'yearly';
        }

        $lines = [];
        foreach ($request->plan_quantities ?? [] as $row) {
            $interval = strtolower((string) ($row['billing_interval'] ?? $defaultInterval));
            if (! in_array($interval, ['yearly', 'monthly', 'onetime'], true)) {
                $interval = $defaultInterval;
            }

            $lines[] = [
                'plan_id' => (int) ($row['plan_id'] ?? 0),
                'qty' => (int) ($row['qty'] ?? 0),
                'billing_interval' => $interval,
            ];
        }

        $this->grant($company, $lines, $defaultInterval, $request, $payment);

        $firstPlanId = (int) (($request->plan_quantities[0]['plan_id'] ?? 0));
        $firstInterval = strtolower((string) ($request->plan_quantities[0]['billing_interval'] ?? $defaultInterval));
        if (! in_array($firstInterval, ['yearly', 'monthly', 'onetime'], true)) {
            $firstInterval = $defaultInterval;
        }
        if ($firstPlanId > 0 && Plan::query()->whereKey($firstPlanId)->exists()) {
            $company->forceFill([
                'default_plan_id' => $firstPlanId,
                'subscribed_interval' => $firstInterval,
            ])->save();
        }
    }
}
