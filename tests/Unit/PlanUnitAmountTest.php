<?php

namespace Tests\Unit;

use App\Models\Plan;
use PHPUnit\Framework\TestCase;

class PlanUnitAmountTest extends TestCase
{
    public function test_yearly_catalog_plan_uses_price_monthly_for_monthly_interval(): void
    {
        $plan = new Plan([
            'billing_interval' => 'yearly',
            'price' => 250.00,
            'price_monthly' => 27.00,
            'currency' => 'USD',
        ]);

        $this->assertSame(250.00, $plan->unitAmountUsdForStripePlanChange('yearly'));
        $this->assertSame(27.00, $plan->unitAmountUsdForStripePlanChange('monthly'));
    }

    public function test_monthly_billed_plan_uses_price_when_price_monthly_missing(): void
    {
        $plan = new Plan([
            'billing_interval' => 'monthly',
            'price' => 27.00,
            'price_monthly' => null,
            'currency' => 'USD',
        ]);

        $this->assertSame(27.00, $plan->unitAmountUsdForStripePlanChange('monthly'));
        $this->assertSame(324.00, $plan->unitAmountUsdForStripePlanChange('yearly'));
    }

    public function test_yearly_catalog_plan_without_monthly_price_returns_null_for_monthly(): void
    {
        $plan = new Plan([
            'billing_interval' => 'yearly',
            'price' => 250.00,
            'price_monthly' => null,
            'currency' => 'USD',
        ]);

        $this->assertSame(250.00, $plan->unitAmountUsdForStripePlanChange('yearly'));
        $this->assertNull($plan->unitAmountUsdForStripePlanChange('monthly'));
    }
}
