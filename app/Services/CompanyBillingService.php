<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Membership;
use App\Models\Plan;
use App\Support\TcaTax;
use Illuminate\Support\Collection;

class CompanyBillingService
{
    /**
     * Recalculate cached headcount and estimated monthly total from active employee memberships.
     * Totals use each employee's own plan (companies do not carry a default plan).
     */
    public function recalculate(Company $company): void
    {
        $amounts = $this->activeEmployeeInvoiceAmounts($company, 'monthly');

        $company->forceFill([
            'billing_cached_active_employees' => $amounts['employee_count'],
            'billing_cached_monthly_total' => $amounts['subtotal'],
            'billing_calculated_at' => now(),
        ])->save();
    }

    /**
     * Business invoice math: plan pricing × active employees (per-seat plan prices, or company override × count).
     *
     * @return array{
     *     employee_count: int,
     *     interval: string,
     *     subtotal: float,
     *     tax: float,
     *     total: float,
     *     unit_label: string,
     *     memberships: Collection<int, Membership>
     * }
     */
    public function activeEmployeeInvoiceAmounts(Company $company, ?string $interval = null): array
    {
        $interval = strtolower((string) ($interval
            ?: $company->subscribed_interval
            ?: 'monthly'));
        if (! in_array($interval, ['monthly', 'yearly', 'onetime'], true)) {
            $interval = 'monthly';
        }

        $memberships = Membership::query()
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->with('plan')
            ->orderBy('id')
            ->get();

        $employeeCount = $memberships->count();
        $subtotal = 0.0;
        $unitLabel = 'plan pricing × employees';

        if ($company->billing_per_employee_override !== null && (float) $company->billing_per_employee_override > 0) {
            $monthly = (float) $company->billing_per_employee_override;
            $unit = $interval === 'yearly' ? round($monthly * 12, 2) : $monthly;
            $subtotal = round($employeeCount * $unit, 2);
            $unitLabel = '$'.number_format($unit, 2).' × '.$employeeCount.' employees';
        } else {
            $subtotal = round(
                $memberships->sum(function (Membership $membership) use ($interval) {
                    $plan = $membership->plan;
                    if (! $plan) {
                        return 0.0;
                    }

                    return $this->planAmountForInterval($plan, $interval);
                }),
                2
            );
            $unitLabel = 'sum of employee plan prices ('.$employeeCount.' employees)';
        }

        $split = TcaTax::split($subtotal, $company);

        return [
            'employee_count' => $employeeCount,
            'interval' => $interval,
            'subtotal' => $split['base'],
            'tax' => $split['tax'],
            'total' => $split['total'],
            'unit_label' => $unitLabel,
            'memberships' => $memberships,
        ];
    }

    public function planMonthlyAmount(Plan $plan): float
    {
        return $this->planAmountForInterval($plan, 'monthly');
    }

    public function planAmountForInterval(Plan $plan, string $interval): float
    {
        $interval = strtolower($interval);

        if ($interval === 'onetime') {
            return round((float) ($plan->price ?? 0), 2);
        }

        if ($interval === 'yearly') {
            $yearly = (float) ($plan->price ?? 0);
            if ($yearly > 0) {
                return round($yearly, 2);
            }
            $monthly = (float) ($plan->price_monthly ?? 0);

            return $monthly > 0 ? round($monthly * 12, 2) : 0.0;
        }

        // monthly
        if ($plan->price_monthly !== null && (float) $plan->price_monthly > 0) {
            return round((float) $plan->price_monthly, 2);
        }

        $price = (float) ($plan->price ?? 0);
        if ($price <= 0) {
            return 0.0;
        }

        $planInterval = strtolower((string) ($plan->billing_interval ?? 'monthly'));

        return $planInterval === 'yearly' ? round($price / 12, 2) : round($price, 2);
    }
}
