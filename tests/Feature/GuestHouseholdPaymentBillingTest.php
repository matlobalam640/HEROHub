<?php

namespace Tests\Feature;

use App\Models\HouseholdOrder;
use App\Models\HouseholdOrderLine;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GuestHouseholdPaymentBillingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        config([
            'usa_payments.security_key' => 'test-security-key',
            'usa_payments.tokenization_key' => 'test-tokenization-key',
            'usa_payments.tax_rate' => 0.10,
            'usa_payments.plan_ids.HR-02' => ['yearly' => 'HR-02Y', 'monthly' => 'HR-02M'],
            'usa_payments.transact_url' => 'https://usapayments.transactiongateway.com/api/transact.php',
        ]);
    }

    public function test_guest_household_payment_sends_billing_address_to_gateway(): void
    {
        Http::fake([
            'usapayments.transactiongateway.com/*' => Http::response(
                'response=1&responsetext=SUCCESS&response_code=100&transactionid=TX-HH-1&subscription_id=SUB-HH-1'
            ),
        ]);

        $plan = Plan::create([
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

        $user = User::factory()->create(['email' => 'payer.ht@example.com']);
        $user->assignRole('customer');

        $token = str_repeat('a', 64);
        $order = HouseholdOrder::create([
            'reference' => 'HH-X54EURJZPC',
            'status' => HouseholdOrder::STATUS_AWAITING_PAYMENT,
            'payer_first_name' => 'Arielle',
            'payer_last_name' => 'Mevs',
            'payer_email' => 'payer.ht@example.com',
            'payer_phone' => '+50937000000',
            'account_user_id' => $user->id,
            'payment_method' => 'email_link',
            'payment_status' => 'unpaid',
            'payment_link_token' => $token,
            'payment_link_expires_at' => now()->addDay(),
            'subtotal' => 199.99,
            'tax_amount' => 20.00,
            'total_amount' => 219.99,
        ]);

        HouseholdOrderLine::create([
            'household_order_id' => $order->id,
            'sort_order' => 0,
            'plan_id' => $plan->id,
            'billing_interval' => 'yearly',
            'qty' => 1,
            'auto_renew' => true,
            'unit_price' => 199.99,
            'line_total' => 199.99,
            'covered_people' => [
                [
                    'first_name' => 'Arielle',
                    'last_name' => 'Mevs',
                    'date_of_birth' => '1990-01-01',
                    'relationship' => 'primary',
                    'role' => 'primary',
                    'is_primary' => true,
                ],
            ],
        ]);

        $this->post(route('household.pay.submit', ['token' => $token]), [
            'payment_token' => 'tok_test_hh',
            'first_name' => 'Arielle',
            'last_name' => 'Mevs',
            'email' => 'payer.ht@example.com',
            'company' => 'West Indies Power',
            'industry' => 'Membership',
            'phone' => '+50937000000',
            'country' => 'Haiti',
            'state' => 'Ouest',
            'street' => '12 Rue Example',
            'city' => 'Port-au-Prince',
            'zip_code' => 'HT6110',
        ])->assertRedirect(route('household.pay.success', ['reference' => 'HH-X54EURJZPC']));

        Http::assertSent(function ($request) {
            $data = $request->data();

            return ($data['address1'] ?? null) === '12 Rue Example'
                && ($data['city'] ?? null) === 'Port-au-Prince'
                && ($data['state'] ?? null) === 'Ouest'
                && ($data['zip'] ?? null) === 'HT6110'
                && ($data['country'] ?? null) === 'HT'
                && ($data['phone'] ?? null) === '+50937000000'
                && ($data['company'] ?? null) === 'West Indies Power';
        });

        $this->assertTrue($order->fresh()->isPaid());
    }

    public function test_guest_household_payment_surfaces_gateway_responsetext_on_rejection(): void
    {
        Http::fake([
            'usapayments.transactiongateway.com/*' => Http::response(
                'response=3&responsetext=AVS REJECTED&response_code=300'
            ),
        ]);

        $plan = Plan::create([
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

        $user = User::factory()->create(['email' => 'reject.ht@example.com']);
        $user->assignRole('customer');

        $token = str_repeat('b', 64);
        $order = HouseholdOrder::create([
            'reference' => 'HH-REJECT-1',
            'status' => HouseholdOrder::STATUS_AWAITING_PAYMENT,
            'payer_first_name' => 'Test',
            'payer_last_name' => 'Payer',
            'payer_email' => 'reject.ht@example.com',
            'account_user_id' => $user->id,
            'payment_method' => 'email_link',
            'payment_status' => 'unpaid',
            'payment_link_token' => $token,
            'payment_link_expires_at' => now()->addDay(),
            'subtotal' => 199.99,
            'tax_amount' => 20.00,
            'total_amount' => 219.99,
        ]);

        HouseholdOrderLine::create([
            'household_order_id' => $order->id,
            'sort_order' => 0,
            'plan_id' => $plan->id,
            'billing_interval' => 'yearly',
            'qty' => 1,
            'auto_renew' => false,
            'unit_price' => 199.99,
            'line_total' => 199.99,
            'covered_people' => [
                [
                    'first_name' => 'Test',
                    'last_name' => 'Payer',
                    'date_of_birth' => '1990-01-01',
                    'relationship' => 'primary',
                    'role' => 'primary',
                    'is_primary' => true,
                ],
            ],
        ]);

        $this->from(route('household.pay.show', ['token' => $token]))
            ->post(route('household.pay.submit', ['token' => $token]), [
                'payment_token' => 'tok_test_reject',
                'first_name' => 'Test',
                'last_name' => 'Payer',
                'email' => 'reject.ht@example.com',
                'phone' => '+50937000000',
                'country' => 'Haiti',
                'state' => 'Ouest',
                'street' => '1 Main',
                'city' => 'Port-au-Prince',
                'zip_code' => 'HT6110',
            ])
            ->assertRedirect(route('household.pay.show', ['token' => $token]))
            ->assertSessionHasErrors('payment');

        $errors = session('errors');
        $this->assertNotNull($errors);
        $this->assertStringContainsString('Transaction was rejected by gateway', $errors->first('payment'));
        $this->assertStringContainsString('AVS REJECTED', $errors->first('payment'));
        $this->assertFalse($order->fresh()->isPaid());
    }
}
