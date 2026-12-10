<?php

namespace Tests\Feature;

use App\Models\OrganizationEnrollmentRequest;
use App\Models\Plan;
use App\Models\User;
use App\Support\TcaTax;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationEnrollmentLeadPlansUiTest extends TestCase
{
    use RefreshDatabase;

    private function createBusinessPlan(array $overrides = []): Plan
    {
        return Plan::create(array_merge([
            'code' => 'HB-04A',
            'name' => 'Executive Coverage',
            'category' => 'business',
            'tier' => 'executive',
            'sort_order' => 40,
            'billing_interval' => 'yearly',
            'price' => 385.00,
            'price_monthly' => 40.00,
            'currency' => 'USD',
            'active' => true,
        ], $overrides));
    }

    public function test_lead_show_preloads_selected_plan_ids_in_editor(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $planA = $this->createBusinessPlan();
        $planB = $this->createBusinessPlan([
            'code' => 'HB-04B',
            'name' => 'C-Suite Coverage',
            'price' => 625.00,
            'sort_order' => 50,
        ]);

        $lines = [
            [
                'plan_id' => $planA->id,
                'code' => $planA->code,
                'name' => $planA->name,
                'qty' => 5,
                'unit_price' => 385.00,
                'line_total' => 1925.00,
            ],
            [
                'plan_id' => $planB->id,
                'code' => $planB->code,
                'name' => $planB->name,
                'qty' => 8,
                'unit_price' => 625.00,
                'line_total' => 5000.00,
            ],
        ];
        $tax = TcaTax::split(6925.00);

        $lead = OrganizationEnrollmentRequest::query()->create([
            'reference' => 'OER-PLANUI01',
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'status' => OrganizationEnrollmentRequest::STATUS_SUBMITTED,
            'company_name' => 'West Indies Power',
            'contact_name' => 'Arielle Mevs',
            'contact_email' => 'arielle@example.test',
            'employee_count' => 13,
            'billing_cycle' => 'yearly',
            'plan_quantities' => $lines,
            'subtotal' => $tax['base'],
            'tax_amount' => $tax['tax'],
            'total_amount' => $tax['total'],
            'authorized' => true,
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            'payment_status' => 'awaiting_wire',
            'source' => 'website',
        ]);

        $html = $this->actingAs($admin)
            ->get(route('admin.organization-enrollment-requests.show', $lead))
            ->assertOk()
            ->assertSee('HB-04A — Executive Coverage', false)
            ->assertSee('HB-04B — C-Suite Coverage', false)
            ->assertSee('value="'.$planA->id.'"', false)
            ->assertSee('value="'.$planB->id.'"', false)
            ->getContent();

        // Alpine rows payload must include the saved plan ids so the selects can bind.
        // Laravel @js encodes JSON with \u0022 quotes inside JSON.parse(...).
        $this->assertMatchesRegularExpression('/plan_id\\\u0022:'.$planA->id.'/', $html);
        $this->assertMatchesRegularExpression('/plan_id\\\u0022:'.$planB->id.'/', $html);
        $this->assertMatchesRegularExpression('/qty\\\u0022:5/', $html);
        $this->assertMatchesRegularExpression('/qty\\\u0022:8/', $html);
    }
}
