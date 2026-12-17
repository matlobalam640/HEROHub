<?php

namespace Tests\Feature;

use App\Mail\Membership\MemberNoticeMail;
use App\Models\Company;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipEnrollmentInvitation;
use App\Models\Plan;
use App\Models\User;
use App\Services\BusinessEnrollmentService;
use App\Services\CompanyPlanSeatService;
use App\Services\EmployeeEnrollmentInvitationService;
use App\Services\MembershipLifecycleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EmployeeEnrollmentInvitationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Mail::fake();
    }

    private function businessPlan(): Plan
    {
        return Plan::create([
            'code' => 'HB-ENR-01',
            'name' => 'Workplace Coverage',
            'category' => 'business',
            'tier' => 'workplace',
            'billing_interval' => 'yearly',
            'price' => 32,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);
    }

    /**
     * @return array{0: User, 1: Company, 2: Plan}
     */
    private function hrCompanyWithSeat(): array
    {
        $owner = User::factory()->create(['email' => 'hr.enroll@acme.test']);
        $owner->assignRole('business');

        $plan = $this->businessPlan();
        $company = Company::create([
            'name' => 'Enroll Co',
            'owner_user_id' => $owner->id,
            'billing_email' => 'hr.enroll@acme.test',
            'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);

        app(CompanyPlanSeatService::class)->grant($company, [
            ['plan_id' => (int) $plan->id, 'qty' => 2, 'billing_interval' => 'yearly'],
        ]);

        return [$owner, $company, $plan];
    }

    public function test_prepaid_employee_is_pending_enrollment_not_active(): void
    {
        [$owner, $company, $plan] = $this->hrCompanyWithSeat();

        $this->actingAs($owner)
            ->post(route('business.employees.drafts.store'), [
                'first_name' => 'Ada',
                'last_name' => 'Worker',
                'date_of_birth' => '1990-05-01',
                'email' => 'ada.worker@acme.test',
                'phone' => '555-0101',
                'plan_id' => $plan->id,
                'billing_interval' => 'yearly',
            ])
            ->assertRedirect(route('business.employees.index'))
            ->assertSessionHas('status');

        $membership = Membership::query()->where('company_id', $company->id)->first();
        $this->assertNotNull($membership);
        $this->assertSame(Membership::STATUS_PENDING_ENROLLMENT, $membership->status);
        $this->assertNotNull($membership->paid_at);
        $this->assertNull($membership->enrollment_submitted_at);
        $this->assertNull($membership->coverage_starts_on);
    }

    public function test_hr_can_send_private_enrollment_link_and_employee_can_submit(): void
    {
        [$owner, $company, $plan] = $this->hrCompanyWithSeat();

        $this->actingAs($owner)->post(route('business.employees.drafts.store'), [
            'first_name' => 'Bea',
            'last_name' => 'Worker',
            'date_of_birth' => '1991-06-02',
            'email' => 'bea.worker@acme.test',
            'phone' => '555-0102',
            'plan_id' => $plan->id,
            'billing_interval' => 'yearly',
        ])->assertRedirect();

        $membership = Membership::query()->where('company_id', $company->id)->firstOrFail();

        $this->actingAs($owner)
            ->post(route('business.employees.send-enrollment', $membership))
            ->assertRedirect()
            ->assertSessionHas('status');

        Mail::assertQueued(MemberNoticeMail::class);

        $invitation = MembershipEnrollmentInvitation::query()
            ->where('membership_id', $membership->id)
            ->whereNull('revoked_at')
            ->first();
        $this->assertNotNull($invitation);
        $this->assertTrue($invitation->isOpen());

        $this->get(route('employee.enrollment.show', ['token' => $invitation->token]))
            ->assertOk()
            ->assertSee('Employee enrollment', false)
            ->assertSee($company->name, false)
            ->assertDontSee('Open membership portal', false)
            ->assertDontSee(route('business.billing.edit'), false);

        $this->put(route('employee.enrollment.update', ['token' => $invitation->token]), [
            'first_name' => 'Bea',
            'last_name' => 'Worker',
            'date_of_birth' => '1991-06-02',
            'gender' => 'female',
            'phone' => '555-0102',
            'email' => 'bea.worker@acme.test',
            'id_number' => 'ID-BEA-1',
            'country' => 'Haiti',
            'city' => 'Port-au-Prince',
        ])->assertRedirect(route('employee.enrollment.success', ['token' => $invitation->token]));

        $membership->refresh();
        $this->assertNotNull($membership->enrollment_submitted_at);
        $this->assertSame(Membership::STATUS_PENDING_ACTIVATION, $membership->status);
        $this->assertNotNull($membership->activation_scheduled_at);

        $invitation->refresh();
        $this->assertNotNull($invitation->consumed_at);

        // Double submit does not reopen / reset wait clock.
        $firstSubmitted = $membership->enrollment_submitted_at->copy();
        $this->put(route('employee.enrollment.update', ['token' => $invitation->token]), [
            'first_name' => 'Bea',
            'last_name' => 'Worker',
            'date_of_birth' => '1991-06-02',
            'gender' => 'female',
            'phone' => '555-9999',
            'id_number' => 'ID-BEA-1',
            'country' => 'Haiti',
            'city' => 'Port-au-Prince',
        ])->assertRedirect();

        $membership->refresh();
        $this->assertTrue($membership->enrollment_submitted_at->equalTo($firstSubmitted));
        $this->assertSame('555-0102', Member::query()->where('membership_id', $membership->id)->first()->phone);

        $this->get(route('employee.enrollment.success', ['token' => $invitation->token]))
            ->assertOk()
            ->assertSee($membership->membership_number, false)
            ->assertSee('Enrollment confirmed', false);
    }

    public function test_expired_and_revoked_links_are_rejected(): void
    {
        [$owner, $company, $plan] = $this->hrCompanyWithSeat();

        $this->actingAs($owner)->post(route('business.employees.drafts.store'), [
            'first_name' => 'Cara',
            'last_name' => 'Worker',
            'phone' => '555-0103',
            'plan_id' => $plan->id,
            'billing_interval' => 'yearly',
        ])->assertRedirect();

        $membership = Membership::query()->where('company_id', $company->id)->firstOrFail();
        $service = app(EmployeeEnrollmentInvitationService::class);

        $first = $service->issue($membership, $owner);
        $second = $service->issue($membership, $owner);

        $first->refresh();
        $this->assertNotNull($first->revoked_at);
        $this->assertTrue($second->isOpen());

        $this->get(route('employee.enrollment.show', ['token' => $first->token]))
            ->assertOk()
            ->assertSee('Enrollment link unavailable', false);

        $second->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->get(route('employee.enrollment.show', ['token' => $second->token]))
            ->assertOk()
            ->assertSee('expired', false);
    }

    public function test_wrong_company_token_binding_does_not_expose_form(): void
    {
        [$owner, $company, $plan] = $this->hrCompanyWithSeat();

        $this->actingAs($owner)->post(route('business.employees.drafts.store'), [
            'first_name' => 'Dee',
            'last_name' => 'Worker',
            'phone' => '555-0104',
            'email' => 'dee@acme.test',
            'plan_id' => $plan->id,
            'billing_interval' => 'yearly',
        ])->assertRedirect();

        $membership = Membership::query()->where('company_id', $company->id)->firstOrFail();
        $invitation = app(EmployeeEnrollmentInvitationService::class)->issue($membership, $owner);

        // Tamper company binding on the invitation row.
        $other = Company::create([
            'name' => 'Other Co',
            'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);
        $invitation->forceFill(['company_id' => $other->id])->save();

        $this->get(route('employee.enrollment.show', ['token' => $invitation->token]))
            ->assertOk()
            ->assertSee('Enrollment link unavailable', false)
            ->assertDontSee('Dee', false);
    }
}
