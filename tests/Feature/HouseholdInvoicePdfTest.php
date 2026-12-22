<?php

namespace Tests\Feature;

use App\Models\HouseholdOrder;
use App\Models\HouseholdOrderLine;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Support\InvoicePdfPresenter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HouseholdInvoicePdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        config([
            'usa_payments.security_key' => 'test-security-key',
            'usa_payments.tokenization_key' => 'test-tokenization-key',
        ]);
    }

    public function test_admin_can_download_unpaid_household_invoice_pdf(): void
    {
        [$admin, $order] = $this->unpaidOrder();

        $this->actingAs($admin)
            ->get(route('portal.customers.show', $order->account_user_id))
            ->assertOk()
            ->assertSee('Invoice PDF', false)
            ->assertSee(route('admin.household-enrollment.invoice', $order), false);

        $response = $this->actingAs($admin)
            ->get(route('admin.household-enrollment.invoice', $order));

        $response->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->assertStringContainsString('HH-UNPAID-INV', (string) $response->headers->get('content-disposition'));

        $html = view('customer.membership.household-invoice-pdf', [
            'order' => $order->fresh(['lines.plan', 'lines.membership', 'memberships']),
            'brand' => InvoicePdfPresenter::brand(),
            'payerName' => $order->payerFullName(),
        ])->render();

        $this->assertStringContainsString('HH-UNPAID-INV', $html);
        $this->assertStringContainsString('Unpaid', $html);
        $this->assertStringContainsString('Amount due', $html);
        $this->assertStringContainsString('$219.99', $html);
        $this->assertStringContainsString('Coverage activates after payment.', $html);
        $this->assertStringNotContainsString('Combined invoice for all memberships', $html);
    }

    public function test_guest_can_download_unpaid_household_invoice_from_payment_link(): void
    {
        [, $order] = $this->unpaidOrder();

        $this->get(route('household.pay.show', ['token' => $order->payment_link_token]))
            ->assertOk()
            ->assertSee('Download invoice PDF', false);

        $response = $this->get(route('household.pay.invoice', ['token' => $order->payment_link_token]));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_customer_can_download_paid_household_invoice(): void
    {
        $customer = User::factory()->create();
        $customer->assignRole('customer');

        $plan = $this->plan();
        $order = HouseholdOrder::query()->create([
            'reference' => 'HH-PAID-INV',
            'status' => HouseholdOrder::STATUS_PAID,
            'payer_first_name' => 'Arielle',
            'payer_last_name' => 'Mevs',
            'payer_email' => $customer->email,
            'account_user_id' => $customer->id,
            'payment_method' => 'manual',
            'payment_status' => 'paid',
            'subtotal' => 199.99,
            'tax_amount' => 20.00,
            'total_amount' => 219.99,
            'paid_at' => now(),
        ]);
        $membership = Membership::query()->create([
            'plan_id' => $plan->id,
            'account_user_id' => $customer->id,
            'household_order_id' => $order->id,
            'membership_number' => 'HERO-HH-PAID',
            'status' => 'pending_enrollment',
            'payment_billing_interval' => 'yearly',
            'payment_total_amount' => 219.99,
            'paid_at' => now(),
        ]);
        HouseholdOrderLine::query()->create([
            'household_order_id' => $order->id,
            'sort_order' => 0,
            'plan_id' => $plan->id,
            'billing_interval' => 'yearly',
            'qty' => 1,
            'auto_renew' => true,
            'unit_price' => 199.99,
            'line_total' => 199.99,
            'membership_id' => $membership->id,
            'covered_people' => [[
                'first_name' => 'Arielle',
                'last_name' => 'Mevs',
                'relationship' => 'primary',
                'is_primary' => true,
            ]],
        ]);

        $response = $this->actingAs($customer)
            ->get(route('customer.membership.household-invoice'));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_customer_cannot_download_another_household_invoice_from_admin_route(): void
    {
        [, $order] = $this->unpaidOrder();
        $customer = User::factory()->create();
        $customer->assignRole('customer');

        $this->actingAs($customer)
            ->get(route('admin.household-enrollment.invoice', $order))
            ->assertForbidden();
    }

    /**
     * @return array{0: User, 1: HouseholdOrder}
     */
    private function unpaidOrder(): array
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create(['email' => 'payer.ht@example.com']);
        $customer->assignRole('customer');

        $plan = $this->plan();
        $order = HouseholdOrder::query()->create([
            'reference' => 'HH-UNPAID-INV',
            'status' => HouseholdOrder::STATUS_AWAITING_PAYMENT,
            'payer_first_name' => 'Arielle',
            'payer_last_name' => 'Mevs',
            'payer_email' => 'payer.ht@example.com',
            'payer_phone' => '+50937000000',
            'account_user_id' => $customer->id,
            'payment_method' => 'email_link',
            'payment_status' => 'unpaid',
            'payment_link_token' => str_repeat('b', 64),
            'payment_link_expires_at' => now()->addDay(),
            'subtotal' => 199.99,
            'discount_amount' => 0,
            'tax_amount' => 20.00,
            'total_amount' => 219.99,
            'created_by' => $admin->id,
        ]);

        HouseholdOrderLine::query()->create([
            'household_order_id' => $order->id,
            'sort_order' => 0,
            'plan_id' => $plan->id,
            'billing_interval' => 'yearly',
            'qty' => 1,
            'auto_renew' => true,
            'unit_price' => 199.99,
            'line_total' => 199.99,
            'covered_people' => [[
                'first_name' => 'Arielle',
                'last_name' => 'Mevs',
                'date_of_birth' => '1990-01-01',
                'relationship' => 'primary',
                'is_primary' => true,
            ]],
        ]);

        return [$admin, $order];
    }

    private function plan(): Plan
    {
        return Plan::query()->create([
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
}
