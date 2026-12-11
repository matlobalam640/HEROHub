<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\HistoricalMember;
use App\Models\NewsletterCampaign;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PortalListingSortTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_companies_index_sorts_by_name_ascending(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Company::query()->create(['name' => 'Zebra Co', 'created_at' => now()->subDay()]);
        Company::query()->create(['name' => 'Alpha Co', 'created_at' => now()]);

        $html = $this->actingAs($admin)
            ->get(route('admin.companies.index', ['sort' => 'name', 'direction' => 'asc']))
            ->assertOk()
            ->assertSee('Sort by Company', false)
            ->getContent();

        $this->assertLessThan(
            strpos($html, 'Zebra Co'),
            strpos($html, 'Alpha Co')
        );
    }

    public function test_companies_index_rejects_invalid_sort_and_keeps_newest_first(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Company::query()->create(['name' => 'Older Co', 'created_at' => now()->subDays(2)]);
        Company::query()->create(['name' => 'Newer Co', 'created_at' => now()->subHour()]);

        $html = $this->actingAs($admin)
            ->get(route('admin.companies.index', ['sort' => 'drop_table', 'direction' => 'asc']))
            ->assertOk()
            ->getContent();

        $this->assertLessThan(
            strpos($html, 'Older Co'),
            strpos($html, 'Newer Co')
        );
    }

    public function test_historical_members_sort_by_name_and_preserve_with_filters(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        HistoricalMember::create([
            'identity_key' => hash('sha256', 'email:z@example.com'),
            'full_name' => 'Zulu Member',
            'email' => 'z@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'last_plan_code' => 'HR-02',
            'last_category' => HistoricalMember::CATEGORY_RETAIL_LOCAL,
            'last_purchase_on' => now()->subMonth()->toDateString(),
            'portal_match' => 'none',
            'source' => 'quickbooks',
        ]);
        HistoricalMember::create([
            'identity_key' => hash('sha256', 'email:a@example.com'),
            'full_name' => 'Alpha Member',
            'email' => 'a@example.com',
            'status' => HistoricalMember::STATUS_INACTIVE,
            'last_plan_code' => 'HR-02',
            'last_category' => HistoricalMember::CATEGORY_RETAIL_LOCAL,
            'last_purchase_on' => now()->subWeek()->toDateString(),
            'portal_match' => 'none',
            'source' => 'quickbooks',
        ]);

        $html = $this->actingAs($admin)
            ->get(route('admin.historical-members.index', [
                'sort' => 'name',
                'direction' => 'asc',
                'category' => HistoricalMember::CATEGORY_RETAIL_LOCAL,
            ]))
            ->assertOk()
            ->assertSee('sort=name', false)
            ->getContent();

        $this->assertLessThan(
            strpos($html, 'Zulu Member'),
            strpos($html, 'Alpha Member')
        );
    }

    public function test_newsletters_index_sorts_by_name(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        NewsletterCampaign::query()->create([
            'name' => 'Zebra Campaign',
            'subject' => 'Z',
            'locale' => 'en',
            'template_key' => 'welcome_back',
            'audience' => NewsletterCampaign::AUDIENCE_HISTORICAL_ALL,
            'html_body' => '<p>z</p>',
            'status' => NewsletterCampaign::STATUS_DRAFT,
            'created_by' => $admin->id,
        ]);
        NewsletterCampaign::query()->create([
            'name' => 'Alpha Campaign',
            'subject' => 'A',
            'locale' => 'en',
            'template_key' => 'welcome_back',
            'audience' => NewsletterCampaign::AUDIENCE_HISTORICAL_ALL,
            'html_body' => '<p>a</p>',
            'status' => NewsletterCampaign::STATUS_DRAFT,
            'created_by' => $admin->id,
        ]);

        $html = $this->actingAs($admin)
            ->get(route('admin.newsletters.index', ['sort' => 'name', 'direction' => 'asc']))
            ->assertOk()
            ->getContent();

        $this->assertLessThan(
            strpos($html, 'Zebra Campaign'),
            strpos($html, 'Alpha Campaign')
        );
    }

    public function test_listing_search_preserves_sort_params(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Company::query()->create(['name' => 'Searchable Co']);

        $this->actingAs($admin)
            ->get(route('admin.companies.index', [
                'q' => 'Searchable',
                'sort' => 'name',
                'direction' => 'asc',
            ]))
            ->assertOk()
            ->assertSee('name="sort"', false)
            ->assertSee('value="name"', false)
            ->assertSee('name="direction"', false)
            ->assertSee('value="asc"', false);
    }
}
