<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyEmployeeDraft;
use App\Models\CompanyPayment;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Services\BusinessEnrollmentService;
use App\Services\CompanyEmployeeDraftService;
use App\Services\CompanyInvoicePaymentService;
use App\Services\RecurringCompanyInvoiceService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CompanyOnetimeBillingAndCartInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Mail::fake();
    }

    public function test_yearly_enrollment_does_not_preview_a_monthly_invoice(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $plan = $this->executivePlan();

        app(BusinessEnrollmentService::class)->enrollPendingCompany([
            'company_name' => 'Suisse Test Co',
            'hr_first_name' => 'Eda',
            'hr_last_name' => 'Loupa',
            'hr_email' => 'hr.suisse@example.test',
            'tax_exempt' => true,
            'employees' => [
                [
                    'first_name' => 'Nina',
                    'last_name' => 'Asffalck',
                    'email' => 'nina@example.test',
                    'plan_id' => $plan->id,
                    'billing_interval' => 'yearly',
                ],
                [
                    'first_name' => 'Benjamin',
                    'last_name' => 'Kohli',
                    'email' => 'benjamin@example.test',
                    'plan_id' => $plan->id,
                    'billing_interval' => 'yearly',
                ],
            ],
        ], $admin);

        $company = Company::query()->where('name', 'Suisse Test Co')->first();
        $this->assertNotNull($company);
        $this->assertSame('yearly', $company->subscribed_interval);

        $company->forceFill([
            'subscribed_interval' => null,
            'created_at' => now()->subDays(12),
        ])->save();
        Membership::query()->where('company_id', $company->id)->update([
            'status' => Membership::STATUS_ACTIVE,
            'payment_billing_interval' => null,
        ]);

        $preview = app(RecurringCompanyInvoiceService::class)->previewNextInvoice($company->fresh());
        $this->assertNotNull($preview);
        $this->assertSame('yearly', $preview['interval']);
        $this->assertSame(770.0, $preview['total']);
    }

    public function test_onetime_company_has_no_recurring_invoice_preview(): void
    {
        $plan = $this->executivePlan();
        $company = Company::create([
            'name' => 'One Time Co',
            'enrollment_status' => 'active',
            'activated_at' => now(),
            'subscribed_interval' => 'onetime',
        ]);
        $company->forceFill([
            'tax_exempt' => true,
            'created_at' => now()->subMonth(),
        ])->save();

        Membership::query()->create([
            'membership_number' => 'HERO-IMP-TEST-1',
            'plan_id' => $plan->id,
            'company_id' => $company->id,
            'status' => Membership::STATUS_ACTIVE,
            'payment_billing_interval' => 'onetime',
            'auto_renew' => false,
            'billing_provider' => 'company',
        ]);

        $service = app(RecurringCompanyInvoiceService::class);
        $this->assertNull($service->previewNextInvoice($company->fresh()));
        $this->assertSame(0, $service->generateForCompany($company->fresh())['created']);
    }

    public function test_admin_can_change_pending_draft_plan_and_refresh_unpaid_cart_invoice(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $plan = $this->executivePlan();
        $cheaper = Plan::create([
            'code' => 'HB-01',
            'name' => 'Workplace Coverage - On-Site',
            'category' => 'business',
            'tier' => 'workplace',
            'sort_order' => 10,
            'billing_interval' => 'yearly',
            'price' => 32.00,
            'price_monthly' => 3.33,
            'currency' => 'USD',
            'active' => true,
        ]);
        $owner = User::factory()->create(['email' => 'hr.cart-edit@example.test']);
        $owner->assignRole('business');

        $company = Company::create([
            'name' => 'Cart Edit Co',
            'billing_email' => 'hr.cart-edit@example.test',
            'owner_user_id' => $owner->id,
            'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
            'activated_at' => now(),
            'subscribed_interval' => 'onetime',
        ]);
        $company->forceFill(['tax_exempt' => true])->save();

        $draft = CompanyEmployeeDraft::create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'billing_interval' => 'onetime',
            'first_name' => 'Mario',
            'last_name' => 'Hausammann',
            'email' => 'mario@example.test',
            'payment_decision' => CompanyEmployeeDraft::PAYMENT_NEEDS_COLLECT,
            'status' => CompanyEmployeeDraft::STATUS_PENDING,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.companies.cart-invoice', $company))
            ->assertRedirect();

        $payment = CompanyPayment::query()->where('company_id', $company->id)->firstOrFail();
        $invoiceNumber = $payment->invoice_number;
        $token = $payment->payment_link_token;
        $this->assertSame('385.00', number_format((float) $payment->amount, 2, '.', ''));

        $this->actingAs($admin)
            ->get(route('admin.companies.payments.preview', [$company, $invoiceNumber]))
            ->assertOk()
            ->assertSee('Edit employee plans', false);

        $this->actingAs($admin)
            ->post(route('admin.companies.drafts.plan', [$company, $draft]), [
                'plan_id' => $cheaper->id,
                'billing_interval' => 'onetime',
            ])
            ->assertRedirect()
            ->assertSessionHas('status');

        $draft->refresh();
        $payment->refresh();
        $this->assertSame($cheaper->id, (int) $draft->plan_id);
        $this->assertSame($invoiceNumber, $payment->invoice_number);
        $this->assertSame($token, $payment->payment_link_token);
        $this->assertTrue($payment->isDue());
        $this->assertSame('32.00', number_format((float) $payment->amount, 2, '.', ''));
        $this->assertStringContainsString('Workplace Coverage - On-Site', (string) $payment->description);

        $this->actingAs($admin)
            ->delete(route('admin.companies.drafts.destroy', [$company, $draft]))
            ->assertRedirect();

        $payment->refresh();
        $this->assertTrue($payment->isCancelled());
        $this->assertNull($payment->payment_link_token);
    }

    public function test_admin_can_issue_and_settle_a_cart_invoice_for_a_pending_employee(): void
    {
        Storage::fake('local');

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $plan = $this->executivePlan();
        $owner = User::factory()->create(['email' => 'hr.cart@example.test']);
        $owner->assignRole('business');

        $company = Company::create([
            'name' => 'Cart Invoice Co',
            'billing_email' => 'hr.cart@example.test',
            'owner_user_id' => $owner->id,
            'enrollment_status' => BusinessEnrollmentService::STATUS_ACTIVE,
            'activated_at' => now(),
            'subscribed_interval' => 'onetime',
        ]);
        $company->forceFill(['tax_exempt' => true])->save();

        $draft = CompanyEmployeeDraft::create([
            'company_id' => $company->id,
            'plan_id' => $plan->id,
            'billing_interval' => 'onetime',
            'first_name' => 'Mario',
            'last_name' => 'Hausammann',
            'email' => 'mario@example.test',
            'payment_decision' => CompanyEmployeeDraft::PAYMENT_NEEDS_COLLECT,
            'status' => CompanyEmployeeDraft::STATUS_PENDING,
        ]);

        $this->actingAs($admin)
            ->post(route('admin.companies.cart-invoice', $company))
            ->assertRedirect(route('admin.companies.show', ['company' => $company, 'panel' => 'invoices']));

        $payment = CompanyPayment::query()->where('company_id', $company->id)->first();
        $this->assertNotNull($payment);
        $this->assertTrue($payment->isDue());
        $this->assertTrue($payment->isCartInvoice());
        $this->assertSame('385.00', number_format((float) $payment->amount, 2, '.', ''));
        $this->assertSame('onetime', $payment->billing_interval);
        $this->assertStringContainsString('Mario Hausammann', (string) $payment->description);

        $this->actingAs($admin)
            ->get(route('admin.companies.show', ['company' => $company, 'panel' => 'invoices']))
            ->assertOk()
            ->assertSee($payment->invoice_number, false)
            ->assertSee('$385.00', false)
            ->assertDontSee('(monthly)', false);

        app(CompanyInvoicePaymentService::class)->markPaidWithReceipt(
            $company,
            $payment->fresh(),
            UploadedFile::fake()->create('wire.pdf', 20, 'application/pdf'),
            'WIRE-385',
        );

        $draft->refresh();
        $this->assertSame(CompanyEmployeeDraft::STATUS_PROVISIONED, $draft->status);
        $this->assertSame(1, Membership::query()->where('company_id', $company->id)->count());
        $this->assertSame('onetime', Membership::query()->where('company_id', $company->id)->value('payment_billing_interval'));
        $this->assertTrue($payment->fresh()->isPaid());
        $this->assertSame(0, app(CompanyEmployeeDraftService::class)->pendingDrafts($company->fresh())->count());
    }

    private function executivePlan(): Plan
    {
        return Plan::create([
            'code' => 'HB-04A',
            'name' => 'Executive Plan - Individual',
            'category' => 'business',
            'tier' => 'executive',
            'sort_order' => 50,
            'billing_interval' => 'yearly',
            'price' => 385.00,
            'price_monthly' => 40.00,
            'currency' => 'USD',
            'active' => true,
        ]);
    }
}
