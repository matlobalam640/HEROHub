<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyEnrollmentProfile;
use App\Models\HouseholdOrder;
use App\Models\Membership;
use App\Models\MembershipCoverageProfile;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentDataInboxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_guest_cannot_open_enrollment_data_inbox(): void
    {
        $this->get(route('admin.enrollment-data.index'))
            ->assertRedirect();
    }

    public function test_customer_cannot_open_enrollment_data_inbox(): void
    {
        $customer = User::factory()->create();
        $customer->assignRole('customer');

        $this->actingAs($customer)
            ->get(route('admin.enrollment-data.index'))
            ->assertForbidden();
    }

    public function test_admin_can_open_enrollment_data_inbox_tabs(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->get(route('admin.enrollment-data.index'))
            ->assertOk()
            ->assertSee('Enrollment data', false)
            ->assertSee('Needs attention', false)
            ->assertSee('Walk-in', false)
            ->assertSee('Household', false)
            ->assertSee('Org leads', false)
            ->assertSee('Submitted forms', false);

        foreach (['walk_in', 'household', 'org', 'forms'] as $type) {
            $this->actingAs($admin)
                ->get(route('admin.enrollment-data.index', ['type' => $type]))
                ->assertOk()
                ->assertSee('Enrollment data', false);
        }
    }

    public function test_inbox_lists_household_and_org_lead_and_sidebar_link(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        HouseholdOrder::create([
            'reference' => 'HH-INBOXTEST01',
            'status' => HouseholdOrder::STATUS_AWAITING_PAYMENT,
            'payer_first_name' => 'Inbox',
            'payer_last_name' => 'Payer',
            'payer_email' => 'inbox.payer@example.test',
            'payment_method' => 'email_link',
            'payment_status' => 'unpaid',
            'subtotal' => 100,
            'tax_amount' => 10,
            'total_amount' => 110,
        ]);

        OrganizationEnrollmentRequest::query()->create([
            'reference' => 'ORG-INBOX-1',
            'company_name' => 'Inbox Org Co',
            'contact_name' => 'Org Contact',
            'contact_email' => 'org.inbox@example.test',
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'status' => OrganizationEnrollmentRequest::STATUS_SUBMITTED,
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            'payment_status' => 'unpaid',
            'authorized' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.enrollment-data.index', ['type' => 'household']))
            ->assertOk()
            ->assertSee('HH-INBOXTEST01', false)
            ->assertSee('Inbox Payer', false);

        $this->actingAs($admin)
            ->get(route('admin.enrollment-data.index', ['type' => 'org']))
            ->assertOk()
            ->assertSee('ORG-INBOX-1', false)
            ->assertSee('Inbox Org Co', false);

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('admin.enrollment-data.index'), false)
            ->assertSee('Enrollment data', false);
    }

    public function test_membership_show_includes_submitted_coverage_form(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create([
            'name' => 'Coverage Member',
            'email' => 'coverage.member@example.test',
        ]);
        $customer->assignRole('customer');

        $plan = Plan::create([
            'code' => 'COV-01',
            'name' => 'Coverage Plan',
            'category' => 'retail',
            'billing_interval' => 'yearly',
            'price' => 199,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);

        $membership = Membership::query()->create([
            'plan_id' => $plan->id,
            'account_user_id' => $customer->id,
            'membership_number' => 'HERO-COV-1',
            'status' => 'active',
            'enrollment_submitted_at' => now(),
            'paid_at' => now(),
        ]);

        MembershipCoverageProfile::query()->create([
            'membership_id' => $membership->id,
            'emergency_contact_first_name' => 'Sam',
            'emergency_contact_last_name' => 'Contact',
            'emergency_contact_phone' => '555-0100',
            'blood_type' => 'O+',
            'allergies' => 'Peanuts',
            'terms_accepted_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('portal.membership.show', $membership))
            ->assertOk()
            ->assertSee('Submitted coverage form', false)
            ->assertSee('Sam Contact', false)
            ->assertSee('Peanuts', false)
            ->assertSee('id="enrollment-form"', false);

        $this->actingAs($admin)
            ->get(route('admin.enrollment-data.index', ['type' => 'forms']))
            ->assertOk()
            ->assertSee('HERO-COV-1', false)
            ->assertSee('Coverage Member', false);
    }

    public function test_company_show_includes_submitted_enrollment_form(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $company = Company::create([
            'name' => 'Enrollment Form Co',
            'billing_email' => 'hr@enrollform.example.test',
        ]);

        CompanyEnrollmentProfile::query()->create([
            'company_id' => $company->id,
            'business_name' => 'Enrollment Form Co',
            'enrollment_kind' => 'corporate',
            'contact_first_name' => 'Pat',
            'contact_last_name' => 'HR',
            'contact_phone' => '555-7000',
            'workplace_enrollments' => [[
                'first_name' => 'Alex',
                'last_name' => 'Worker',
                'plan_id' => 1,
                'date_of_birth' => '1990-01-15',
            ]],
            'terms_accepted_at' => now(),
            'submitted_at' => now(),
        ]);

        $this->actingAs($admin)
            ->get(route('admin.companies.show', $company))
            ->assertOk()
            ->assertSee('Enrollment form', false)
            ->assertSee('Submitted enrollment form', false)
            ->assertSee('Pat HR', false)
            ->assertSee('Alex Worker', false)
            ->assertSee('id="enrollment-form"', false);

        $this->actingAs($admin)
            ->get(route('admin.enrollment-data.index', ['type' => 'forms']))
            ->assertOk()
            ->assertSee('Enrollment Form Co', false)
            ->assertSee('Pat HR', false);
    }
}
