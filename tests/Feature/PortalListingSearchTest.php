<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Member;
use App\Models\Membership;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Partner;
use App\Models\PartnerSale;
use App\Models\Plan;
use App\Models\User;
use App\Services\BusinessEnrollmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PortalListingSearchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'business', 'partner', 'customer', 'dispatch'] as $role) {
            Role::findOrCreate($role, 'web');
        }
    }

    private function makePlan(string $code, string $name = 'Search Plan', string $category = 'retail'): Plan
    {
        return Plan::create([
            'code' => $code,
            'name' => $name,
            'category' => $category,
            'billing_interval' => 'yearly',
            'price' => 100,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);
    }

    public function test_membership_directory_search_filters_by_membership_number(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $plan = $this->makePlan('SEARCH-PLAN');

        $match = Membership::query()->create([
            'plan_id' => $plan->id,
            'membership_number' => 'HERO-FIND-ME',
            'status' => 'active',
        ]);
        Member::query()->create([
            'membership_id' => $match->id,
            'first_name' => 'Find',
            'last_name' => 'Me',
            'is_primary' => true,
            'qr_token' => 'qr-find-me',
        ]);

        Membership::query()->create([
            'plan_id' => $plan->id,
            'membership_number' => 'HERO-OTHER',
            'status' => 'active',
        ]);

        $this->actingAs($admin)
            ->get(route('portal.coming-soon', ['page' => 'memberships', 'q' => 'FIND-ME']))
            ->assertOk()
            ->assertSee('HERO-FIND-ME', false)
            ->assertDontSee('HERO-OTHER', false)
            ->assertSee('listing-search-q', false);
    }

    public function test_companies_index_search_filters_by_name(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Company::query()->create(['name' => 'Alpha Search Co']);
        Company::query()->create(['name' => 'Zeta Other Co']);

        $this->actingAs($admin)
            ->get(route('admin.companies.index', ['q' => 'Alpha']))
            ->assertOk()
            ->assertSee('Alpha Search Co', false)
            ->assertDontSee('Zeta Other Co', false);
    }

    public function test_business_employees_search_filters_by_member_name(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('business');

        $company = Company::query()->create([
            'name' => 'Search Biz',
            'owner_user_id' => $owner->id,
            'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);

        $plan = $this->makePlan('BIZ-PLAN', 'Biz Plan', 'business');

        $match = Membership::query()->create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'membership_number' => 'HERO-EMP-1',
            'status' => 'active',
        ]);
        Member::query()->create([
            'membership_id' => $match->id,
            'first_name' => 'Sonia',
            'last_name' => 'Rivera',
            'email' => 'sonia@example.test',
            'is_primary' => true,
            'qr_token' => 'qr-sonia',
        ]);

        $other = Membership::query()->create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'membership_number' => 'HERO-EMP-2',
            'status' => 'active',
        ]);
        Member::query()->create([
            'membership_id' => $other->id,
            'first_name' => 'Other',
            'last_name' => 'Person',
            'email' => 'other@example.test',
            'is_primary' => true,
            'qr_token' => 'qr-other',
        ]);

        $this->actingAs($owner)
            ->get(route('business.employees.index', ['q' => 'Sonia']))
            ->assertOk()
            ->assertSee('Sonia', false)
            ->assertSee('HERO-EMP-1', false)
            ->assertDontSee('HERO-EMP-2', false);
    }

    public function test_org_enrollment_leads_search_filters_by_company_name(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $match = OrganizationEnrollmentRequest::query()->create([
            'reference' => 'ORG-MATCH',
            'company_name' => 'Matchable Corp',
            'contact_name' => 'Alex Match',
            'contact_email' => 'alex@match.test',
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'status' => OrganizationEnrollmentRequest::STATUS_SUBMITTED,
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
        ]);

        OrganizationEnrollmentRequest::query()->create([
            'reference' => 'ORG-OTHER',
            'company_name' => 'Hidden LLC',
            'contact_name' => 'Pat Other',
            'contact_email' => 'pat@other.test',
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'status' => OrganizationEnrollmentRequest::STATUS_SUBMITTED,
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.organization-enrollment-requests.index', ['q' => 'Matchable']))
            ->assertOk()
            ->assertSee('Matchable Corp', false)
            ->assertSee('ORG-MATCH', false)
            ->assertDontSee('ORG-OTHER', false)
            ->assertSee(route('admin.organization-enrollment-requests.show', $match), false);
    }

    public function test_partner_sales_search_filters_by_member_name(): void
    {
        $user = User::factory()->create();
        $user->assignRole('partner');

        $partner = Partner::query()->create([
            'name' => 'Search Partner',
            'user_id' => $user->id,
            'commission_percent' => 10,
            'active' => true,
        ]);

        $plan = $this->makePlan('RETAIL-1', 'Retail Plan');

        $matchMembership = Membership::query()->create([
            'plan_id' => $plan->id,
            'membership_number' => 'HERO-SALE-1',
            'status' => 'active',
        ]);
        Member::query()->create([
            'membership_id' => $matchMembership->id,
            'first_name' => 'Sold',
            'last_name' => 'Member',
            'is_primary' => true,
            'qr_token' => 'qr-sold',
        ]);

        $otherMembership = Membership::query()->create([
            'plan_id' => $plan->id,
            'membership_number' => 'HERO-SALE-2',
            'status' => 'active',
        ]);
        Member::query()->create([
            'membership_id' => $otherMembership->id,
            'first_name' => 'Skip',
            'last_name' => 'This',
            'is_primary' => true,
            'qr_token' => 'qr-skip',
        ]);

        PartnerSale::query()->create([
            'partner_id' => $partner->id,
            'membership_id' => $matchMembership->id,
            'plan_id' => $plan->id,
            'sale_amount' => 100,
            'commission_percent' => 10,
            'commission_amount' => 10,
            'sold_at' => now(),
        ]);
        PartnerSale::query()->create([
            'partner_id' => $partner->id,
            'membership_id' => $otherMembership->id,
            'plan_id' => $plan->id,
            'sale_amount' => 200,
            'commission_percent' => 10,
            'commission_amount' => 20,
            'sold_at' => now(),
        ]);

        $this->actingAs($user)
            ->get(route('partner.sales.index', ['q' => 'Sold']))
            ->assertOk()
            ->assertSee('HERO-SALE-1', false)
            ->assertDontSee('HERO-SALE-2', false);
    }
}
