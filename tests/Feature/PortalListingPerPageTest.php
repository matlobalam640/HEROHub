<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\HistoricalMember;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalListingPerPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_companies_index_can_show_all_rows_on_one_page(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        for ($i = 1; $i <= 30; $i++) {
            $company = Company::query()->create([
                'name' => sprintf('PerPage Co %02d', $i),
            ]);
            $company->forceFill(['created_at' => now()->subMinutes($i)])->save();
        }

        $this->assertSame(30, Company::query()->count());

        $defaultHtml = $this->actingAs($admin)
            ->get(route('admin.companies.index'))
            ->assertOk()
            ->assertSee('Show', false)
            ->assertSee('per page', false)
            ->assertSee('Rows per page', false)
            ->assertSee('role="listbox"', false)
            ->getContent();

        $this->assertStringContainsString('PerPage Co 01', $defaultHtml);
        $this->assertStringNotContainsString('PerPage Co 30', $defaultHtml);

        $allHtml = $this->actingAs($admin)
            ->get(route('admin.companies.index', ['per_page' => 'all']))
            ->assertOk()
            ->assertSee('showing all', false)
            ->getContent();

        $this->assertStringContainsString('PerPage Co 01', $allHtml);
        $this->assertStringContainsString('PerPage Co 30', $allHtml);
    }

    public function test_historical_members_per_page_all_includes_full_filtered_set(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        for ($i = 1; $i <= 45; $i++) {
            HistoricalMember::create([
                'identity_key' => hash('sha256', 'email:member'.$i.'@example.com'),
                'full_name' => sprintf('Member %02d', $i),
                'email' => sprintf('member%02d@example.com', $i),
                'status' => HistoricalMember::STATUS_INACTIVE,
                'last_plan_code' => 'HR-02',
                'last_category' => HistoricalMember::CATEGORY_RETAIL_LOCAL,
                'last_purchase_on' => now()->subDays($i)->toDateString(),
                'portal_match' => 'none',
                'source' => 'quickbooks',
            ]);
        }

        $this->actingAs($admin)
            ->get(route('admin.historical-members.index', ['per_page' => 25]))
            ->assertOk()
            ->assertSee('Member 01', false)
            ->assertDontSee('Member 45', false);

        $html = $this->actingAs($admin)
            ->get(route('admin.historical-members.index', ['per_page' => 'all']))
            ->assertOk()
            ->assertSee('showing all', false)
            ->getContent();

        $this->assertStringContainsString('Member 01', $html);
        $this->assertStringContainsString('Member 45', $html);
    }

    public function test_invalid_per_page_falls_back_to_default(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Company::query()->create(['name' => 'Only Co']);

        $this->actingAs($admin)
            ->get(route('admin.companies.index', ['per_page' => 'drop_table']))
            ->assertOk()
            ->assertSee('Only Co', false)
            ->assertSee("value: '25'", false)
            ->assertSee("pick('25', '25')", false);
    }
}
