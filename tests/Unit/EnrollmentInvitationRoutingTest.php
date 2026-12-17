<?php

namespace Tests\Unit;

use App\Models\Company;
use App\Models\Membership;
use App\Models\MembershipCoverageProfile;
use App\Models\Plan;
use App\Services\MembershipLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EnrollmentInvitationRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_routing_matches_spec_v2_manager_executive_vs_workplace(): void
    {
        $manager = Plan::create([
            'code' => 'HB-03B',
            'name' => 'Manager Plan - Family',
            'category' => 'business',
            'tier' => 'manager',
            'active' => true,
            'billing_interval' => 'yearly',
            'price' => 100,
            'currency' => 'USD',
        ]);
        $executive = Plan::create([
            'code' => 'HC-04A',
            'name' => 'Executive Plan - Individual',
            'category' => 'corporate',
            'tier' => 'executive',
            'active' => true,
            'billing_interval' => 'yearly',
            'price' => 100,
            'currency' => 'USD',
        ]);
        $onsite = Plan::create([
            'code' => 'HB-01',
            'name' => 'Workplace Coverage - On-Site',
            'category' => 'business',
            'tier' => 'workplace',
            'active' => true,
            'billing_interval' => 'yearly',
            'price' => 32,
            'currency' => 'USD',
        ]);
        $mobile = Plan::create([
            'code' => 'HC-02',
            'name' => 'Workplace Coverage - Mobile',
            'category' => 'corporate',
            'tier' => 'workplace',
            'active' => true,
            'billing_interval' => 'yearly',
            'price' => 40,
            'currency' => 'USD',
        ]);

        $this->assertTrue($manager->requiresPrivateEnrollmentInvitation());
        $this->assertTrue($executive->requiresPrivateEnrollmentInvitation());
        $this->assertFalse($onsite->requiresPrivateEnrollmentInvitation());
        $this->assertTrue($onsite->isExcludedFromPrivateEnrollmentInvitation());
        $this->assertFalse($mobile->requiresPrivateEnrollmentInvitation());
        $this->assertTrue($mobile->isExcludedFromPrivateEnrollmentInvitation());
    }

    public function test_scheduled_start_is_latest_of_wait_contract_and_requested(): void
    {
        $plan = Plan::create([
            'code' => 'HB-03A',
            'name' => 'Manager Plan - Individual',
            'category' => 'business',
            'tier' => 'manager',
            'active' => true,
            'billing_interval' => 'yearly',
            'price' => 250,
            'currency' => 'USD',
            'coverage_days' => null,
        ]);

        $company = Company::create([
            'name' => 'Schedule Co',
            'activated_at' => now()->subDays(30),
        ]);

        $submittedAt = now()->subHours(24);
        $membership = Membership::query()->create([
            'plan_id' => $plan->id,
            'company_id' => $company->id,
            'membership_number' => 'HERO-SCHED-1',
            'status' => Membership::STATUS_PENDING_ACTIVATION,
            'enrollment_submitted_at' => $submittedAt,
            'paid_at' => $submittedAt->copy()->subDay(),
        ]);

        MembershipCoverageProfile::query()->create([
            'membership_id' => $membership->id,
            'preferred_coverage_start_date' => $submittedAt->copy()->addDays(10)->toDateString(),
        ]);

        $lifecycle = app(MembershipLifecycleService::class);
        $waitEnds = $lifecycle->waitingPeriodEndsAt($membership);
        $start = $lifecycle->resolveScheduledCoverageStart($membership);

        $this->assertNotNull($waitEnds);
        $this->assertTrue($start->greaterThan($waitEnds));
        $this->assertSame(
            $submittedAt->copy()->addDays(10)->toDateString(),
            $start->toDateString()
        );

        // Future contract start wins when later than wait and preferred.
        $company->forceFill(['activated_at' => $submittedAt->copy()->addDays(15)])->save();
        $membership->unsetRelation('company');
        $startWithContract = $lifecycle->resolveScheduledCoverageStart($membership->fresh(['company', 'coverageProfile']));
        $this->assertSame(
            $submittedAt->copy()->addDays(15)->toDateString(),
            $startWithContract->toDateString()
        );
    }
}
