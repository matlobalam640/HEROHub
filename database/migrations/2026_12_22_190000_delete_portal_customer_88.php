<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove portal customer 88. The live account has no memberships,
     * household orders, or owned companies.
     */
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        $userId = 88;
        $user = DB::table('users')->where('id', $userId)->first();
        if (! $user) {
            return;
        }

        $roles = [];
        if (Schema::hasTable('model_has_roles') && Schema::hasTable('roles')) {
            $roles = DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.model_id', $userId)
                ->pluck('roles.name')
                ->all();
        }

        if ($roles !== ['customer']) {
            throw new RuntimeException('Refusing to delete user 88 because the account is not a customer-only login.');
        }

        $membershipCount = Schema::hasTable('memberships')
            ? DB::table('memberships')->where('account_user_id', $userId)->count()
            : 0;
        $orderCount = Schema::hasTable('household_orders')
            ? DB::table('household_orders')->where('account_user_id', $userId)->count()
            : 0;
        $companyCount = Schema::hasTable('companies')
            ? DB::table('companies')->where('owner_user_id', $userId)->count()
            : 0;

        if ($membershipCount > 0 || $orderCount > 0 || $companyCount > 0) {
            throw new RuntimeException('Refusing to delete user 88 because related membership, household, or company records now exist.');
        }

        DB::transaction(function () use ($userId, $user) {
            if (Schema::hasTable('model_has_roles')) {
                DB::table('model_has_roles')->where('model_id', $userId)->delete();
            }
            if (Schema::hasTable('model_has_permissions')) {
                DB::table('model_has_permissions')->where('model_id', $userId)->delete();
            }
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $userId)->delete();
            }
            if (Schema::hasTable('personal_access_tokens')) {
                DB::table('personal_access_tokens')
                    ->where('tokenable_id', $userId)
                    ->where('tokenable_type', 'App\\Models\\User')
                    ->delete();
            }
            if (Schema::hasTable('password_reset_tokens') && filled($user->email)) {
                DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            }

            DB::table('users')->where('id', $userId)->delete();
        });
    }

    public function down(): void
    {
        // Irreversible data deletion.
    }
};
