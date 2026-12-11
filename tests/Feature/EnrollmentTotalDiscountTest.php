<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Support\EnrollmentTotalDiscount;
use App\Support\TcaTax;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentTotalDiscountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_discount_reduces_subtotal_before_tax(): void
    {
        $priced = EnrollmentTotalDiscount::apply(250.0, 50.0);

        $this->assertSame(250.0, $priced['base']);
        $this->assertSame(50.0, $priced['discount']);
        $this->assertSame(200.0, $priced['taxable']);
        $this->assertEqualsWithDelta(round(200.0 * TcaTax::configuredRate(), 2), $priced['tax'], 0.001);
        $this->assertEqualsWithDelta(200.0 + $priced['tax'], $priced['total'], 0.001);
    }

    public function test_discount_cannot_exceed_subtotal(): void
    {
        $priced = EnrollmentTotalDiscount::apply(100.0, 150.0);

        $this->assertSame(100.0, $priced['discount']);
        $this->assertSame(0.0, $priced['taxable']);
        $this->assertSame(0.0, $priced['tax']);
        $this->assertSame(0.0, $priced['total']);
    }

    public function test_walk_in_enrollment_stores_discounted_total(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $plan = Plan::create([
            'code' => 'HR-DISC',
            'name' => 'Discount Walk-in',
            'category' => 'retail',
            'retail_subgroup' => 'annual_individual',
            'billing_interval' => 'yearly',
            'price' => 250,
            'price_monthly' => 25,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.enrollment.store'), [
                'plan_id' => $plan->id,
                'interval' => 'yearly',
                'payment_method' => 'manual',
                'first_name' => 'Disc',
                'last_name' => 'Member',
                'email' => 'disc.member@example.com',
                'discount_amount' => '50',
            ])
            ->assertRedirect(route('admin.enrollment.index'))
            ->assertSessionHas('status');

        $membership = Membership::query()->where('account_user_id', User::query()->where('email', 'disc.member@example.com')->value('id'))->first();
        $this->assertNotNull($membership);
        $this->assertEquals(50.0, (float) $membership->payment_discount_amount);
        $this->assertEquals(250.0, (float) $membership->payment_base_amount);
        $expected = EnrollmentTotalDiscount::apply(250.0, 50.0, null, $membership);
        $this->assertEquals($expected['total'], (float) $membership->payment_total_amount);
    }

    public function test_company_cart_discount_applies_before_tax(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $company = Company::query()->create([
            'name' => 'Discount Co',
            'cart_discount_amount' => 25,
        ]);

        $plan = Plan::create([
            'code' => 'SB-DISC',
            'name' => 'SB Discount',
            'category' => 'business',
            'billing_interval' => 'yearly',
            'price' => 100,
            'price_monthly' => 10,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);

        $draftService = app(\App\Services\CompanyEmployeeDraftService::class);
        $draftService->createDraftsFromRows($company, [[
            'first_name' => 'Ann',
            'last_name' => 'Employee',
            'email' => 'ann@example.com',
            'plan_id' => $plan->id,
            'billing_interval' => 'yearly',
        ]], $admin);

        $cart = $draftService->cartSummary($company->fresh());
        $this->assertSame(25.0, $cart['discount']);
        $this->assertSame(round(max(0, $cart['base'] - 25), 2), $cart['taxable']);
        $this->assertEqualsWithDelta(
            EnrollmentTotalDiscount::apply($cart['base'], 25.0, $company)['total'],
            $cart['total'],
            0.001
        );
    }
}
