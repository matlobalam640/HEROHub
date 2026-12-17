<?php

namespace Tests\Feature;

use App\Models\HouseholdOrder;
use App\Models\HouseholdOrderLine;
use App\Models\Member;
use App\Models\MemberDependent;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PortalCustomerDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'dispatch', 'customer', 'business'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    public function test_customer_list_name_links_to_customer_detail(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create([
            'name' => 'Clickable Customer',
            'email' => 'clickable@example.test',
        ]);
        $customer->assignRole('customer');

        $this->actingAs($admin)
            ->get(route('portal.coming-soon', ['page' => 'customers']))
            ->assertOk()
            ->assertSee(route('portal.customers.show', $customer), false)
            ->assertSee('Clickable Customer', false);
    }

    public function test_admin_can_open_customer_detail_with_memberships(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create([
            'name' => 'Detail Customer',
            'email' => 'detail@example.test',
        ]);
        $customer->assignRole('customer');

        $plan = Plan::create([
            'code' => 'CUST-PLAN',
            'name' => 'Customer Detail Plan',
            'category' => 'retail',
            'billing_interval' => 'yearly',
            'price' => 100,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);

        $membership = Membership::query()->create([
            'plan_id' => $plan->id,
            'account_user_id' => $customer->id,
            'membership_number' => 'HERO-CUST-1',
            'status' => 'active',
        ]);
        Member::query()->create([
            'membership_id' => $membership->id,
            'first_name' => 'Detail',
            'last_name' => 'Customer',
            'is_primary' => true,
            'qr_token' => 'qr-detail-customer',
        ]);

        $this->actingAs($admin)
            ->get(route('portal.customers.show', $customer))
            ->assertOk()
            ->assertSee('Detail Customer', false)
            ->assertSee('detail@example.test', false)
            ->assertSee('HERO-CUST-1', false)
            ->assertSee('Customer Detail Plan', false)
            ->assertSee(route('portal.membership.show', $membership), false)
            ->assertSee('Memberships', false)
            ->assertSee('Household packages', false)
            ->assertSee('Enrollment data', false)
            ->assertSee('Account', false)
            ->assertSee('aria-label="Customer sections"', false);
    }

    public function test_non_customer_user_detail_returns_not_found(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $business = User::factory()->create();
        $business->assignRole('business');

        $this->actingAs($admin)
            ->get(route('portal.customers.show', $business))
            ->assertNotFound();
    }

    public function test_customer_detail_shows_household_package_selections(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create([
            'name' => 'Natalie Handal',
            'email' => 'natalie.handal@example.com',
        ]);
        $customer->assignRole('customer');

        $family = Plan::create([
            'code' => 'HR-03C',
            'name' => 'VIP Family up to 4',
            'category' => 'retail',
            'retail_subgroup' => 'annual_family',
            'billing_interval' => 'yearly',
            'price' => 795.00,
            'currency' => 'USD',
            'active' => true,
            'included_members' => 4,
            'max_members' => 4,
            'sort_order' => 1,
        ]);

        $order = HouseholdOrder::query()->create([
            'reference' => 'HH-TEST-001',
            'status' => HouseholdOrder::STATUS_PAID,
            'payer_first_name' => 'Natalie',
            'payer_last_name' => 'Handal',
            'payer_email' => 'natalie.handal@example.com',
            'payer_phone' => '555-0100',
            'account_user_id' => $customer->id,
            'payment_method' => 'manual',
            'payment_status' => 'paid',
            'subtotal' => 795.00,
            'tax_amount' => 79.50,
            'total_amount' => 874.50,
            'paid_at' => now(),
            'created_by' => $admin->id,
        ]);

        $membership = Membership::query()->create([
            'plan_id' => $family->id,
            'account_user_id' => $customer->id,
            'household_order_id' => $order->id,
            'membership_number' => 'HERO-HH-1',
            'status' => 'pending_enrollment',
            'payment_billing_interval' => 'yearly',
            'payment_total_amount' => 874.50,
            'paid_at' => now(),
        ]);

        Member::query()->create([
            'membership_id' => $membership->id,
            'first_name' => 'Michel',
            'last_name' => 'Handal',
            'date_of_birth' => '1978-03-01',
            'is_primary' => true,
            'qr_token' => 'qr-hh-primary',
        ]);
        MemberDependent::query()->create([
            'membership_id' => $membership->id,
            'first_name' => 'Natalie',
            'last_name' => 'Handal',
            'date_of_birth' => '1980-05-01',
            'relationship' => 'spouse',
        ]);

        HouseholdOrderLine::query()->create([
            'household_order_id' => $order->id,
            'sort_order' => 0,
            'plan_id' => $family->id,
            'billing_interval' => 'yearly',
            'qty' => 1,
            'auto_renew' => true,
            'unit_price' => 795.00,
            'line_total' => 795.00,
            'membership_id' => $membership->id,
            'covered_people' => [
                [
                    'first_name' => 'Michel',
                    'last_name' => 'Handal',
                    'date_of_birth' => '1978-03-01',
                    'relationship' => 'primary',
                    'is_primary' => true,
                ],
                [
                    'first_name' => 'Natalie',
                    'last_name' => 'Handal',
                    'date_of_birth' => '1980-05-01',
                    'relationship' => 'spouse',
                ],
            ],
        ]);

        $this->actingAs($admin)
            ->get(route('portal.customers.show', $customer))
            ->assertOk()
            ->assertSee('Household packages', false)
            ->assertSee('HH-TEST-001', false)
            ->assertSee('VIP Family up to 4', false)
            ->assertSee('Michel Handal', false)
            ->assertSee('Natalie Handal', false)
            ->assertSee('spouse', false)
            ->assertSee('555-0100', false)
            ->assertSee('HERO-HH-1', false)
            ->assertSee('$874.50', false);
    }

    public function test_customer_detail_shows_copyable_household_payment_link_when_awaiting_payment(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create([
            'name' => 'Natalie Handal',
            'email' => 'miquelosa@example.com',
        ]);
        $customer->assignRole('customer');

        $token = 'hh-pay-token-copy-test-1234567890';
        $order = HouseholdOrder::query()->create([
            'reference' => 'HH-9BYDV7JDPZ',
            'status' => HouseholdOrder::STATUS_AWAITING_PAYMENT,
            'payer_first_name' => 'Natalie',
            'payer_last_name' => 'Handal',
            'payer_email' => 'miquelosa@example.com',
            'payer_phone' => '+50937019739',
            'account_user_id' => $customer->id,
            'payment_method' => 'email_link',
            'payment_status' => 'unpaid',
            'payment_link_token' => $token,
            'payment_link_expires_at' => now()->addHours(48),
            'subtotal' => 2795.00,
            'tax_amount' => 279.50,
            'total_amount' => 3074.50,
            'created_by' => $admin->id,
        ]);

        $payUrl = route('household.pay.show', ['token' => $token], false);

        $this->actingAs($admin)
            ->get(route('portal.customers.show', $customer))
            ->assertOk()
            ->assertSee('awaiting payment', false)
            ->assertSee('Payment link', false)
            ->assertSee('Copy link', false)
            ->assertSee($payUrl, false)
            ->assertSee('Resend payment email', false);

        $this->assertSame(
            route('household.pay.show', ['token' => $token], true),
            $order->fresh()->paymentUrl()
        );
    }

    public function test_customer_detail_shows_copyable_walk_in_payment_link_when_awaiting_payment(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create([
            'name' => 'Pay Later',
            'email' => 'pay.later.customer@example.test',
        ]);
        $customer->assignRole('customer');

        $plan = Plan::create([
            'code' => 'WLK-PAY',
            'name' => 'Walk-in Pay Later Plan',
            'category' => 'retail',
            'billing_interval' => 'yearly',
            'price' => 199.99,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);

        $token = 'walk-in-pay-token-copy-test-1234567890';
        $membership = Membership::query()->create([
            'plan_id' => $plan->id,
            'account_user_id' => $customer->id,
            'membership_number' => 'HERO-WLK-PAY-1',
            'status' => Membership::STATUS_INACTIVE,
            'enrollment_payment_method' => 'email_link',
            'payment_link_token' => $token,
            'payment_link_expires_at' => now()->addHours(48),
            'payment_total_amount' => 219.99,
        ]);
        Member::query()->create([
            'membership_id' => $membership->id,
            'first_name' => 'Pay',
            'last_name' => 'Later',
            'is_primary' => true,
            'qr_token' => 'qr-walkin-pay-later',
        ]);

        $payUrl = route('walk-in.pay.show', ['token' => $token], false);

        $this->actingAs($admin)
            ->get(route('portal.customers.show', $customer))
            ->assertOk()
            ->assertSee('Walk-in payment link', false)
            ->assertSee('Copy link', false)
            ->assertSee($payUrl, false);

        $this->actingAs($admin)
            ->get(route('portal.membership.show', $membership))
            ->assertOk()
            ->assertSee('Payment link', false)
            ->assertSee('Walk-in payment link', false)
            ->assertSee($payUrl, false)
            ->assertSee('Resend payment email', false);

        $this->assertSame(
            route('walk-in.pay.show', ['token' => $token], true),
            $membership->fresh()->paymentUrl()
        );
        $this->assertTrue($membership->fresh()->isAwaitingEmailPayment());
    }

    public function test_customer_detail_offers_edit_for_awaiting_payment_package_and_account(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create([
            'name' => 'West Indies Power',
            'email' => 'westindies.edit@example.com',
        ]);
        $customer->assignRole('customer');

        $order = HouseholdOrder::query()->create([
            'reference' => 'HM-XS4EUKUZPC',
            'status' => HouseholdOrder::STATUS_AWAITING_PAYMENT,
            'payer_first_name' => 'West',
            'payer_last_name' => 'Indies',
            'payer_email' => 'westindies.edit@example.com',
            'payer_phone' => '50937034545',
            'account_user_id' => $customer->id,
            'payment_method' => 'email_link',
            'payment_status' => 'unpaid',
            'payment_link_token' => 'edit-me-token',
            'payment_link_expires_at' => now()->addDay(),
            'subtotal' => 100.00,
            'tax_amount' => 10.00,
            'total_amount' => 110.00,
            'created_by' => $admin->id,
        ]);

        $this->actingAs($admin)
            ->get(route('portal.customers.show', $customer))
            ->assertOk()
            ->assertSee('Edit account', false)
            ->assertSee('Edit package', false)
            ->assertSee(route('admin.household-enrollment.edit', $order), false);

        $this->actingAs($admin)
            ->patch(route('portal.customers.update', $customer), [
                'name' => 'West Indies Power Updated',
                'email' => 'westindies.edit@example.com',
                'phone' => '50937039999',
            ])
            ->assertRedirect(route('portal.customers.show', ['user' => $customer, 'panel' => 'account']))
            ->assertSessionHas('status');

        $customer->refresh();
        $order->refresh();
        $this->assertSame('West Indies Power Updated', $customer->name);
        $this->assertSame('50937039999', $order->payer_phone);
    }
}
