<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\CompanyPlanSeat;
use App\Models\Membership;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Plan;
use App\Models\User;
use App\Support\TcaTax;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use ZipArchive;

class CompanyPlanEmployeeCsvTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    public function test_admin_and_hr_can_download_plan_csvs_with_plan_details_prefilled(): void
    {
        [$company, $owner, $workplace, $family] = $this->convertedCompany();
        $admin = $this->admin();

        $this->actingAs($admin)
            ->get(route('admin.companies.show', ['company' => $company, 'panel' => 'enrollment']))
            ->assertOk()
            ->assertSee('Employee CSV files by plan', false)
            ->assertSee('HB-01', false)
            ->assertSee('HB-03B', false)
            ->assertSee('Download all plan CSVs', false);

        $workplaceCsv = $this->actingAs($admin)
            ->get(route('admin.companies.drafts.plan-csvs.show', [$company, $workplace->id.'-yearly']))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('plan_code,plan_name,family_size,billing_interval,auto_renew,first_name,last_name,phone', $workplaceCsv);
        $this->assertSame(2, substr_count($workplaceCsv, 'HB-01,"Workplace Coverage - On-Site",,yearly,yes'));

        $familyCsv = $this->actingAs($owner)
            ->get(route('business.employees.plan-csvs.show', $family->id.'-yearly-4'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('HB-03B,"Manager Plan - Family","Family of up to 4",yearly,yes', $familyCsv);
        $this->assertSame(3, substr_count($familyCsv, 'HB-03B,"Manager Plan - Family","Family of up to 4",yearly,yes'));

        $zipResponse = $this->actingAs($owner)
            ->get(route('business.employees.plan-csvs.zip'))
            ->assertOk();

        $zipPath = $zipResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);
        $this->assertSame(2, $zip->numFiles);
        $zip->close();
    }

    public function test_hr_upload_of_filled_plan_csv_uses_prepaid_seats_and_skips_blank_rows(): void
    {
        [$company, $owner, $workplace] = $this->convertedCompany();

        $csv = implode("\n", [
            'plan_code,plan_name,family_size,billing_interval,auto_renew,first_name,last_name,phone,email,date_of_birth,arrival_date,position,duty_station',
            'HB-01,Workplace Coverage - On-Site,,yearly,yes,Ana,Diaz,+509 555 0101,ana@roster.test,1991-04-02,,Nurse,Port-au-Prince',
            'HB-01,Workplace Coverage - On-Site,,yearly,yes,,,,,,,,',
        ])."\n";

        $this->actingAs($owner)
            ->post(route('business.employees.plan-csvs.import'), [
                'file' => UploadedFile::fake()->createWithContent('hb-01-employees.csv', $csv),
            ])
            ->assertRedirect(route('business.employees.index'))
            ->assertSessionHas('status');

        $membership = Membership::query()->where('company_id', $company->id)->first();
        $this->assertNotNull($membership);
        $this->assertSame($workplace->id, $membership->plan_id);
        $this->assertSame(Membership::STATUS_PENDING_ENROLLMENT, $membership->status);
        $this->assertSame('Ana', $membership->members()->first()?->first_name);

        $seat = CompanyPlanSeat::query()
            ->where('company_id', $company->id)
            ->where('plan_id', $workplace->id)
            ->first();
        $this->assertSame(1, (int) $seat?->used_qty);

        $remainingCsv = $this->actingAs($owner)
            ->get(route('business.employees.plan-csvs.show', $workplace->id.'-yearly'))
            ->assertOk()
            ->streamedContent();
        $this->assertSame(1, substr_count($remainingCsv, 'HB-01,"Workplace Coverage - On-Site",,yearly,yes'));
    }

    /**
     * @return array{0: Company, 1: User, 2: Plan, 3: Plan}
     */
    private function convertedCompany(): array
    {
        $workplace = Plan::create([
            'code' => 'HB-01',
            'name' => 'Workplace Coverage - On-Site',
            'category' => 'business',
            'tier' => 'workplace',
            'sort_order' => 10,
            'billing_interval' => 'yearly',
            'price' => 36.00,
            'price_monthly' => 3.33,
            'currency' => 'USD',
            'active' => true,
        ]);
        $family = Plan::create([
            'code' => 'HB-03B',
            'name' => 'Manager Plan - Family',
            'category' => 'business',
            'tier' => 'manager',
            'sort_order' => 20,
            'billing_interval' => 'yearly',
            'price' => 250.00,
            'price_monthly' => 22.00,
            'included_members' => 4,
            'max_members' => 6,
            'addon_price_yearly' => 40.00,
            'currency' => 'USD',
            'active' => true,
        ]);

        $subtotal = round((36.00 * 2) + (250.00 * 3), 2);
        $tax = TcaTax::split($subtotal);
        $lead = OrganizationEnrollmentRequest::query()->create([
            'reference' => 'OER-CSVPLAN01',
            'segment' => OrganizationEnrollmentRequest::SEGMENT_SMALL_BUSINESS,
            'status' => OrganizationEnrollmentRequest::STATUS_SUBMITTED,
            'company_name' => 'CSV Plan Co',
            'contact_name' => 'Riley HR',
            'contact_email' => 'riley@csvplan.test',
            'contact_phone' => '555-0144',
            'employee_count' => 5,
            'billing_cycle' => 'yearly',
            'plan_quantities' => [
                [
                    'plan_id' => $workplace->id,
                    'code' => $workplace->code,
                    'name' => $workplace->name,
                    'qty' => 2,
                    'billing_interval' => 'yearly',
                    'auto_renew' => true,
                    'unit_price' => 36.00,
                    'line_total' => 72.00,
                ],
                [
                    'plan_id' => $family->id,
                    'code' => $family->code,
                    'name' => $family->name,
                    'qty' => 3,
                    'family_size' => 4,
                    'billing_interval' => 'yearly',
                    'auto_renew' => true,
                    'unit_price' => 250.00,
                    'line_total' => 750.00,
                ],
            ],
            'subtotal' => $tax['base'],
            'tax_amount' => $tax['tax'],
            'total_amount' => $tax['total'],
            'authorized' => true,
            'payment_preference' => OrganizationEnrollmentRequest::PAYMENT_PREFERENCE_WIRE,
            'payment_status' => 'awaiting_wire',
            'source' => 'website',
        ]);

        $this->actingAs($this->admin())
            ->post(route('admin.organization-enrollment-requests.convert-invoice', $lead))
            ->assertRedirect();

        $lead->refresh();
        $company = Company::query()->findOrFail($lead->converted_company_id);
        $owner = $company->ownerUser;
        $this->assertNotNull($owner);

        return [$company, $owner, $workplace, $family];
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }
}
