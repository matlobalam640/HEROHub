<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyEnrollmentProfile;
use App\Models\Membership;
use App\Models\MembershipCoverageProfile;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentDataOnDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_enrollment_data_is_not_a_sidebar_destination(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('admin/enrollment-data', false)
            ->assertSee('Walk-in member', false);
    }

    public function test_customer_detail_shows_enrollment_data_and_coverage_form(): void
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
            'payment_total_amount' => 219.00,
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
            ->get(route('portal.customers.show', ['user' => $customer, 'panel' => 'enrollment']))
            ->assertOk()
            ->assertSee('Enrollment data', false)
            ->assertSee('HERO-COV-1', false)
            ->assertSee('Coverage form', false)
            ->assertSee('Emergency contact', false)
            ->assertSee('Medical', false)
            ->assertSee('Documents &amp; agreement', false)
            ->assertSee('Sam Contact', false)
            ->assertSee('Peanuts', false)
            ->assertSee('O+', false)
            ->assertSee('id="enrollment-form-'.$membership->id.'"', false)
            ->assertSee('Walk-in / retail', false)
            ->assertSee('openPanel(\'enrollment\')', false)
            ->assertSee('Open membership', false)
            ->assertDontSee('Pending enrollment', false);

        $this->actingAs($admin)
            ->get(route('portal.membership.show', $membership))
            ->assertOk()
            ->assertSee('Submitted coverage form', false)
            ->assertSee('Sam Contact', false);
    }

    public function test_customer_enrollment_shows_pending_when_form_not_submitted(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create([
            'name' => 'Pending Member',
            'email' => 'pending.member@example.test',
        ]);
        $customer->assignRole('customer');

        $plan = Plan::create([
            'code' => 'PEND-01',
            'name' => 'Pending Plan',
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
            'membership_number' => 'HERO-PEND-1',
            'status' => Membership::STATUS_PENDING_ENROLLMENT,
            'enrollment_submitted_at' => null,
            'paid_at' => now(),
            'payment_total_amount' => 219.00,
        ]);

        MembershipCoverageProfile::query()->create([
            'membership_id' => $membership->id,
            'occupation' => 'Engineer',
            'blood_type' => 'A+',
        ]);

        $this->actingAs($admin)
            ->get(route('portal.customers.show', ['user' => $customer, 'panel' => 'enrollment']))
            ->assertOk()
            ->assertSee('Pending enrollment', false)
            ->assertSee('awaiting coverage submit', false)
            ->assertSee('Awaiting member to finish', false)
            ->assertSee('HERO-PEND-1', false)
            ->assertSee('Draft', false)
            ->assertSee('Engineer', false);
    }

    public function test_customer_enrollment_explains_active_without_coverage_form(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create([
            'name' => 'Legacy Active',
            'email' => 'legacy.active@example.test',
        ]);
        $customer->assignRole('customer');

        $plan = Plan::create([
            'code' => 'HR-01AC',
            'name' => 'VIP – Individual',
            'category' => 'retail',
            'billing_interval' => 'onetime',
            'price' => 99,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
            'coverage_days' => 10,
        ]);

        Membership::query()->create([
            'plan_id' => $plan->id,
            'account_user_id' => $customer->id,
            'membership_number' => 'HERO-LEGACY-1',
            'status' => Membership::STATUS_ACTIVE,
            'enrollment_submitted_at' => null,
            'paid_at' => null,
            'billing_provider' => 'usa_payments',
            'coverage_starts_on' => now()->subDays(20)->toDateString(),
            'coverage_ends_on' => now()->subDays(10)->toDateString(),
        ]);

        $this->actingAs($admin)
            ->get(route('portal.customers.show', ['user' => $customer, 'panel' => 'enrollment']))
            ->assertOk()
            ->assertSee('Active without a coverage form', false)
            ->assertSee('usa payments', false)
            ->assertSee('HERO-LEGACY-1', false)
            ->assertSee('Not started', false)
            ->assertDontSee('Pending enrollment', false);
    }

    public function test_customer_enrollment_explains_pending_activation_waiting_period(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $customer = User::factory()->create([
            'name' => 'Waiting Member',
            'email' => 'waiting.member@example.test',
        ]);
        $customer->assignRole('customer');

        $plan = Plan::create([
            'code' => 'WAIT-01',
            'name' => 'Waiting Plan',
            'category' => 'retail',
            'billing_interval' => 'yearly',
            'price' => 199,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);

        $submittedAt = now()->subHours(24);
        $waitEndsAt = $submittedAt->copy()->addHours(120);
        $membership = Membership::query()->create([
            'plan_id' => $plan->id,
            'account_user_id' => $customer->id,
            'membership_number' => 'HERO-WAIT-1',
            'status' => Membership::STATUS_PENDING_ACTIVATION,
            'enrollment_submitted_at' => $submittedAt,
            'activation_scheduled_at' => $waitEndsAt,
            'coverage_starts_on' => $waitEndsAt->toDateString(),
            'paid_at' => $submittedAt->copy()->subDay(),
            'payment_total_amount' => 219.00,
        ]);

        MembershipCoverageProfile::query()->create([
            'membership_id' => $membership->id,
            'preferred_coverage_start_date' => $submittedAt->toDateString(),
            'occupation' => 'Analyst',
            'blood_type' => 'B+',
            'terms_accepted_at' => $submittedAt,
        ]);

        $this->actingAs($admin)
            ->get(route('portal.customers.show', ['user' => $customer, 'panel' => 'enrollment']))
            ->assertOk()
            ->assertSee('Pending activation — waiting period in progress', false)
            ->assertSee('120-hour (5-day) waiting period', false)
            ->assertSee('awaiting activation', false)
            ->assertSee('Activates', false)
            ->assertSee('Form submitted', false)
            ->assertSee('120-hour wait ends', false)
            ->assertSee('Preferred start', false)
            ->assertSee('Coverage starts', false)
            ->assertSee('HERO-WAIT-1', false)
            ->assertDontSee('Pending enrollment', false);

        $this->actingAs($admin)
            ->get(route('portal.membership.show', $membership))
            ->assertOk()
            ->assertSee('Pending activation — waiting period in progress', false)
            ->assertSee('120-hour wait ends', false)
            ->assertSee($waitEndsAt->timezone(config('app.timezone'))->format('M j, Y'), false);
    }

    public function test_company_detail_shows_enrollment_data_tab_with_form_and_org_lead(): void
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

        OrganizationEnrollmentRequest::query()->create([
            'reference' => 'ORG-DET-1',
            'company_name' => 'Enrollment Form Co',
            'contact_name' => 'Lead Contact',
            'contact_email' => 'lead@enrollform.example.test',
            'segment' => OrganizationEnrollmentRequest::SEGMENT_CORPORATE,
            'status' => OrganizationEnrollmentRequest::STATUS_CONVERTED,
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            'payment_status' => 'paid',
            'authorized' => true,
            'converted_company_id' => $company->id,
            'total_amount' => 1200,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.companies.show', $company))
            ->assertOk()
            ->assertSee('Enrollment data', false)
            ->assertSee('HR enrollment form', false)
            ->assertSee('Org enrollment lead', false)
            ->assertSee('ORG-DET-1', false)
            ->assertSee('Pat HR', false)
            ->assertSee('Alex Worker', false)
            ->assertSee('id="enrollment-form"', false);
    }
}
