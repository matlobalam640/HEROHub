<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('company_employee_drafts')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE company_employee_drafts MODIFY email VARCHAR(255) NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE company_employee_drafts ALTER COLUMN email DROP NOT NULL');
        } elseif ($driver === 'sqlite') {
            // SQLite does not enforce NOT NULL changes the same way; leave as-is for tests.
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('company_employee_drafts')) {
            return;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement("UPDATE company_employee_drafts SET email = '' WHERE email IS NULL");
            DB::statement('ALTER TABLE company_employee_drafts MODIFY email VARCHAR(255) NOT NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement("UPDATE company_employee_drafts SET email = '' WHERE email IS NULL");
            DB::statement('ALTER TABLE company_employee_drafts ALTER COLUMN email SET NOT NULL');
        }
    }
};
