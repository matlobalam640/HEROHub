<?php

namespace Tests\Feature;

use App\Models\HouseholdOrder;
use App\Models\HouseholdOrderLine;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffMembershipPlanChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_admin_sees_plan_change_only_before_membership_is_active(): void
    {
        $admin = $this->staff('admin');
        [$customer, $membership, $current, $next] = $this->retailMembership(Membership::STATUS_PENDING_ENROLLMENT);

        $this->actingAs($admin)
            ->get(route('portal.customers.show', $customer))
            ->assertOk()
            ->assertSee('Change plan', false)
            ->assertSee('Update plan', false)
            ->assertSee($next->portalSelectLabel(true), false)
            ->assertSee(route('portal.membership.update-plan', $membership), false)
            ->assertSee('Add membership', false);

        $this->actingAs($admin)
            ->get(route('portal.membership.show', $membership))
            ->assertOk()
            ->assertSee('Change plan', false)
            ->assertSee($current->name, false)
            ->assertSee($next->portalSelectLabel(true), false);
    }

    public function test_active_membership_plan_is_locked_until_cancelled(): void
    {
        $admin = $this->staff('admin');
        [$customer, $membership, $current, $next] = $this->retailMembership(Membership::STATUS_ACTIVE);

        $this->actingAs($admin)
            ->get(route('portal.customers.show', $customer))
            ->assertOk()
            ->assertDontSee('Update plan', false)
            ->assertSee('Cancel this membership first', false)
            ->assertSee('Cancel membership', false)
            ->assertSee(route('admin.enrollment.index', ['customer' => $customer->id]), false);

        $this->actingAs($admin)
            ->get(route('portal.membership.show', $membership))
            ->assertOk()
            ->assertDontSee('Update plan', false)
            ->assertSee('Cancel membership', false)
            ->assertSee('Add membership', false);

        $this->actingAs($admin)
            ->from(route('portal.customers.show', $customer))
            ->post(route('portal.membership.update-plan', $membership), [
                'plan_id' => $next->id,
                'return_to' => 'customer',
            ])
            ->assertRedirect(route('portal.customers.show', $customer))
            ->assertSessionHasErrors('plan_id');

        $this->assertSame($current->id, $membership->fresh()->plan_id);

        $this->actingAs($admin)
            ->from(route('portal.customers.show', $customer))
            ->post(route('portal.membership.cancel', $membership), [
                'return_to' => 'customer',
            ])
            ->assertRedirect(route('portal.customers.show', $customer))
            ->assertSessionHas('status');

        $membership->refresh();
        $this->assertSame(Membership::STATUS_CANCELLED, $membership->status);
        $this->assertFalse($membership->auto_renew);
        $this->assertFalse($membership->isBenefitEligible());

        $this->actingAs($admin)
            ->get(route('admin.enrollment.index', ['customer' => $customer->id]))
            ->assertOk()
            ->assertSee($customer->email, false)
            ->assertSee('Adding a membership for this existing customer', false);

        $this->actingAs($admin)
            ->post(route('admin.enrollment.store'), [
                'plan_id' => $next->id,
                'interval' => 'monthly',
                'payment_method' => 'manual',
                'first_name' => 'Plan',
                'last_name' => 'Member',
                'email' => $customer->email,
            ])
            ->assertRedirect(route('admin.enrollment.index'))
            ->assertSessionHas('status');

        $this->assertSame(2, Membership::query()->where('account_user_id', $customer->id)->count());
        $this->assertTrue(
            Membership::query()
                ->where('account_user_id', $customer->id)
                ->where('plan_id', $next->id)
                ->where('id', '!=', $membership->id)
                ->exists()
        );
    }

    public function test_admin_can_update_retail_membership_plan_from_customer_page(): void
    {
        $admin = $this->staff('admin');
        [$customer, $membership, $current, $next] = $this->retailMembership(Membership::STATUS_PENDING_ENROLLMENT);
        $membership->forceFill([
            'payment_billing_interval' => 'yearly',
            'billing_subscription_id' => 'sub_keep',
        ])->save();

        $this->actingAs($admin)
            ->from(route('portal.customers.show', $customer))
            ->post(route('portal.membership.update-plan', $membership), [
                'plan_id' => $next->id,
                'return_to' => 'customer',
            ])
            ->assertRedirect(route('portal.customers.show', $customer))
            ->assertSessionHas('status');

        $membership->refresh();
        $this->assertSame($next->id, $membership->plan_id);
        $this->assertSame('monthly', $membership->payment_billing_interval);
        $this->assertSame('sub_keep', $membership->billing_subscription_id);
        $this->assertNotSame($current->id, $membership->plan_id);
    }

    public function test_dispatch_can_update_plan_and_matching_household_line(): void
    {
        $dispatch = $this->staff('dispatch');
        [$customer, $membership, $current, $next] = $this->retailMembership(Membership::STATUS_PENDING_ENROLLMENT);

        $order = HouseholdOrder::query()->create([
            'reference' => 'HH-PLAN-1',
            'status' => HouseholdOrder::STATUS_PAID,
            'payer_first_name' => 'Plan',
            'payer_last_name' => 'Payer',
            'payer_email' => $customer->email,
            'account_user_id' => $customer->id,
            'payment_method' => 'manual',
            'payment_status' => 'paid',
            'subtotal' => 500,
            'tax_amount' => 0,
            'total_amount' => 500,
            'paid_at' => now(),
            'created_by' => $dispatch->id,
        ]);
        $membership->forceFill(['household_order_id' => $order->id])->save();
        $line = HouseholdOrderLine::query()->create([
            'household_order_id' => $order->id,
            'sort_order' => 1,
            'plan_id' => $current->id,
            'billing_interval' => 'yearly',
            'qty' => 1,
            'unit_price' => 500,
            'line_total' => 500,
            'membership_id' => $membership->id,
        ]);

        $this->actingAs($dispatch)
            ->post(route('portal.membership.update-plan', $membership), [
                'plan_id' => $next->id,
                'return_to' => 'membership',
            ])
            ->assertRedirect(route('portal.membership.show', $membership))
            ->assertSessionHas('status');

        $this->assertSame($next->id, $membership->fresh()->plan_id);
        $this->assertSame($next->id, $line->fresh()->plan_id);
        $this->assertSame('monthly', $line->fresh()->billing_interval);
    }

    public function test_customer_cannot_update_plan_from_staff_route(): void
    {
        [$customer, $membership, $current, $next] = $this->retailMembership();

        $this->actingAs($customer)
            ->post(route('portal.membership.update-plan', $membership), [
                'plan_id' => $next->id,
            ])
            ->assertForbidden();

        $this->assertSame($current->id, $membership->fresh()->plan_id);
    }

    public function test_retail_membership_rejects_business_plan(): void
    {
        $admin = $this->staff('admin');
        [, $membership, $current] = $this->retailMembership(Membership::STATUS_PENDING_ENROLLMENT);
        $business = Plan::query()->create([
            'code' => 'HB-STAFF',
            'name' => 'Workplace plan',
            'category' => 'business',
            'billing_interval' => 'yearly',
            'price' => 36,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->from(route('portal.membership.show', $membership))
            ->post(route('portal.membership.update-plan', $membership), [
                'plan_id' => $business->id,
                'return_to' => 'membership',
            ])
            ->assertRedirect(route('portal.membership.show', $membership))
            ->assertSessionHasErrors('plan_id');

        $this->assertSame($current->id, $membership->fresh()->plan_id);
    }

    public function test_business_membership_lists_business_plans_only(): void
    {
        $admin = $this->staff('admin');
        $businessPlan = Plan::query()->create([
            'code' => 'HB-CO-1',
            'name' => 'Company workplace',
            'category' => 'business',
            'billing_interval' => 'yearly',
            'price' => 36,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);
        $otherBusiness = Plan::query()->create([
            'code' => 'HB-CO-2',
            'name' => 'Company manager',
            'category' => 'business',
            'billing_interval' => 'yearly',
            'price' => 48,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 2,
        ]);
        $retail = Plan::query()->create([
            'code' => 'HR-CO-RETAIL',
            'name' => 'Retail should stay hidden',
            'category' => 'retail',
            'billing_interval' => 'yearly',
            'price' => 200,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);

        $membership = Membership::query()->create([
            'plan_id' => $businessPlan->id,
            'membership_number' => 'HERO-CO-PLAN',
            'status' => Membership::STATUS_PENDING_ENROLLMENT,
            'company_id' => null,
            'paid_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('portal.membership.show', $membership))
            ->assertOk()
            ->assertSee($otherBusiness->portalSelectLabel(true), false)
            ->assertDontSee($retail->portalSelectLabel(true), false);

        $this->actingAs($admin)
            ->post(route('portal.membership.update-plan', $membership), [
                'plan_id' => $otherBusiness->id,
            ])
            ->assertRedirect(route('portal.membership.show', $membership));

        $this->assertSame($otherBusiness->id, $membership->fresh()->plan_id);
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    /**
     * @return array{0: User, 1: Membership, 2: Plan, 3: Plan}
     */
    private function retailMembership(string $status = Membership::STATUS_ACTIVE): array
    {
        $customer = User::factory()->create(['email' => 'plan.'.uniqid().'@example.test']);
        $customer->assignRole('customer');

        $current = Plan::query()->create([
            'code' => 'HR-CUR-'.uniqid(),
            'name' => 'VIP – Individual (annual)',
            'category' => 'retail',
            'retail_subgroup' => 'annual_individual',
            'billing_interval' => 'yearly',
            'price' => 500,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);
        $next = Plan::query()->create([
            'code' => 'HR-NEXT-'.uniqid(),
            'name' => 'Local – Individual',
            'category' => 'retail',
            'retail_subgroup' => 'monthly_individual',
            'billing_interval' => 'monthly',
            'price' => 35,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 2,
        ]);

        $membership = Membership::query()->create([
            'plan_id' => $current->id,
            'account_user_id' => $customer->id,
            'membership_number' => 'HERO-PLAN-'.strtoupper(substr(uniqid(), -6)),
            'status' => $status,
            'auto_renew' => true,
            'paid_at' => now(),
            'payment_billing_interval' => 'yearly',
            'coverage_starts_on' => now()->toDateString(),
            'coverage_ends_on' => now()->addMonth()->toDateString(),
        ]);

        Member::query()->create([
            'membership_id' => $membership->id,
            'is_primary' => true,
            'first_name' => 'Plan',
            'last_name' => 'Member',
            'email' => $customer->email,
            'qr_token' => 'qr-plan-'.$membership->id,
        ]);

        return [$customer, $membership, $current, $next];
    }
}
