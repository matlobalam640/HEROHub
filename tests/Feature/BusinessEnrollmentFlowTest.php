<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyEmployeeDraft;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Services\BusinessEnrollmentService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class BusinessEnrollmentFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        config([
            'usa_payments.security_key' => 'test-security-key',
            'usa_payments.tokenization_key' => 'test-tokenization-key',
        ]);

        Mail::fake();
    }

    private function createBusinessPlan(array $overrides = []): Plan
    {
        return Plan::create(array_merge([
            'code' => 'HB-01',
            'name' => 'Workplace Coverage - On-Site',
            'category' => 'business',
            'tier' => 'workplace',
            'sort_order' => 10,
            'billing_interval' => 'yearly',
            'price' => 32.00,
            'price_monthly' => 3.33,
            'min_members' => 25,
            'max_members' => null,
            'currency' => 'USD',
            'active' => true,
        ], $overrides));
    }

    public function test_admin_can_enroll_business_and_invite_hr(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->post(route('admin.business-enrollment.store'), [
                'company_name' => 'Acme Rescue Co',
                'company_city' => 'Miami',
                'company_country' => 'USA',
                'hr_first_name' => 'Pat',
                'hr_last_name' => 'Owner',
                'hr_email' => 'hr.owner@acme.test',
            ])
            ->assertRedirect(route('admin.business-enrollment.index'))
            ->assertSessionHas('status');

        $company = Company::query()->where('name', 'Acme Rescue Co')->first();
        $this->assertNotNull($company);
        $this->assertSame(BusinessEnrollmentService::STATUS_ACTIVE, $company->enrollment_status);
        $this->assertNotNull($company->activated_at);
        $this->assertTrue($company->ownerUser->hasRole('business'));
        $this->assertSame('hr.owner@acme.test', $company->ownerUser->email);
    }

    public function test_hr_can_complete_usa_payments_checkout_and_activate_company(): void
    {
        Http::fake([
            'usapayments.transactiongateway.com/*' => Http::response('response=1&response_code=100&transactionid=888777&subscription_id=SUB-BIZ-1'),
        ]);

        $plan = $this->createBusinessPlan();
        $owner = User::factory()->create(['email' => 'hr.pay@acme.test', 'name' => 'Pat Owner']);
        $owner->assignRole('business');

        $company = Company::create([
            'name' => 'Pay Co',
            'billing_email' => 'hr.pay@acme.test',
            'owner_user_id' => $owner->id,
            'enrollment_status' => BusinessEnrollmentService::STATUS_PENDING_PAYMENT,
        ]);

        CompanyEmployeeDraft::create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'first_name' => 'One',
            'last_name' => 'Worker',
            'email' => 'one.worker@acme.test',
            'status' => CompanyEmployeeDraft::STATUS_PENDING,
            'created_by_user_id' => $owner->id,
        ]);

        $this->actingAs($owner)
            ->post(route('business.plan-checkout.store'), [
                'payment_token' => 'tok_biz_1',
                'first_name' => 'Pat',
                'last_name' => 'Owner',
                'email' => 'hr.pay@acme.test',
                'phone' => '555-0100',
                'country' => 'USA',
                'state' => 'FL',
                'street' => '1 Main',
                'city' => 'Miami',
                'zip_code' => '33101',
            ])
            ->assertRedirect(route('business.employees.index'))
            ->assertSessionHas('status');

        $company->refresh();
        $this->assertSame(BusinessEnrollmentService::STATUS_ACTIVE, $company->enrollment_status);
        $this->assertNull($company->default_plan_id);
        $this->assertSame(1, $company->seat_limit);
        $this->assertSame('usa_payments', $company->billing_provider);
        $this->assertSame('SUB-BIZ-1', $company->billing_subscription_id);
    }

    public function test_active_company_hr_can_open_employees_page(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('business');
        Company::create([
            'name' => 'Active Co',
            'owner_user_id' => $owner->id,
            'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('business.employees.index'))
            ->assertOk()
            ->assertSee('Listed employees', false);

        $this->actingAs($owner)
            ->get(route('business.employees.create'))
            ->assertOk()
            ->assertSee('Overage cart', false)
            ->assertSee('Add employee', false);
    }

    public function test_admin_can_reset_company_hr_password_and_email_credentials(): void
    {
        Mail::fake();

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $owner = User::factory()->create([
            'email' => 'hr.reset@acme.test',
            'name' => 'Reset Owner',
            'password' => Hash::make('old-password-123'),
        ]);
        $owner->assignRole('business');

        $company = Company::create([
            'name' => 'Reset Co',
            'owner_user_id' => $owner->id,
            'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
            'activated_at' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.companies.reset-password', $company), [
                'password_mode' => 'custom',
                'password' => 'NewHeroPass99',
                'password_confirmation' => 'NewHeroPass99',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $owner->refresh();
        $this->assertTrue(Hash::check('NewHeroPass99', $owner->password));
        Mail::assertQueued(\App\Mail\Membership\UserMembershipEventMail::class);
    }
}
