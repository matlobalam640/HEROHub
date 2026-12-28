<?php

namespace Tests\Feature;

use App\Mail\Company\CompanyInvoiceMail;
use App\Models\Company;
use App\Models\CompanyPayment;
use App\Models\CompanyPlanSeat;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Plan;
use App\Models\User;
use App\Support\TcaTax;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrganizationEnrollmentLeadInvoiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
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

    private function makeLead(Plan $plan, int $qty = 10): OrganizationEnrollmentRequest
    {
        $unit = (float) $plan->price;
        $lineTotal = round($unit * $qty, 2);
        $tax = TcaTax::split($lineTotal);

        return OrganizationEnrollmentRequest::query()->create([
            'reference' => 'OER-TESTLEAD01',
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'status' => OrganizationEnrollmentRequest::STATUS_SUBMITTED,
            'company_name' => 'Lead Invoice Co',
            'contact_name' => 'Jamie Contact',
            'contact_email' => 'jamie@leadinvoice.test',
            'contact_phone' => '555-0100',
            'employee_count' => $qty,
            'billing_cycle' => 'yearly',
            'plan_quantities' => [[
                'plan_id' => $plan->id,
                'code' => $plan->code,
                'name' => $plan->name,
                'qty' => $qty,
                'unit_price' => $unit,
                'line_total' => $lineTotal,
            ]],
            'subtotal' => $tax['base'],
            'tax_amount' => $tax['tax'],
            'total_amount' => $tax['total'],
            'authorized' => true,
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            'payment_status' => 'awaiting_wire',
            'source' => 'website',
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    public function test_admin_can_update_lead_plans_and_employee_counts(): void
    {
        $planA = $this->createBusinessPlan();
        $planB = $this->createBusinessPlan([
            'code' => 'HB-02',
            'name' => 'Workplace Coverage - Virtual',
            'price' => 28.00,
            'price_monthly' => 2.90,
            'sort_order' => 20,
        ]);
        $lead = $this->makeLead($planA, 10);

        $response = $this->actingAs($this->admin())
            ->post(route('admin.organization-enrollment-requests.plans', $lead), [
                'billing_cycle' => 'yearly',
                'plan_quantities' => [
                    [
                        'plan_id' => $planA->id,
                        'qty' => 25,
                        'billing_interval' => 'yearly',
                        'auto_renew' => '1',
                    ],
                    [
                        'plan_id' => $planB->id,
                        'qty' => 5,
                        'billing_interval' => 'monthly',
                        'auto_renew' => '0',
                    ],
                ],
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('status');

        $lead->refresh();
        $this->assertSame(OrganizationEnrollmentRequest::STATUS_IN_REVIEW, $lead->status);
        $this->assertSame(30, $lead->employee_count);
        $this->assertCount(2, $lead->plan_quantities);
        $this->assertSame(25, (int) $lead->plan_quantities[0]['qty']);
        $this->assertSame(5, (int) $lead->plan_quantities[1]['qty']);
        $this->assertSame('yearly', $lead->plan_quantities[0]['billing_interval']);
        $this->assertTrue((bool) $lead->plan_quantities[0]['auto_renew']);
        $this->assertSame('monthly', $lead->plan_quantities[1]['billing_interval']);
        $this->assertFalse((bool) $lead->plan_quantities[1]['auto_renew']);
        $this->assertSame('yearly', $lead->billing_cycle);

        $expectedSubtotal = round((32.00 * 25) + (2.90 * 5), 2);
        $expected = TcaTax::split($expectedSubtotal);
        $this->assertEquals($expected['base'], (float) $lead->subtotal);
        $this->assertEquals($expected['tax'], (float) $lead->tax_amount);
        $this->assertEquals($expected['total'], (float) $lead->total_amount);
    }

    public function test_admin_can_convert_lead_to_due_invoice(): void
    {
        $plan = $this->createBusinessPlan();
        $lead = $this->makeLead($plan, 12);

        $response = $this->actingAs($this->admin())
            ->post(route('admin.organization-enrollment-requests.convert-invoice', $lead));

        $lead->refresh();
        $company = Company::query()->where('name', 'Lead Invoice Co')->first();
        $this->assertNotNull($company);
        $this->assertNotNull($lead->invoice_number);
        $response->assertRedirect(route('admin.companies.payments.preview', [
            $company,
            $lead->invoice_number,
        ]));
        $response->assertSessionHas('status');

        $this->assertSame(OrganizationEnrollmentRequest::STATUS_CONVERTED, $lead->status);
        $this->assertSame($company->id, $lead->converted_company_id);
        $this->assertSame('awaiting_wire', $lead->payment_status);

        $payment = CompanyPayment::query()
            ->where('company_id', $company->id)
            ->where('invoice_number', $lead->invoice_number)
            ->first();
        $this->assertNotNull($payment);
        $this->assertTrue($payment->isDue());
        $this->assertEquals((float) $lead->total_amount, (float) $payment->amount);
        $this->assertNotEmpty($payment->payment_link_token);
        $this->assertNotNull($payment->paymentUrl());

        $seat = CompanyPlanSeat::query()
            ->where('company_id', $company->id)
            ->where('plan_id', $plan->id)
            ->first();
        $this->assertNotNull($seat);
        $this->assertSame(12, (int) $seat->purchased_qty);

        // Guest pay link must work without a business-role login (admins get 403 on portal HR routes).
        config([
            'usa_payments.security_key' => 'test-security-key',
            'usa_payments.tokenization_key' => 'test-tokenization-key',
        ]);
        $this->get(route('company.pay.show', ['token' => $payment->payment_link_token]))
            ->assertOk()
            ->assertSee('Pay company invoice', false)
            ->assertSee($payment->invoice_number, false)
            ->assertDontSee('USER DOES NOT HAVE THE RIGHT ROLES', false);

        $this->actingAs($this->admin())
            ->get(route('admin.companies.payments.preview', [$company, $payment->invoice_number]))
            ->assertOk()
            ->assertSee('Invoice payment link', false)
            ->assertSee(route('company.pay.show', ['token' => $payment->fresh()->payment_link_token], false), false);

        // Convert does not email the company invoice — staff must send from the preview page.
        Mail::assertNotQueued(CompanyInvoiceMail::class);
    }

    public function test_admin_can_send_converted_invoice_email(): void
    {
        $plan = $this->createBusinessPlan();
        $lead = $this->makeLead($plan, 4);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.organization-enrollment-requests.convert-invoice', $lead))
            ->assertRedirect();

        $lead->refresh();
        $company = Company::query()->findOrFail($lead->converted_company_id);

        $this->actingAs($admin)
            ->get(route('admin.companies.payments.preview', [$company, $lead->invoice_number]))
            ->assertOk()
            ->assertSee($lead->invoice_number, false)
            ->assertSee('Send invoice', false)
            ->assertSee('Download PDF', false);

        $this->actingAs($admin)
            ->post(route('admin.companies.payments.send', [$company, $lead->invoice_number]))
            ->assertRedirect(route('admin.companies.payments.preview', [$company, $lead->invoice_number]))
            ->assertSessionHas('status');

        Mail::assertQueued(CompanyInvoiceMail::class, function (CompanyInvoiceMail $mail) use ($company, $lead) {
            return $mail->company->is($company)
                && $mail->payment->invoice_number === $lead->invoice_number;
        });
    }

    public function test_admin_can_edit_unpaid_converted_invoice_plans(): void
    {
        $plan = $this->createBusinessPlan();
        $lead = $this->makeLead($plan, 8);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.organization-enrollment-requests.convert-invoice', $lead))
            ->assertRedirect();

        $lead->refresh();
        $company = Company::query()->findOrFail($lead->converted_company_id);
        $payment = CompanyPayment::query()
            ->where('invoice_number', $lead->invoice_number)
            ->firstOrFail();
        $token = $payment->payment_link_token;
        $dueAt = optional($payment->due_at)?->toDateTimeString();
        $invoiceNumber = $payment->invoice_number;

        $this->actingAs($admin)
            ->get(route('admin.organization-enrollment-requests.show', $lead))
            ->assertOk()
            ->assertSee('Save enrollment', false)
            ->assertDontSee('Convert lead to invoice', false);

        $this->actingAs($admin)
            ->get(route('admin.companies.payments.preview', [$company, $invoiceNumber]))
            ->assertOk()
            ->assertSee('Edit enrollment', false);

        $this->actingAs($admin)
            ->get(route('admin.companies.show', ['company' => $company, 'panel' => 'enrollment']))
            ->assertOk()
            ->assertSee('Edit enrollment', false)
            ->assertSee('Save enrollment', false)
            ->assertSee('Plans and employee counts', false)
            ->assertSee('Employees', false);

        $this->actingAs($admin)
            ->post(route('admin.companies.enrollment.update', $company), [
                'billing_cycle' => 'yearly',
                'plan_quantities' => [
                    [
                        'plan_id' => $plan->id,
                        'qty' => 5,
                        'billing_interval' => 'yearly',
                        'auto_renew' => '1',
                    ],
                ],
            ])
            ->assertRedirect(route('admin.companies.show', ['company' => $company, 'panel' => 'enrollment']))
            ->assertSessionHas('status');

        $lead->refresh();
        $payment->refresh();
        $expected = TcaTax::split(round(32.00 * 5, 2), $company->fresh());

        $this->assertSame(5, (int) ($lead->plan_quantities[0]['qty'] ?? 0));
        $this->assertSame(5, (int) $lead->employee_count);
        $this->assertEquals($expected['total'], (float) $lead->total_amount);
        $this->assertSame($invoiceNumber, $payment->invoice_number);
        $this->assertSame($token, $payment->payment_link_token);
        $this->assertSame($dueAt, optional($payment->due_at)?->toDateTimeString());
        $this->assertEquals($expected['total'], (float) $payment->amount);
        $this->assertSame(5, (int) $payment->employee_count);
        $this->assertTrue($payment->isDue());

        $seat = CompanyPlanSeat::query()
            ->where('company_id', $company->id)
            ->where('plan_id', $plan->id)
            ->first();
        $this->assertNotNull($seat);
        $this->assertSame(5, (int) $seat->purchased_qty);
        $this->assertSame(5, (int) $company->fresh()->seat_limit);

        config([
            'usa_payments.security_key' => 'test-security-key',
            'usa_payments.tokenization_key' => 'test-tokenization-key',
        ]);
        $this->get(route('company.pay.show', ['token' => $token]))
            ->assertOk()
            ->assertSee(number_format((float) $expected['total'], 2), false);
    }

    public function test_cannot_edit_plans_after_invoice_is_paid(): void
    {
        Storage::fake('local');

        $plan = $this->createBusinessPlan();
        $lead = $this->makeLead($plan, 8);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.organization-enrollment-requests.convert-invoice', $lead))
            ->assertRedirect();

        $lead->refresh();
        $company = Company::query()->findOrFail($lead->converted_company_id);
        $payment = CompanyPayment::query()
            ->where('invoice_number', $lead->invoice_number)
            ->firstOrFail();

        app(\App\Services\CompanyInvoicePaymentService::class)->markPaidWithReceipt(
            $company,
            $payment,
            UploadedFile::fake()->create('wire-receipt.pdf', 40, 'application/pdf'),
            'WIRE-PAID-EDIT',
        );

        $this->actingAs($admin)
            ->post(route('admin.companies.enrollment.update', $company), [
                'billing_cycle' => 'yearly',
                'plan_quantities' => [
                    ['plan_id' => $plan->id, 'qty' => 99],
                ],
            ])
            ->assertSessionHasErrors('plan_quantities');

        $this->actingAs($admin)
            ->get(route('admin.companies.show', ['company' => $company, 'panel' => 'enrollment']))
            ->assertOk()
            ->assertDontSee('Save enrollment', false);

        $lead->refresh();
        $this->assertSame(8, (int) ($lead->plan_quantities[0]['qty'] ?? 0));
        $this->assertSame(8, (int) CompanyPlanSeat::query()->where('company_id', $company->id)->value('purchased_qty'));
    }

    public function test_marking_invoice_paid_syncs_lead_payment_status(): void
    {
        Storage::fake('local');

        $plan = $this->createBusinessPlan();
        $lead = $this->makeLead($plan, 5);
        $admin = $this->admin();

        $this->actingAs($admin)
            ->post(route('admin.organization-enrollment-requests.convert-invoice', $lead))
            ->assertRedirect();

        $lead->refresh();
        $company = Company::query()->findOrFail($lead->converted_company_id);
        $payment = CompanyPayment::query()
            ->where('invoice_number', $lead->invoice_number)
            ->firstOrFail();

        app(\App\Services\CompanyInvoicePaymentService::class)->markPaidWithReceipt(
            $company,
            $payment,
            UploadedFile::fake()->create('wire-receipt.pdf', 40, 'application/pdf'),
            'WIRE-REF-1',
            'Paid by wire',
        );

        $lead->refresh();
        $this->assertSame('paid', $lead->payment_status);
        $this->assertSame('WIRE-REF-1', $lead->payment_reference);
        $this->assertNotNull($lead->paid_at);
    }
}
