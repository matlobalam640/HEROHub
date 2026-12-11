<?php

namespace Tests\Feature;

use App\Models\HouseholdOrder;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AdminHouseholdEnrollmentTest extends TestCase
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
            'usa_payments.plan_ids.HR-03C' => ['yearly' => 'HR-03CY'],
            'usa_payments.plan_ids.HR-02C' => ['yearly' => 'HR-02CY', 'monthly' => 'HR-02CM'],
            'usa_payments.plan_ids.HR-02' => ['yearly' => 'HR-02Y', 'monthly' => 'HR-02M'],
        ]);
    }

    private function createFamilyPlan(): Plan
    {
        return Plan::create([
            'code' => 'HR-03C',
            'name' => 'VIP Family up to 4',
            'category' => 'retail',
            'retail_subgroup' => 'annual_family',
            'sort_order' => 1,
            'billing_interval' => 'yearly',
            'price' => 795.00,
            'currency' => 'USD',
            'active' => true,
            'included_members' => 4,
            'max_members' => 4,
        ]);
    }

    private function createIndividualPlan(): Plan
    {
        return Plan::create([
            'code' => 'HR-02C',
            'name' => 'VIP Individual',
            'category' => 'retail',
            'retail_subgroup' => 'annual_individual',
            'sort_order' => 2,
            'billing_interval' => 'yearly',
            'price' => 500.00,
            'currency' => 'USD',
            'active' => true,
            'included_members' => 1,
            'max_members' => 1,
        ]);
    }

    public function test_admin_can_open_household_builder(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->createFamilyPlan();

        $html = $this->actingAs($admin)
            ->get(route('admin.household-enrollment.index'))
            ->assertOk()
            ->assertSee('Household multi-membership', false)
            ->assertSee('Package lines', false)
            ->assertSee('Add plan line', false)
            ->getContent();

        $lineTotalPos = strpos($html, 'Line total:');
        $addPlanPos = strpos($html, 'Add plan line');
        $this->assertNotFalse($lineTotalPos);
        $this->assertNotFalse($addPlanPos);
        $this->assertGreaterThan($lineTotalPos, $addPlanPos, 'Add plan line should render below the last package line.');
    }

    public function test_manual_household_package_creates_memberships_for_payer(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $family = $this->createFamilyPlan();
        $individual = $this->createIndividualPlan();

        $payload = [
            'payer_first_name' => 'Natalie',
            'payer_last_name' => 'Handal',
            'payer_email' => 'natalie.handal@example.com',
            'payer_phone' => '555-0100',
            'payment_method' => 'manual',
            'lines' => [
                [
                    'plan_id' => $family->id,
                    'billing_interval' => 'yearly',
                    'auto_renew' => '1',
                    'covered_people' => [
                        [
                            'first_name' => 'Michel',
                            'last_name' => 'Handal',
                            'date_of_birth' => '1978-03-01',
                            'relationship' => 'primary',
                            'role' => 'primary',
                            'is_primary' => '1',
                        ],
                        [
                            'first_name' => 'Natalie',
                            'last_name' => 'Handal',
                            'date_of_birth' => '1980-05-01',
                            'relationship' => 'spouse',
                            'role' => 'spouse',
                        ],
                    ],
                ],
                [
                    'plan_id' => $individual->id,
                    'billing_interval' => 'yearly',
                    'auto_renew' => '1',
                    'covered_people' => [
                        [
                            'first_name' => 'Naomi',
                            'last_name' => 'Handal',
                            'date_of_birth' => '1995-01-01',
                            'relationship' => 'primary',
                            'role' => 'primary',
                            'is_primary' => '1',
                        ],
                    ],
                ],
                [
                    'plan_id' => $individual->id,
                    'billing_interval' => 'yearly',
                    'auto_renew' => '1',
                    'covered_people' => [
                        [
                            'first_name' => 'Raquel',
                            'last_name' => 'Handal',
                            'date_of_birth' => '1997-01-01',
                            'relationship' => 'primary',
                            'role' => 'primary',
                            'is_primary' => '1',
                        ],
                    ],
                ],
            ],
        ];

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.store'), $payload)
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHas('status');

        $order = HouseholdOrder::query()->where('payer_email', 'natalie.handal@example.com')->first();
        $this->assertNotNull($order);
        $this->assertTrue($order->isPaid());
        $this->assertSame(3, $order->lines()->count());

        $memberships = Membership::query()->where('household_order_id', $order->id)->get();
        $this->assertCount(3, $memberships);
        $this->assertTrue($memberships->every(fn (Membership $m) => (int) $m->account_user_id === (int) $order->account_user_id));
        $this->assertTrue($memberships->every(fn (Membership $m) => $m->status === Membership::STATUS_PENDING_ENROLLMENT));

        $familyMembership = $memberships->firstWhere('plan_id', $family->id);
        $this->assertNotNull($familyMembership);
        $this->assertSame(1, $familyMembership->dependents()->count());
        $this->assertSame('spouse', $familyMembership->dependents()->first()->relationship);
    }

    public function test_family_line_rejects_child_21_or_older(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $family = $this->createFamilyPlan();

        $this->actingAs($admin)
            ->from(route('admin.household-enrollment.index'))
            ->post(route('admin.household-enrollment.store'), [
                'payer_first_name' => 'Natalie',
                'payer_last_name' => 'Handal',
                'payer_email' => 'natalie.handal@example.com',
                'payment_method' => 'manual',
                'lines' => [
                    [
                        'plan_id' => $family->id,
                        'billing_interval' => 'yearly',
                        'auto_renew' => '1',
                        'covered_people' => [
                            [
                                'first_name' => 'Michel',
                                'last_name' => 'Handal',
                                'date_of_birth' => '1978-03-01',
                                'relationship' => 'primary',
                                'role' => 'primary',
                                'is_primary' => '1',
                            ],
                            [
                                'first_name' => 'Naomi',
                                'last_name' => 'Handal',
                                'date_of_birth' => '1995-01-01',
                                'relationship' => 'child',
                                'role' => 'child',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHasErrors();

        $this->assertSame(0, HouseholdOrder::query()->count());
        $this->assertSame(0, Membership::query()->count());
    }

    public function test_household_package_requires_date_of_birth_for_each_person(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $individual = $this->createIndividualPlan();

        $this->actingAs($admin)
            ->from(route('admin.household-enrollment.index'))
            ->post(route('admin.household-enrollment.store'), [
                'payer_first_name' => 'Natalie',
                'payer_last_name' => 'Handal',
                'payer_email' => 'natalie.handal@example.com',
                'payment_method' => 'manual',
                'lines' => [
                    [
                        'plan_id' => $individual->id,
                        'billing_interval' => 'yearly',
                        'auto_renew' => '1',
                        'covered_people' => [
                            [
                                'first_name' => 'Michel',
                                'last_name' => 'Handal',
                                'relationship' => 'primary',
                                'role' => 'primary',
                                'is_primary' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHasErrors(['lines.0.covered_people.0.date_of_birth']);

        $this->assertSame(0, HouseholdOrder::query()->count());
    }

    public function test_household_monthly_billing_uses_price_monthly_not_annual_price(): void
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
            'included_members' => 1,
            'max_members' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.store'), [
                'payer_first_name' => 'Month',
                'payer_last_name' => 'Household',
                'payer_email' => 'month.household@example.com',
                'payment_method' => 'manual',
                'lines' => [
                    [
                        'plan_id' => $plan->id,
                        'billing_interval' => 'monthly',
                        'auto_renew' => '1',
                        'covered_people' => [
                            [
                                'first_name' => 'Month',
                                'last_name' => 'Household',
                                'date_of_birth' => '1985-06-15',
                                'relationship' => 'primary',
                                'role' => 'primary',
                                'is_primary' => '1',
                            ],
                        ],
                    ],
                ],
            ])
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHas('status');

        $order = HouseholdOrder::query()->where('payer_email', 'month.household@example.com')->first();
        $this->assertNotNull($order);
        $this->assertEquals(27.00, (float) $order->subtotal);
        $this->assertEquals(2.70, (float) $order->tax_amount);
        $this->assertEquals(29.70, (float) $order->total_amount);

        $line = $order->lines()->first();
        $this->assertNotNull($line);
        $this->assertSame('monthly', $line->billing_interval);
        $this->assertEquals(27.00, (float) $line->unit_price);
        $this->assertEquals(27.00, (float) $line->line_total);
    }
}
