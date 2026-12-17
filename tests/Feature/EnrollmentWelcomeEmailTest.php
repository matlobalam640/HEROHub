<?php

namespace Tests\Feature;

use App\Mail\Membership\EnrollmentWelcomeMail;
use App\Models\Company;
use App\Models\Member;
use App\Models\MemberDependent;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Services\MembershipLifecycleService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class EnrollmentWelcomeEmailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Mail::fake();
    }

    public function test_personal_enrollment_sends_bilingual_welcome_with_portal(): void
    {
        $user = User::factory()->create([
            'name' => 'Camille Jean',
            'email' => 'camille.family@example.test',
        ]);
        $user->assignRole('customer');

        $plan = Plan::create([
            'code' => 'RET-FAM',
            'name' => 'VIP Family / Famille VIP',
            'category' => 'retail',
            'tier' => 'local',
            'billing_interval' => 'yearly',
            'price' => 999,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);

        $membership = Membership::query()->create([
            'plan_id' => $plan->id,
            'account_user_id' => $user->id,
            'membership_number' => 'HERO-024862',
            'status' => Membership::STATUS_PENDING_ENROLLMENT,
            'paid_at' => now(),
            'payment_billing_interval' => 'yearly',
        ]);

        Member::query()->create([
            'membership_id' => $membership->id,
            'is_primary' => true,
            'first_name' => 'Camille',
            'last_name' => 'Jean',
            'date_of_birth' => '1990-01-01',
            'gender' => 'female',
            'phone' => '555-0100',
            'email' => 'camille.family@example.test',
            'id_number' => 'ID-1',
            'country' => 'Haiti',
            'city' => 'PAP',
            'qr_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        MemberDependent::query()->create([
            'membership_id' => $membership->id,
            'first_name' => 'Maxime',
            'last_name' => 'Jean',
            'relationship' => 'child',
            'date_of_birth' => '2015-01-01',
        ]);

        app(MembershipLifecycleService::class)->markEnrollmentSubmitted($membership->fresh());

        Mail::assertQueued(EnrollmentWelcomeMail::class, function (EnrollmentWelcomeMail $mail) {
            $mail->assertHasSubject('Enrollment confirmed / Inscription confirmée — Welcome to HERO, Camille!');
            $html = $mail->render();

            return $mail->audience === 'personal'
                && str_contains($html, 'Pending')
                && str_contains($html, 'En attente')
                && str_contains($html, 'Maxime Jean')
                && str_contains($html, 'Open my portal')
                && str_contains($html, 'Accéder à mon espace')
                && str_contains($html, '*476')
                && ! str_contains($html, 'Contact HR');
        });
    }

    public function test_employee_enrollment_welcome_omits_portal_and_points_to_hr(): void
    {
        $company = Company::create([
            'name' => 'Entreprise Exemple S.A.',
            'enrollment_status' => 'active',
            'activated_at' => now(),
        ]);

        $plan = Plan::create([
            'code' => 'MOB-01',
            'name' => 'Mobile',
            'category' => 'business',
            'billing_interval' => 'yearly',
            'price' => 32,
            'currency' => 'USD',
            'active' => true,
            'sort_order' => 1,
        ]);

        $membership = Membership::query()->create([
            'plan_id' => $plan->id,
            'account_user_id' => null,
            'company_id' => $company->id,
            'membership_number' => 'HERO-024861',
            'status' => Membership::STATUS_PENDING_ENROLLMENT,
            'paid_at' => now(),
            'billing_provider' => 'company',
        ]);

        Member::query()->create([
            'membership_id' => $membership->id,
            'is_primary' => true,
            'first_name' => 'Camille',
            'last_name' => 'Jean',
            'date_of_birth' => '1990-01-01',
            'gender' => 'female',
            'phone' => '555-0100',
            'email' => 'camille.employee@example.test',
            'id_number' => 'ID-2',
            'country' => 'Haiti',
            'city' => 'PAP',
            'qr_token' => (string) \Illuminate\Support\Str::uuid(),
        ]);

        app(MembershipLifecycleService::class)->markEnrollmentSubmitted($membership->fresh());

        Mail::assertQueued(EnrollmentWelcomeMail::class, function (EnrollmentWelcomeMail $mail) {
            $html = $mail->render();

            return $mail->audience === 'employee'
                && str_contains($html, 'Entreprise Exemple S.A.')
                && str_contains($html, 'Contact HR')
                && str_contains($html, 'ressources humaines')
                && ! str_contains($html, 'Open my portal')
                && str_contains($html, 'NATCOM');
        });
    }
}
