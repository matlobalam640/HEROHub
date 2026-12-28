<?php

namespace Tests\Feature;

use App\Models\OrganizationEnrollmentRequest;
use App\Models\Partner;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalOrganizationLeadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_portal_staff_can_open_the_organization_enrollment_form(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->get(route('admin.organization-enrollment-requests.create'))
            ->assertOk()
            ->assertSee('Enroll Your Business in HERO Coverage', false)
            ->assertSee(route('admin.organization-enrollment-requests.store'), false)
            ->assertSee('Creating this lead from the portal assigns you for commission.', false);
    }

    public function test_customer_cannot_open_the_portal_organization_form(): void
    {
        $customer = User::factory()->create();
        $customer->assignRole('customer');

        $this->actingAs($customer)
            ->get(route('admin.organization-enrollment-requests.create'))
            ->assertForbidden();
    }

    public function test_portal_lead_assigns_the_creating_user_for_commission(): void
    {
        $admin = User::factory()->create(['name' => 'Portal Creator']);
        $admin->assignRole('admin');
        $plan = $this->businessPlan();

        $response = $this->actingAs($admin)->post(route('admin.organization-enrollment-requests.store'), [
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'company_name' => 'Portal Lead Co',
            'industry' => 'Technology',
            'contact_name' => 'Pat Contact',
            'contact_email' => 'pat@portallead.test',
            'contact_phone' => '555-0144',
            'address' => '10 Portal Ave',
            'employee_count' => 40,
            'billing_cycle' => 'yearly',
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            'authorized' => '1',
            'plan_quantities' => [
                ['plan_id' => $plan->id, 'qty' => 2],
            ],
        ]);

        $lead = OrganizationEnrollmentRequest::query()->where('company_name', 'Portal Lead Co')->first();
        $this->assertNotNull($lead);
        $response->assertRedirect(route('admin.organization-enrollment-requests.show', $lead));

        $partner = Partner::query()->where('user_id', $admin->id)->first();
        $this->assertNotNull($partner);
        $this->assertSame($partner->id, $lead->fresh()->partner_id);
        $this->assertSame('portal', $lead->source);
        $this->assertSame($admin->id, $lead->assigned_by);

        $this->actingAs($admin)
            ->get(route('admin.organization-enrollment-requests.index'))
            ->assertOk()
            ->assertSee('Portal Lead Co', false)
            ->assertSee('Portal Creator', false);
    }

    public function test_lead_detail_lists_admin_users_for_salesperson_assignment(): void
    {
        $admin = User::factory()->create(['name' => 'Asha Admin', 'email' => 'asha.admin@example.test']);
        $admin->assignRole('admin');
        $otherAdmin = User::factory()->create(['name' => 'Ben Admin', 'email' => 'ben.admin@example.test']);
        $otherAdmin->assignRole('admin');
        $customer = User::factory()->create(['name' => 'Casey Customer', 'email' => 'casey.customer@example.test']);
        $customer->assignRole('customer');

        $lead = OrganizationEnrollmentRequest::query()->create([
            'reference' => 'OER-SALESUSER1',
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'status' => OrganizationEnrollmentRequest::STATUS_SUBMITTED,
            'company_name' => 'Sales List Co',
            'contact_name' => 'Lee Contact',
            'contact_email' => 'lee@saleslist.test',
            'contact_phone' => '555-0101',
            'address' => '1 List St',
            'employee_count' => 30,
            'billing_cycle' => 'yearly',
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            'payment_status' => 'awaiting_wire',
            'authorized' => true,
            'plan_quantities' => [],
        ]);

        $this->actingAs($admin)
            ->get(route('admin.organization-enrollment-requests.show', $lead))
            ->assertOk()
            ->assertSee('Asha Admin (asha.admin@example.test)', false)
            ->assertSee('Ben Admin (ben.admin@example.test)', false)
            ->assertDontSee('Casey Customer (casey.customer@example.test)', false);

        $this->actingAs($admin)
            ->post(route('admin.organization-enrollment-requests.assign-partner', $lead), [
                'salesperson_user_id' => $otherAdmin->id,
            ])
            ->assertRedirect();

        $partner = Partner::query()->where('user_id', $otherAdmin->id)->first();
        $this->assertNotNull($partner);
        $this->assertSame($partner->id, $lead->fresh()->partner_id);
    }

    private function businessPlan(): Plan
    {
        return Plan::query()->create([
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
        ]);
    }
}
