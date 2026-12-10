<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PortalListingOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::findOrCreate('admin', 'web');
        Role::findOrCreate('customer', 'web');
    }

    public function test_customer_listing_orders_newest_created_first(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $older = User::factory()->create([
            'name' => 'Older Customer',
            'email' => 'older@example.test',
            'created_at' => now()->subDays(2),
        ]);
        $older->assignRole('customer');

        $newer = User::factory()->create([
            'name' => 'Newer Customer',
            'email' => 'newer@example.test',
            'created_at' => now()->subHour(),
        ]);
        $newer->assignRole('customer');

        $html = $this->actingAs($admin)
            ->get(route('portal.coming-soon', ['page' => 'customers']))
            ->assertOk()
            ->getContent();

        $newerPos = strpos($html, 'Newer Customer');
        $olderPos = strpos($html, 'Older Customer');

        $this->assertNotFalse($newerPos);
        $this->assertNotFalse($olderPos);
        $this->assertLessThan($olderPos, $newerPos);
    }

    public function test_companies_index_orders_newest_created_first(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        Company::query()->create([
            'name' => 'Older Company',
            'created_at' => now()->subDays(3),
        ]);
        Company::query()->create([
            'name' => 'Newer Company',
            'created_at' => now()->subHour(),
        ]);

        $html = $this->actingAs($admin)
            ->get(route('admin.companies.index'))
            ->assertOk()
            ->getContent();

        $newerPos = strpos($html, 'Newer Company');
        $olderPos = strpos($html, 'Older Company');

        $this->assertNotFalse($newerPos);
        $this->assertNotFalse($olderPos);
        $this->assertLessThan($olderPos, $newerPos);
    }
}
