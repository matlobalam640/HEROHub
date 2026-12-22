<?php

namespace Tests\Feature;

use App\Models\HouseholdOrder;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FamilyPlanHouseholdRolesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Mail::fake();
        Storage::fake('local');
    }

    public function test_household_family_line_rejects_other_second_spouse_and_second_primary(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $family = $this->familyPlan();

        $this->actingAs($admin)
            ->from(route('admin.household-enrollment.index'))
            ->post(route('admin.household-enrollment.store'), $this->householdPayload($family, [
                $this->person('Pat', 'Primary', '1980-01-01', 'primary'),
                $this->person('Alex', 'Other', '2012-01-01', 'other'),
            ]))
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHasErrors('lines.0.covered_people');

        $this->actingAs($admin)
            ->from(route('admin.household-enrollment.index'))
            ->post(route('admin.household-enrollment.store'), $this->householdPayload($family, [
                $this->person('Pat', 'Primary', '1980-01-01', 'primary'),
                $this->person('Sam', 'Spouse', '1981-01-01', 'spouse'),
                $this->person('Riley', 'Spouse', '1982-01-01', 'spouse'),
            ]))
            ->assertSessionHasErrors('lines.0.covered_people');

        $this->actingAs($admin)
            ->from(route('admin.household-enrollment.index'))
            ->post(route('admin.household-enrollment.store'), $this->householdPayload($family, [
                $this->person('Pat', 'Primary', '1980-01-01', 'primary'),
                $this->person('Sam', 'Primary', '1981-01-01', 'primary'),
            ]))
            ->assertSessionHasErrors('lines.0.covered_people');

        $this->assertSame(0, HouseholdOrder::query()->count());
    }

    public function test_household_family_line_accepts_one_primary_one_spouse_and_a_child_under_21(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $family = $this->familyPlan();

        $this->actingAs($admin)
            ->post(route('admin.household-enrollment.store'), $this->householdPayload($family, [
                $this->person('Pat', 'Primary', '1980-01-01', 'primary'),
                $this->person('Sam', 'Spouse', '1982-02-02', 'spouse'),
                $this->person('Kim', 'Child', '2014-03-03', 'child'),
            ]))
            ->assertRedirect(route('admin.household-enrollment.index'))
            ->assertSessionHasNoErrors();

        $membership = Membership::query()->where('plan_id', $family->id)->first();
        $this->assertNotNull($membership);
        $this->assertSame(1, $membership->members()->where('is_primary', true)->count());
        $this->assertSame(1, $membership->dependents()->where('relationship', 'spouse')->count());
        $this->assertSame(1, $membership->dependents()->where('relationship', 'child')->count());
    }

    public function test_family_members_form_omits_other_and_rejects_a_second_spouse(): void
    {
        [$user, $membership] = $this->customerFamilyMembership();
        $membership->dependents()->create([
            'first_name' => 'Sam',
            'last_name' => 'Spouse',
            'date_of_birth' => '1984-04-04',
            'gender' => 'female',
            'relationship' => 'spouse',
        ]);

        $this->actingAs($user)
            ->get(route('customer.membership.family'))
            ->assertOk()
            ->assertSee('One primary member, one spouse, and children under 21.', false)
            ->assertSee('Spouse', false)
            ->assertSee('Foster child', false);

        $this->actingAs($user)
            ->from(route('customer.membership.family'))
            ->post(route('customer.membership.dependents.store'), [
                'first_name' => 'Riley',
                'last_name' => 'Second',
                'date_of_birth' => '1985-05-05',
                'gender' => 'male',
                'relationship' => 'spouse',
            ])
            ->assertRedirect(route('customer.membership.family'))
            ->assertSessionHasErrors('relationship');

        $this->actingAs($user)
            ->post(route('customer.membership.dependents.store'), [
                'first_name' => 'Kim',
                'last_name' => 'Child',
                'date_of_birth' => '2015-06-06',
                'gender' => 'female',
                'relationship' => 'child',
            ])
            ->assertRedirect();

        $this->assertSame(1, $membership->dependents()->where('relationship', 'spouse')->count());
        $this->assertSame(1, $membership->dependents()->where('relationship', 'child')->count());
    }

    public function test_family_coverage_form_rejects_other_and_a_second_spouse(): void
    {
        [$user, $membership] = $this->customerFamilyMembership();

        $this->actingAs($user)
            ->get(route('customer.membership.coverage'))
            ->assertOk()
            ->assertSee('One spouse, then children under 21.', false);

        $payload = $this->coveragePayload($user);
        $payload['dependents'] = [
            $this->dependent('Alex', 'Other', '2012-01-01', 'other'),
        ];

        $this->actingAs($user)
            ->from(route('customer.membership.coverage'))
            ->put(route('customer.membership.coverage.update'), $payload)
            ->assertRedirect(route('customer.membership.coverage'))
            ->assertSessionHasErrors('dependents.0.relationship');

        $payload['dependents'] = [
            $this->dependent('Sam', 'Spouse', '1983-01-01', 'spouse'),
            $this->dependent('Riley', 'Spouse', '1984-01-01', 'spouse'),
        ];

        $this->actingAs($user)
            ->from(route('customer.membership.coverage'))
            ->put(route('customer.membership.coverage.update'), $payload)
            ->assertSessionHasErrors('dependents');

        $this->assertSame(0, $membership->dependents()->count());
    }

    private function familyPlan(): Plan
    {
        return Plan::query()->create([
            'code' => 'HR-03-ROLES',
            'name' => 'Family up to 4',
            'category' => 'retail',
            'retail_subgroup' => 'annual_family',
            'sort_order' => 1,
            'billing_interval' => 'yearly',
            'price' => 325,
            'currency' => 'USD',
            'active' => true,
            'included_members' => 4,
            'max_members' => 4,
        ]);
    }

    /**
     * @return array{0: User, 1: Membership}
     */
    private function customerFamilyMembership(): array
    {
        $user = User::factory()->create();
        $user->assignRole('customer');
        $plan = $this->familyPlan();
        $membership = Membership::query()->create([
            'membership_number' => 'HERO-FAM-ROLES-1',
            'plan_id' => $plan->id,
            'account_user_id' => $user->id,
            'status' => 'pending_enrollment',
            'auto_renew' => true,
        ]);
        Member::query()->create([
            'membership_id' => $membership->id,
            'is_primary' => true,
            'first_name' => 'Jamie',
            'last_name' => 'Family',
            'email' => $user->email,
            'qr_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        return [$user, $membership];
    }

    /**
     * @param  list<array<string, string>>  $people
     * @return array<string, mixed>
     */
    private function householdPayload(Plan $family, array $people): array
    {
        return [
            'payer_first_name' => 'Pat',
            'payer_last_name' => 'Primary',
            'payer_email' => 'pat.roles@example.com',
            'payment_method' => 'manual',
            'lines' => [[
                'plan_id' => $family->id,
                'billing_interval' => 'yearly',
                'auto_renew' => '1',
                'covered_people' => $people,
            ]],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function person(string $first, string $last, string $dob, string $relationship): array
    {
        return [
            'first_name' => $first,
            'last_name' => $last,
            'date_of_birth' => $dob,
            'relationship' => $relationship,
            'role' => $relationship,
            'is_primary' => $relationship === 'primary' ? '1' : '0',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function coveragePayload(User $user): array
    {
        return [
            'first_name' => 'Jamie',
            'last_name' => 'Family',
            'date_of_birth' => '1985-03-10',
            'gender' => 'female',
            'phone' => '555-0200',
            'email' => $user->email,
            'street' => '100 Main St',
            'city' => 'Miami',
            'state' => 'FL',
            'zip_code' => '33101',
            'country' => 'USA',
            'emergency_contact_first_name' => 'Alex',
            'emergency_contact_last_name' => 'Contact',
            'emergency_contact_phone' => '555-0201',
            'insurance_company' => 'Global Health',
            'insurance_policy_number' => 'POL-123',
            'insurance_provider_phone' => '555-0300',
            'terms_accepted' => '1',
            'photo_id' => UploadedFile::fake()->create('photo-id.jpg', 100, 'image/jpeg'),
            'passport' => UploadedFile::fake()->create('passport.pdf', 100, 'application/pdf'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function dependent(string $first, string $last, string $dob, string $relationship): array
    {
        return [
            'first_name' => $first,
            'last_name' => $last,
            'date_of_birth' => $dob,
            'gender' => 'female',
            'phone' => '555-0299',
            'relationship' => $relationship,
        ];
    }
}
