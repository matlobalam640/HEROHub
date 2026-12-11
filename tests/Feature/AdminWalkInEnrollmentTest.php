<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\WalkInEnrollmentController;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminWalkInEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Mail::fake();

        config([
            'usa_payments.security_key' => 'test-security-key',
            'usa_payments.tokenization_key' => 'test-tokenization-key',
            'usa_payments.tax_rate' => 0.10,
            'usa_payments.plan_ids.HR-02' => ['yearly' => 'HR-02Y', 'monthly' => 'HR-02M'],
            'usa_payments.plan_ids.SMB-02' => ['yearly' => 'SMB-02Y'],
        ]);
    }

    private function createRetailPlan(): Plan
    {
        return Plan::create([
            'code' => 'HR-02',
            'name' => 'Local annual',
            'category' => 'retail',
            'retail_subgroup' => 'annual_individual',
            'sort_order' => 1,
            'billing_interval' => 'yearly',
            'price' => 199.99,
            'price_monthly' => 20.83,
            'currency' => 'USD',
            'active' => true,
        ]);
    }

    public function test_admin_can_open_walk_in_enrollment_form(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $plan = $this->createRetailPlan();
        Plan::create([
            'code' => 'SMB-01',
            'name' => 'Small business team',
            'category' => 'business',
            'sort_order' => 1,
            'billing_interval' => 'monthly',
            'price_monthly' => 199.00,
            'currency' => 'USD',
            'active' => true,
        ]);

        $response = $this->actingAs($admin)
            ->get(route('admin.enrollment.index'))
            ->assertOk()
            ->assertSee('Enroll walk-in member', false)
            ->assertSee('Plan type', false)
            ->assertSee('Select plan type', false)
            ->assertSee('Select a plan', false);

        // Monthly must use price_monthly ($20.83), not the annual list price ($199.99).
        $response->assertViewHas('planPricing', function (array $planPricing) use ($plan) {
            $monthly = $planPricing[(string) $plan->id]['monthly']['base'] ?? null;

            return abs((float) $monthly - 20.83) < 0.001;
        });
    }

    public function test_manual_walk_in_enrollment_accepts_small_business_plan(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $plan = Plan::create([
            'code' => 'SMB-02',
            'name' => 'Small business annual',
            'category' => 'business',
            'sort_order' => 1,
            'billing_interval' => 'yearly',
            'price' => 2400.00,
            'currency' => 'USD',
            'active' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.enrollment.store'), [
                'plan_id' => $plan->id,
                'interval' => 'yearly',
                'payment_method' => 'manual',
                'first_name' => 'Biz',
                'last_name' => 'WalkIn',
                'email' => 'biz.walkin@example.com',
            ])
            ->assertRedirect(route('admin.enrollment.index'))
            ->assertSessionHas('status');

        $membership = Membership::query()->whereHas('accountUser', fn ($q) => $q->where('email', 'biz.walkin@example.com'))->first();
        $this->assertNotNull($membership);
        $this->assertSame($plan->id, $membership->plan_id);
        $this->assertSame('pending_enrollment', $membership->status);
    }

    public function test_manual_walk_in_enrollment_creates_pending_enrollment_membership(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $plan = $this->createRetailPlan();

        $this->actingAs($admin)
            ->post(route('admin.enrollment.store'), [
                'plan_id' => $plan->id,
                'interval' => 'yearly',
                'payment_method' => 'manual',
                'first_name' => 'Walk',
                'last_name' => 'In',
                'email' => 'walkin@example.com',
                'phone' => '+1 555 010 2000',
            ])
            ->assertRedirect(route('admin.enrollment.index'))
            ->assertSessionHas('status');

        $membership = Membership::query()->whereHas('accountUser', fn ($q) => $q->where('email', 'walkin@example.com'))->first();
        $this->assertNotNull($membership);
        $this->assertSame('pending_enrollment', $membership->status);
        $this->assertSame('manual', $membership->billing_provider);
        $this->assertSame('manual', $membership->enrollment_payment_method);
        $this->assertEquals(199.99, (float) $membership->payment_base_amount);
        $this->assertEquals(20.00, (float) $membership->payment_tax_amount);
        $this->assertEquals(219.99, (float) $membership->payment_total_amount);
        $this->assertMatchesRegularExpression('/^HERO-WLK-\d{4}-\d{6}$/', $membership->membership_number);
    }

    public function test_manual_walk_in_monthly_billing_uses_price_monthly_not_annual_price(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $plan = Plan::create([
            'code' => 'HR-02',
            'name' => 'Local – Individual (annual)',
            'category' => 'retail',
            'retail_subgroup' => 'annual_individual',
            'sort_order' => 1,
            'billing_interval' => 'yearly',
            'price' => 250.00,
            'price_monthly' => 27.00,
            'currency' => 'USD',
            'active' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.enrollment.store'), [
                'plan_id' => $plan->id,
                'interval' => 'monthly',
                'payment_method' => 'manual',
                'first_name' => 'Month',
                'last_name' => 'Payer',
                'email' => 'month.walkin@example.com',
            ])
            ->assertRedirect(route('admin.enrollment.index'))
            ->assertSessionHas('status');

        $membership = Membership::query()->whereHas('accountUser', fn ($q) => $q->where('email', 'month.walkin@example.com'))->first();
        $this->assertNotNull($membership);
        $this->assertSame('monthly', $membership->payment_billing_interval);
        $this->assertEquals(27.00, (float) $membership->payment_base_amount);
        $this->assertEquals(2.70, (float) $membership->payment_tax_amount);
        $this->assertEquals(29.70, (float) $membership->payment_total_amount);
    }

    public function test_email_payment_link_walk_in_creates_pending_membership_and_sends_pay_email(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $plan = $this->createRetailPlan();

        $this->actingAs($admin)
            ->post(route('admin.enrollment.store'), [
                'plan_id' => $plan->id,
                'interval' => 'yearly',
                'payment_method' => 'email_link',
                'first_name' => 'Pay',
                'last_name' => 'Later',
                'email' => 'pay.later@example.com',
            ])
            ->assertRedirect(route('admin.enrollment.index'))
            ->assertSessionHas('status')
            ->assertSessionHas('walk_in_enrollment_result.payment_url');

        $membership = Membership::query()->whereHas('accountUser', fn ($q) => $q->where('email', 'pay.later@example.com'))->first();
        $this->assertNotNull($membership);
        $this->assertSame('inactive', $membership->status);
        $this->assertSame('email_link', $membership->enrollment_payment_method);
        $this->assertNotEmpty($membership->payment_link_token);
        $this->assertEquals(219.99, (float) $membership->payment_total_amount);
        $this->assertSame(
            route('walk-in.pay.show', ['token' => $membership->payment_link_token], true),
            $membership->paymentUrl()
        );

        Mail::assertQueued(\App\Mail\Membership\UserMembershipEventMail::class);

        $payUrl = route('walk-in.pay.show', ['token' => $membership->payment_link_token], false);

        $this->actingAs($admin)
            ->withSession([
                'walk_in_enrollment_result' => [
                    'membership_id' => $membership->id,
                    'membership_number' => $membership->membership_number,
                    'member_name' => 'Pay Later',
                    'email' => 'pay.later@example.com',
                    'payment_method' => 'email_link',
                    'payment_url' => $membership->paymentUrl(),
                    'amounts' => ['base' => 199.99, 'tax' => 20.00, 'total' => 219.99],
                ],
            ])
            ->get(route('admin.enrollment.index'))
            ->assertOk()
            ->assertSee('Payment link', false)
            ->assertSee('Copy link', false)
            ->assertSee($payUrl, false);

        $this->get(route('walk-in.pay.show', ['token' => $membership->payment_link_token]))
            ->assertOk()
            ->assertSee('Complete your membership payment', false);
    }

    public function test_usa_payments_walk_in_flow_activates_membership_after_checkout(): void
    {
        Http::fake([
            'usapayments.transactiongateway.com/*' => Http::response('response=1&response_code=100&transactionid=999888777&subscription_id=SUB-WLK-1'),
        ]);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $plan = $this->createRetailPlan();

        $response = $this->actingAs($admin)->post(route('admin.enrollment.store'), [
            'plan_id' => $plan->id,
            'interval' => 'yearly',
            'payment_method' => 'usa_payments',
            'first_name' => 'Card',
            'last_name' => 'Payer',
            'email' => 'card.walkin@example.com',
            'phone' => '+1 555 010 3000',
        ]);

        $response->assertRedirect();
        $location = $response->headers->get('Location');
        $this->assertNotNull($location);
        $this->assertStringContainsString('/admin/enrollment/checkout/', $location);

        $token = basename(parse_url($location, PHP_URL_PATH) ?: '');
        $this->assertNotSame('', $token);

        $membership = Membership::query()->whereHas('accountUser', fn ($q) => $q->where('email', 'card.walkin@example.com'))->first();
        $this->assertNotNull($membership);
        $this->assertSame('inactive', $membership->status);

        $this->actingAs($admin)
            ->post(route('admin.enrollment.checkout.submit'), [
                'token' => $token,
                'payment_token' => 'tok_test_123',
                'first_name' => 'Card',
                'last_name' => 'Payer',
                'email' => 'card.walkin@example.com',
                'phone' => '555-010-3000',
                'country' => 'USA',
                'state' => 'FL',
                'street' => '1 Main St',
                'city' => 'Miami',
                'zip_code' => '33101',
            ])
            ->assertRedirect(route('admin.enrollment.index'))
            ->assertSessionHas('status');

        $membership->refresh();
        $this->assertSame('pending_enrollment', $membership->status);
        $this->assertSame('usa_payments', $membership->billing_provider);
        $this->assertSame('SUB-WLK-1', $membership->billing_subscription_id);
        $this->assertNull(Cache::get(WalkInEnrollmentController::CHECKOUT_CACHE_PREFIX.$token));
    }
}
