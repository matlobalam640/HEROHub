<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Membership;
use App\Models\Plan;

class CompanyBillingService
{
    /**
     * Recalculate cached headcount and estimated monthly total from active employee memberships.
     * Totals use each employee's own plan (companies do not carry a default plan).
     */
    public function recalculate(Company $company): void
    {
        $memberships = Membership::query()
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->with('plan')
            ->get();

        $activeCount = $memberships->count();

        if ($company->billing_per_employee_override !== null) {
            $total = round($activeCount * (float) $company->billing_per_employee_override, 2);
        } else {
            $total = round(
                $memberships->sum(function (Membership $membership) {
                    $plan = $membership->plan;
                    if (! $plan) {
                        return 0.0;
                    }

                    return $this->planMonthlyAmount($plan);
                }),
                2
            );
        }

        $company->forceFill([
            'billing_cached_active_employees' => $activeCount,
            'billing_cached_monthly_total' => $total,
            'billing_calculated_at' => now(),
        ])->save();
    }

    public function planMonthlyAmount(Plan $plan): float
    {
        if ($plan->price_monthly !== null && (float) $plan->price_monthly > 0) {
            return (float) $plan->price_monthly;
        }

        $price = (float) ($plan->price ?? 0);
        if ($price <= 0) {
            return 0.0;
        }

        $interval = strtolower((string) ($plan->billing_interval ?? 'monthly'));

        return $interval === 'yearly' ? round($price / 12, 2) : $price;
    }
}
