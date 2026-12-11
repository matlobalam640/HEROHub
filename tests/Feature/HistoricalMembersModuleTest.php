<?php

namespace Tests\Feature;

use App\Models\HistoricalMember;
use App\Models\HistoricalMemberPurchase;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Services\HistoricalMemberImportService;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HistoricalMembersModuleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    private function sampleCsvContents(): string
    {
        return <<<'CSV'
HERO Client Rescue S.A.,,,,,,,,,,,,,,
Sales by Member Detail,,,,,,,,,,,,,,
"January 1, 2022-December 9, 2026",,,,,,,,,,,,,,
,,,,,,,,,,,,,,
,Transaction date,Product/Service full name,Description,Quantity,Sales price,Amount,Balance,Member,Member full name,Member email,Member company,Member phone,Sales Rep,Member taxable
Jane Doe,,,,,,,,,,,,,,
,03/15/2023,HERO RETAIL:HR-02 - HERO - LOCAL - INDIVIDUAL MEMBERSHIP - 1 YEAR,Local individual,1.00,250.00,250.00,250.00,Jane Doe,Jane Doe,jane.historical@example.com,,509-555-0100,HP,Yes
Total for Jane Doe,,,,1.00,,$250.00,,,,,,,
VIP Person,,,,,,,,,,,,,,
,06/01/2024,HERO RETAIL:HR-02C- HERO - VIP CONCIERGE - INDIVIDUAL MEMBERSHIP - 1 YEAR,VIP individual,1.00,500.00,500.00,500.00,VIP Person,VIP Person,vip.historical@example.com,,509-555-0200,HP,Yes
No Email Member,,,,,,,,,,,,,,
,01/10/2023,HERO RETAIL:HR-03 - HERO - LOCAL - FAMILY MEMBERSHIP - 1 YEAR,Family,1.00,400.00,400.00,400.00,No Email Member,No Email Member,,,509-555-0300,HP,Yes
CSV;
    }

    public function test_import_creates_inactive_historical_members_without_creating_users(): void
    {
        $path = storage_path('framework/testing-historical.csv');
        file_put_contents($path, $this->sampleCsvContents());

        $result = app(HistoricalMemberImportService::class)->importFromQuickBooksCsv($path);

        $this->assertSame([], $result['errors']);
        $this->assertSame(2, $result['imported']);
        $this->assertGreaterThan(0, $result['skipped_no_email']);
        $this->assertSame(2, HistoricalMember::query()->count());
        $this->assertSame(0, User::query()->where('email', 'jane.historical@example.com')->count());

        $jane = HistoricalMember::query()->where('email', 'jane.historical@example.com')->first();
        $this->assertNotNull($jane);
        $this->assertSame(HistoricalMember::STATUS_INACTIVE, $jane->status);
        $this->assertSame('HR-02', $jane->last_plan_code);
        $this->assertSame(HistoricalMember::CATEGORY_RETAIL_LOCAL, $jane->last_category);
        $this->assertSame(1, $jane->purchases()->count());

        $vip = HistoricalMember::query()->where('email', 'vip.historical@example.com')->first();
        $this->assertSame(HistoricalMember::CATEGORY_RETAIL_VIP, $vip->last_category);

        $this->assertNull(
            HistoricalMember::query()->whereNull('email')->where('full_name', 'No Email Member')->first()
        );
    }

    public function test_reimport_removes_previously_imported_members_without_email(): void
    {
        HistoricalMember::create([
            'identity_key' => hash('sha256', 'noemail:orphan'),
            'full_name' => 'Orphan No Email',
            'email' => null,
            'status' => HistoricalMember::STATUS_INACTIVE,
            'portal_match' => 'no_email',
            'source' => 'quickbooks',
        ]);

        $path = storage_path('framework/testing-historical.csv');
        file_put_contents($path, $this->sampleCsvContents());
        $result = app(HistoricalMemberImportService::class)->importFromQuickBooksCsv($path);

        $this->assertSame(1, $result['removed_no_email']);
        $this->assertSame(0, HistoricalMember::query()->whereNull('email')->count());
        $this->assertSame(2, HistoricalMember::query()->count());
    }

    public function test_import_links_existing_portal_user_and_marks_reactivated_when_active(): void
    {
        $user = User::factory()->create(['email' => 'jane.historical@example.com', 'name' => 'Jane Portal']);
        $user->assignRole('customer');
        $plan = Plan::create([
            'code' => 'HR-02',
            'name' => 'Local annual',
            'category' => 'retail',
            'billing_interval' => 'yearly',
            'price' => 250,
            'currency' => 'USD',
            'active' => true,
        ]);
        Membership::create([
            'membership_number' => 'HERO-TEST-1',
            'plan_id' => $plan->id,
            'account_user_id' => $user->id,
            'status' => Membership::STATUS_ACTIVE,
        ]);

        $path = storage_path('framework/testing-historical.csv');
        file_put_contents($path, $this->sampleCsvContents());
        app(HistoricalMemberImportService::class)->importFromQuickBooksCsv($path);

        $jane = HistoricalMember::query()->where('email', 'jane.historical@example.com')->first();
        $this->assertNotNull($jane);
        $this->assertSame($user->id, $jane->matched_user_id);
        $this->assertSame('linked_existing', $jane->portal_match);
        $this->assertSame(HistoricalMember::STATUS_REACTIVATED, $jane->status);
    }

    public function test_admin_can_list_filter_and_view_historical_members(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        HistoricalMember::create([
            'identity_key' => hash('sha256', 'email:a@example.com'),
            'full_name' => 'Alpha Local',
            'email' => 'a@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'last_plan_code' => 'HR-02',
            'last_category' => HistoricalMember::CATEGORY_RETAIL_LOCAL,
            'last_purchase_on' => now()->subMonth()->toDateString(),
            'membership_transaction_count' => 1,
            'previous_plan_codes' => ['HR-02'],
            'categories_seen' => [HistoricalMember::CATEGORY_RETAIL_LOCAL],
            'portal_match' => 'none',
            'source' => 'quickbooks',
        ]);
        HistoricalMember::create([
            'identity_key' => hash('sha256', 'email:b@example.com'),
            'full_name' => 'Beta Vip',
            'email' => 'b@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'last_plan_code' => 'HR-02C',
            'last_category' => HistoricalMember::CATEGORY_RETAIL_VIP,
            'last_purchase_on' => now()->subWeek()->toDateString(),
            'membership_transaction_count' => 2,
            'previous_plan_codes' => ['HR-02C'],
            'categories_seen' => [HistoricalMember::CATEGORY_RETAIL_VIP],
            'portal_match' => 'none',
            'source' => 'quickbooks',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.historical-members.index'))
            ->assertOk()
            ->assertSee('Historical members', false)
            ->assertSee('Alpha Local', false)
            ->assertSee('Beta Vip', false)
            ->assertSee('Select all 2 matching filter', false)
            ->assertSee('Delete', false);

        $this->actingAs($admin)
            ->get(route('admin.historical-members.index', ['category' => HistoricalMember::CATEGORY_RETAIL_VIP]))
            ->assertOk()
            ->assertSee('Beta Vip', false)
            ->assertDontSee('Alpha Local', false);

        $this->actingAs($admin)
            ->get(route('admin.historical-members.index', ['plan_code' => 'HR-02']))
            ->assertOk()
            ->assertSee('Alpha Local', false)
            ->assertDontSee('Beta Vip', false);

        $member = HistoricalMember::query()->where('email', 'a@example.com')->first();
        $this->actingAs($admin)
            ->get(route('admin.historical-members.show', $member))
            ->assertOk()
            ->assertSee('Alpha Local', false)
            ->assertSee('HR-02', false);
    }

    public function test_admin_can_upload_csv_import(): void
    {
        Storage::fake('local');
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $file = UploadedFile::fake()->createWithContent('qb.csv', $this->sampleCsvContents());

        $this->actingAs($admin)
            ->post(route('admin.historical-members.import.store'), [
                'source' => 'upload',
                'csv' => $file,
            ])
            ->assertRedirect(route('admin.historical-members.index'))
            ->assertSessionHas('status');

        $this->assertSame(2, HistoricalMember::query()->count());
    }

    public function test_admin_can_delete_historical_member_and_purchases(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $member = HistoricalMember::create([
            'identity_key' => hash('sha256', 'email:delete.me@example.com'),
            'full_name' => 'Delete Me',
            'email' => 'delete.me@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'last_plan_code' => 'HR-02',
            'last_category' => HistoricalMember::CATEGORY_RETAIL_LOCAL,
            'portal_match' => 'none',
            'source' => 'quickbooks',
        ]);

        HistoricalMemberPurchase::create([
            'historical_member_id' => $member->id,
            'transaction_on' => now()->subYear()->toDateString(),
            'product_full_name' => 'HERO RETAIL:HR-02',
            'plan_code' => 'HR-02',
            'category' => HistoricalMember::CATEGORY_RETAIL_LOCAL,
            'amount' => 250,
            'fingerprint' => hash('sha256', 'delete-me-purchase'),
        ]);

        $this->actingAs($admin)
            ->from(route('admin.historical-members.index', ['q' => 'Delete']))
            ->delete(route('admin.historical-members.destroy', $member))
            ->assertRedirect(route('admin.historical-members.index', ['q' => 'Delete']))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('historical_members', ['id' => $member->id]);
        $this->assertDatabaseMissing('historical_member_purchases', ['historical_member_id' => $member->id]);
    }

    public function test_dispatch_cannot_delete_historical_member(): void
    {
        $dispatch = User::factory()->create();
        $dispatch->assignRole('dispatch');

        $member = HistoricalMember::create([
            'identity_key' => hash('sha256', 'email:keep.me@example.com'),
            'full_name' => 'Keep Me',
            'email' => 'keep.me@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'portal_match' => 'none',
            'source' => 'quickbooks',
        ]);

        $this->actingAs($dispatch)
            ->delete(route('admin.historical-members.destroy', $member))
            ->assertForbidden();

        $this->assertDatabaseHas('historical_members', ['id' => $member->id]);
    }
}
