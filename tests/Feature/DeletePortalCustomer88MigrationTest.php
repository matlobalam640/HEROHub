<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DeletePortalCustomer88MigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_deletes_customer_only_user_88(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create(['id' => 88]);
        $user->assignRole('customer');

        $migration = require database_path('migrations/2026_12_22_190000_delete_portal_customer_88.php');
        $migration->up();

        $this->assertDatabaseMissing('users', ['id' => 88]);
        $this->assertSame(0, DB::table('model_has_roles')->where('model_id', 88)->count());
    }

    public function test_migration_refuses_to_delete_when_user_88_is_not_customer_only(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $user = User::factory()->create(['id' => 88]);
        $user->assignRole('admin');

        $migration = require database_path('migrations/2026_12_22_190000_delete_portal_customer_88.php');

        $this->expectException(\RuntimeException::class);
        $migration->up();
    }
}
