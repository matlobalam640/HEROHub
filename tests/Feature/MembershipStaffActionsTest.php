<?php

namespace Tests\Feature;

use App\Mail\Membership\UserMembershipEventMail;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipCoverageProfile;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MembershipStaffActionsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Mail::fake();
    }

    public function test_staff_can_see_enrollment_form_status_on_directory_and_membership(): void
    {
        $admin = $this->admin();
        [$customer, $membership] = $this->membership($admin, submitted: false);

        $this->actingAs($admin)
            ->get(route('portal.coming-soon', ['page' => 'memberships']))
            ->assertOk()
            ->assertSee('Enrollment form', false)
            ->assertSee('Not started', false);

        MembershipCoverageProfile::query()->create([
            'membership_id' => $membership->id,
            'occupation' => 'Nurse',
        ]);

        $this->actingAs($admin)
            ->get(route('portal.membership.show', $membership))
            ->assertOk()
            ->assertSee('Enrollment form', false)
            ->assertSee('Draft', false);

        $membership->forceFill(['enrollment_submitted_at' => now()])->save();

        $this->actingAs($admin)
            ->get(route('portal.customers.show', $customer))
            ->assertOk()
            ->assertSee('Submitted', false);
    }

    public function test_staff_can_resend_activation_email_for_an_active_membership(): void
    {
        $admin = $this->admin();
        [, $membership] = $this->membership($admin, submitted: true, status: Membership::STATUS_ACTIVE);
        $membership->forceFill(['activation_email_sent_at' => now()->subDay()])->save();

        $this->actingAs($admin)
            ->get(route('portal.membership.show', $membership))
            ->assertOk()
            ->assertSee('Send activation email', false);

        $this->actingAs($admin)
            ->post(route('portal.membership.resend-activation', $membership))
            ->assertRedirect()
            ->assertSessionHas('status');

        Mail::assertQueued(UserMembershipEventMail::class, function (UserMembershipEventMail $mail) {
            return $mail->subjectLine === 'Your HERO Client Rescue Membership Is Now ACTIVE!';
        });
        $this->assertNotNull($membership->fresh()->activation_email_sent_at);
    }

    public function test_staff_cannot_resend_activation_email_before_membership_is_active(): void
    {
        $admin = $this->admin();
        [, $membership] = $this->membership($admin, submitted: false, status: Membership::STATUS_PENDING_ENROLLMENT);

        $this->actingAs($admin)
            ->post(route('portal.membership.resend-activation', $membership))
            ->assertStatus(422);

        Mail::assertNothingQueued();
    }

    public function test_staff_cancel_subscription_stops_auto_renew_and_gateway_subscription(): void
    {
        config([
            'usa_payments.security_key' => 'test-security-key',
            'usa_payments.transact_url' => 'https://payments.test/transact',
        ]);
        Http::fake([
            'https://payments.test/transact' => Http::response('response=1&responsetext=SUCCESS', 200),
        ]);

        $admin = $this->admin();
        [, $membership] = $this->membership($admin, submitted: true, status: Membership::STATUS_ACTIVE);
        $membership->forceFill([
            'auto_renew' => true,
            'billing_subscription_id' => 'sub_123',
            'coverage_ends_on' => now()->addMonths(6)->toDateString(),
        ])->save();

        $this->actingAs($admin)
            ->get(route('portal.membership.show', $membership))
            ->assertOk()
            ->assertSee('Cancel subscription', false);

        $this->actingAs($admin)
            ->post(route('portal.membership.cancel-subscription', $membership))
            ->assertRedirect()
            ->assertSessionHas('status');

        Http::assertSent(function ($request) {
            return $request['recurring'] === 'delete_subscription'
                && $request['subscription_id'] === 'sub_123';
        });

        $membership->refresh();
        $this->assertFalse($membership->auto_renew);
        $this->assertSame(Membership::STATUS_ACTIVE, $membership->status);
    }

    public function test_failed_gateway_cancel_leaves_subscription_unchanged(): void
    {
        config([
            'usa_payments.security_key' => 'test-security-key',
            'usa_payments.transact_url' => 'https://payments.test/transact',
        ]);
        Http::fake([
            'https://payments.test/transact' => Http::response('response=3&responsetext=FAILED', 200),
        ]);

        $admin = $this->admin();
        [, $membership] = $this->membership($admin, submitted: true, status: Membership::STATUS_ACTIVE);
        $membership->forceFill([
            'auto_renew' => true,
            'billing_subscription_id' => 'sub_fail',
        ])->save();

        $this->actingAs($admin)
            ->from(route('portal.membership.show', $membership))
            ->post(route('portal.membership.cancel-subscription', $membership))
            ->assertRedirect(route('portal.membership.show', $membership))
            ->assertSessionHasErrors('subscription');

        $this->assertTrue($membership->fresh()->auto_renew);
    }

    public function test_customer_can_cancel_their_subscription(): void
    {
        $admin = $this->admin();
        [$customer, $membership] = $this->membership($admin, submitted: true, status: Membership::STATUS_ACTIVE);
        $membership->forceFill(['auto_renew' => true])->save();

        $this->actingAs($customer)
            ->get(route('customer.membership', ['membership' => $membership->id]))
            ->assertOk()
            ->assertSee('Cancel subscription', false);

        $this->actingAs($customer)
            ->post(route('customer.membership.cancel-subscription'), ['membership' => $membership->id])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertFalse($membership->fresh()->auto_renew);
        $this->assertSame(Membership::STATUS_ACTIVE, $membership->fresh()->status);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    /**
     * @return array{0: User, 1: Membership}
     */
    private function membership(User $admin, bool $submitted, string $status = Membership::STATUS_PENDING_ENROLLMENT): array
    {
        $customer = User::factory()->create(['email' => 'member.'.uniqid().'@example.test']);
        $customer->assignRole('customer');

        $plan = Plan::query()->create([
            'code' => 'STAFF-'.uniqid(),
            'name' => 'Staff action plan',
            'category' => 'retail',
            'retail_subgroup' => 'annual_individual',
            'sort_order' => 1,
            'billing_interval' => 'yearly',
            'price' => 199,
            'currency' => 'USD',
            'active' => true,
        ]);

        $membership = Membership::query()->create([
            'plan_id' => $plan->id,
            'account_user_id' => $customer->id,
            'membership_number' => 'HERO-STAFF-'.strtoupper(substr(uniqid(), -6)),
            'status' => $status,
            'auto_renew' => true,
            'paid_at' => now(),
            'enrollment_submitted_at' => $submitted ? now() : null,
            'coverage_starts_on' => now()->toDateString(),
            'coverage_ends_on' => now()->addYear()->toDateString(),
        ]);

        Member::query()->create([
            'membership_id' => $membership->id,
            'is_primary' => true,
            'first_name' => 'Casey',
            'last_name' => 'Member',
            'email' => $customer->email,
            'qr_token' => 'qr-'.$membership->id,
        ]);

        return [$customer, $membership];
    }
}
