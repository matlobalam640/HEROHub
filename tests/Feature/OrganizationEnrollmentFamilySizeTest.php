<?php

namespace Tests\Feature;

use App\Models\OrganizationEnrollmentRequest;
use App\Models\Plan;
use App\Models\User;
use App\Support\TcaTax;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationEnrollmentFamilySizeTest extends TestCase
{
    use RefreshDatabase;

    private function createFamilyPlan(array $overrides = []): Plan
    {
        $attrs = array_merge([
            'code' => 'HB-04B',
            'name' => 'Executive Plan - Family',
            'category' => 'business',
            'tier' => 'executive',
            'sort_order' => 60,
            'billing_interval' => 'yearly',
            'price' => 625.00,
            'price_monthly' => 65.00,
            'included_members' => 4,
            'max_members' => 6,
            'addon_price_yearly' => 122.00,
            'currency' => 'USD',
            'active' => true,
        ], $overrides);

        $code = (string) $attrs['code'];
        unset($attrs['code']);

        return Plan::updateOrCreate(['code' => $code], $attrs);
    }

    public function test_family_plan_unit_prices_for_sizes_4_5_6(): void
    {
        $plan = $this->createFamilyPlan();

        $this->assertTrue($plan->isOrganizationFamilyPlan());
        $this->assertSame([4], $plan->organizationFamilySizes());
        $this->assertEquals(625.00, $plan->unitPriceForFamilySize(4, 'yearly'));
        $this->assertEquals(747.00, $plan->unitPriceForFamilySize(5, 'yearly'));
        $this->assertEquals(869.00, $plan->unitPriceForFamilySize(6, 'yearly'));
        $this->assertEquals(65.00, $plan->unitPriceForFamilySize(4, 'monthly'));
        $this->assertEquals(75.17, $plan->unitPriceForFamilySize(5, 'monthly')); // 65 + round(122/12, 2)
        $this->assertEquals(85.34, $plan->unitPriceForFamilySize(6, 'monthly'));
    }

    public function test_manager_family_plan_still_offers_sizes_4_5_and_6(): void
    {
        $plan = $this->createFamilyPlan([
            'code' => 'HB-03B',
            'name' => 'Manager Plan - Family',
            'tier' => 'manager',
            'price' => 250.00,
            'price_monthly' => 26.00,
            'addon_price_yearly' => 32.50,
            'sort_order' => 40,
        ]);

        $this->assertTrue($plan->isOrganizationFamilyPlan());
        $this->assertSame([4, 5, 6], $plan->organizationFamilySizes());
        $this->assertEquals(250.00, $plan->unitPriceForFamilySize(4, 'yearly'));
        $this->assertEquals(282.50, $plan->unitPriceForFamilySize(5, 'yearly'));
        $this->assertEquals(315.00, $plan->unitPriceForFamilySize(6, 'yearly'));
    }

    public function test_admin_can_save_executive_family_cards_on_org_lead(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $plan = $this->createFamilyPlan(['name' => 'Executive Plan - Family up to 4']);
        $of5 = $this->createFamilyPlan([
            'code' => 'HB-04B-5',
            'name' => 'Executive Plan - Family of 5',
            'price' => 747.00,
            'price_monthly' => 75.17,
            'included_members' => 5,
            'max_members' => 5,
            'addon_price_yearly' => null,
            'sort_order' => 61,
        ]);
        $of6 = $this->createFamilyPlan([
            'code' => 'HB-04B-6',
            'name' => 'Executive Plan - Family of 6',
            'price' => 869.00,
            'price_monthly' => 85.34,
            'included_members' => 6,
            'max_members' => 6,
            'addon_price_yearly' => null,
            'sort_order' => 62,
        ]);
        $tax = TcaTax::split(625.00);

        $lead = OrganizationEnrollmentRequest::query()->create([
            'reference' => 'OER-FAMSIZE01',
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'status' => OrganizationEnrollmentRequest::STATUS_SUBMITTED,
            'company_name' => 'Family Size Co',
            'contact_name' => 'Alex Contact',
            'contact_email' => 'alex@familysize.test',
            'employee_count' => 10,
            'billing_cycle' => 'yearly',
            'plan_quantities' => [[
                'plan_id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'qty' => 1,
                'unit_price' => 625.00,
                'line_total' => 625.00,
            ]],
            'subtotal' => $tax['base'],
            'tax_amount' => $tax['tax'],
            'total_amount' => $tax['total'],
            'authorized' => true,
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            'payment_status' => 'awaiting_wire',
            'source' => 'website',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.organization-enrollment-requests.show', $lead))
            ->assertOk()
            ->assertSee('HB-04B-5', false)
            ->assertSee('HB-04B-6', false);

        $this->actingAs($admin)
            ->post(route('admin.organization-enrollment-requests.plans', $lead), [
                'billing_cycle' => 'yearly',
                'plan_quantities' => [
                    ['plan_id' => $plan->id, 'qty' => 2, 'family_size' => 4, 'billing_interval' => 'yearly', 'auto_renew' => '1'],
                    ['plan_id' => $of5->id, 'qty' => 1, 'billing_interval' => 'yearly', 'auto_renew' => '1'],
                    ['plan_id' => $of6->id, 'qty' => 3, 'billing_interval' => 'yearly', 'auto_renew' => '0'],
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $lead->refresh();
        $this->assertCount(3, $lead->plan_quantities);
        $this->assertSame(6, $lead->employee_count); // 2+1+3 packages
        $this->assertSame(4, (int) $lead->plan_quantities[0]['family_size']);
        $this->assertEquals(625.00, (float) $lead->plan_quantities[0]['unit_price']);
        $this->assertNull($lead->plan_quantities[1]['family_size']);
        $this->assertEquals(747.00, (float) $lead->plan_quantities[1]['unit_price']);
        $this->assertSame('HB-04B-5', $lead->plan_quantities[1]['code']);
        $this->assertNull($lead->plan_quantities[2]['family_size']);
        $this->assertEquals(869.00, (float) $lead->plan_quantities[2]['unit_price']);
        $this->assertSame('HB-04B-6', $lead->plan_quantities[2]['code']);

        $expectedSubtotal = round((625.00 * 2) + (747.00 * 1) + (869.00 * 3), 2);
        $expected = TcaTax::split($expectedSubtotal);
        $this->assertEquals($expected['base'], (float) $lead->subtotal);
        $this->assertEquals($expected['total'], (float) $lead->total_amount);
        $this->assertStringContainsString('Family of up to 4', (string) $lead->plan_quantities[0]['name']);
        $this->assertStringContainsString('Family of 5', (string) $lead->plan_quantities[1]['name']);
        $this->assertStringContainsString('Family of 6', (string) $lead->plan_quantities[2]['name']);
    }

    public function test_admin_cannot_save_family_of_5_on_executive_family_up_to_4(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $plan = $this->createFamilyPlan(['name' => 'Executive Plan - Family up to 4']);
        $tax = TcaTax::split(625.00);

        $lead = OrganizationEnrollmentRequest::query()->create([
            'reference' => 'OER-FAMSIZE02',
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'status' => OrganizationEnrollmentRequest::STATUS_SUBMITTED,
            'company_name' => 'Family Size Reject Co',
            'contact_name' => 'Alex Contact',
            'contact_email' => 'alex@familysizereject.test',
            'employee_count' => 10,
            'billing_cycle' => 'yearly',
            'plan_quantities' => [[
                'plan_id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'qty' => 1,
                'unit_price' => 625.00,
                'line_total' => 625.00,
            ]],
            'subtotal' => $tax['base'],
            'tax_amount' => $tax['tax'],
            'total_amount' => $tax['total'],
            'authorized' => true,
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            'payment_status' => 'awaiting_wire',
            'source' => 'website',
        ]);

        $this->actingAs($admin)
            ->from(route('admin.organization-enrollment-requests.show', $lead))
            ->post(route('admin.organization-enrollment-requests.plans', $lead), [
                'billing_cycle' => 'yearly',
                'plan_quantities' => [
                    ['plan_id' => $plan->id, 'qty' => 1, 'family_size' => 5, 'billing_interval' => 'yearly', 'auto_renew' => '1'],
                ],
            ])
            ->assertRedirect(route('admin.organization-enrollment-requests.show', $lead))
            ->assertSessionHasErrors('plan_quantities.0.family_size');

        $lead->refresh();
        $this->assertSame($plan->id, (int) $lead->plan_quantities[0]['plan_id']);
        $this->assertArrayNotHasKey('family_size', $lead->plan_quantities[0]);
    }

    public function test_public_enrollment_page_exposes_family_size_options(): void
    {
        $this->createFamilyPlan([
            'code' => 'HB-03B',
            'name' => 'Manager Plan - Family',
            'tier' => 'manager',
            'price' => 250.00,
            'price_monthly' => 26.00,
            'addon_price_yearly' => 32.50,
            'sort_order' => 40,
        ]);
        $this->createFamilyPlan();
        $this->createFamilyPlan([
            'code' => 'HB-04B-5',
            'name' => 'Executive Plan - Family of 5',
            'price' => 747.00,
            'price_monthly' => 75.17,
            'included_members' => 5,
            'max_members' => 5,
            'addon_price_yearly' => null,
            'sort_order' => 61,
        ]);
        $this->createFamilyPlan([
            'code' => 'HB-04B-6',
            'name' => 'Executive Plan - Family of 6',
            'price' => 869.00,
            'price_monthly' => 85.34,
            'included_members' => 6,
            'max_members' => 6,
            'addon_price_yearly' => null,
            'sort_order' => 62,
        ]);

        $html = $this->get(route('public.organization-enrollment.create'))
            ->assertOk()
            ->assertSee('Select Coverage Plans', false)
            ->assertSee('HB-04B', false)
            ->assertSee('HB-04B-5', false)
            ->assertSee('HB-04B-6', false)
            ->assertSee('Executive Plan - Family of 5', false)
            ->assertSee('Executive Plan - Family of 6', false)
            ->getContent();

        $plans = $this->embeddedPlans($html, 'sbPlans');
        $upTo4 = collect($plans)->firstWhere('code', 'HB-04B');
        $manager = collect($plans)->firstWhere('code', 'HB-03B');
        $of5 = collect($plans)->firstWhere('code', 'HB-04B-5');

        $this->assertNotNull($upTo4);
        $this->assertTrue($upTo4['is_family']);
        $this->assertSame([4], collect($upTo4['family_options'])->pluck('size')->all());
        $this->assertSame(['Family of up to 4'], collect($upTo4['family_options'])->pluck('label')->all());

        $this->assertNotNull($manager);
        $this->assertSame([4, 5, 6], collect($manager['family_options'])->pluck('size')->all());

        $this->assertNotNull($of5);
        $this->assertFalse($of5['is_family']);
        $this->assertSame([], $of5['family_options']);
    }

    public function test_public_enrollment_accepts_executive_family_cards(): void
    {
        $plan = $this->createFamilyPlan(['name' => 'Executive Plan - Family up to 4']);
        $of6 = $this->createFamilyPlan([
            'code' => 'HB-04B-6',
            'name' => 'Executive Plan - Family of 6',
            'price' => 869.00,
            'price_monthly' => 85.34,
            'included_members' => 6,
            'max_members' => 6,
            'addon_price_yearly' => null,
            'sort_order' => 62,
        ]);

        $response = $this->post(route('public.organization-enrollment.store'), [
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'company_name' => 'Public Family Co',
            'industry' => 'Technology',
            'contact_name' => 'Sam Lead',
            'contact_email' => 'sam@publicfamily.test',
            'contact_phone' => '555-0199',
            'address' => '1 Main St',
            'employee_count' => 50,
            'billing_cycle' => 'yearly',
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            'authorized' => '1',
            'plan_quantities' => [
                ['plan_id' => $plan->id, 'qty' => 2, 'family_size' => 4],
                ['plan_id' => $of6->id, 'qty' => 1],
            ],
        ]);

        $lead = OrganizationEnrollmentRequest::query()->where('company_name', 'Public Family Co')->first();
        $this->assertNotNull($lead);
        $response->assertRedirect(route('public.organization-enrollment.inquiry-thanks', ['reference' => $lead->reference]));

        $this->assertCount(2, $lead->plan_quantities);
        $this->assertSame(50, $lead->employee_count); // company size from the form
        $this->assertSame(3, (int) collect($lead->plan_quantities)->sum('qty'));
        $this->assertSame(4, (int) $lead->plan_quantities[0]['family_size']);
        $this->assertSame('HB-04B-6', $lead->plan_quantities[1]['code']);
        $this->assertNull($lead->plan_quantities[1]['family_size']);
        $expectedSubtotal = round((625.00 * 2) + (869.00 * 1), 2);
        $this->assertEquals($expectedSubtotal, (float) $lead->subtotal);
    }

    public function test_public_enrollment_rejects_family_of_6_on_executive_family_up_to_4(): void
    {
        $plan = $this->createFamilyPlan(['name' => 'Executive Plan - Family up to 4']);

        $this->from(route('public.organization-enrollment.create'))
            ->post(route('public.organization-enrollment.store'), [
                'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
                'company_name' => 'Public Family Reject Co',
                'industry' => 'Technology',
                'contact_name' => 'Sam Lead',
                'contact_email' => 'sam@publicfamilyreject.test',
                'contact_phone' => '555-0199',
                'address' => '1 Main St',
                'employee_count' => 50,
                'billing_cycle' => 'yearly',
                'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
                'authorized' => '1',
                'plan_quantities' => [
                    ['plan_id' => $plan->id, 'qty' => 1, 'family_size' => 6],
                ],
            ])
            ->assertRedirect(route('public.organization-enrollment.create'))
            ->assertSessionHasErrors('plan_quantities.0.family_size');

        $this->assertNull(OrganizationEnrollmentRequest::query()->where('company_name', 'Public Family Reject Co')->first());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function embeddedPlans(string $html, string $key): array
    {
        $nextKey = $key === 'sbPlans' ? 'corpPlans' : 'taxRate';
        $this->assertSame(1, preg_match(
            '/'.preg_quote($key, '/').':\s*JSON\.parse\(\'(.*?)\'\)\s*,\s*'.preg_quote($nextKey, '/').':/s',
            $html,
            $matches
        ));

        $json = json_decode('"'.$matches[1].'"');
        $this->assertIsString($json);

        $plans = json_decode($json, true);
        $this->assertIsArray($plans);

        return $plans;
    }
}
