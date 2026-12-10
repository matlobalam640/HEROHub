<?php

namespace Tests\Feature;

use App\Models\Member;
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
            ->assertSee(route('portal.membership.show', $membership), false);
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
}
