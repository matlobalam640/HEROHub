<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            if (! Schema::hasColumn('members', 'position')) {
                $table->string('position', 120)->nullable()->after('gender');
            }
            if (! Schema::hasColumn('members', 'duty_station')) {
                $table->string('duty_station', 160)->nullable()->after('position');
            }
        });

        Schema::table('company_employee_drafts', function (Blueprint $table) {
            if (! Schema::hasColumn('company_employee_drafts', 'position')) {
                $table->string('position', 120)->nullable()->after('phone');
            }
            if (! Schema::hasColumn('company_employee_drafts', 'duty_station')) {
                $table->string('duty_station', 160)->nullable()->after('position');
            }
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table) {
            if (Schema::hasColumn('members', 'duty_station')) {
                $table->dropColumn('duty_station');
            }
            if (Schema::hasColumn('members', 'position')) {
                $table->dropColumn('position');
            }
        });

        Schema::table('company_employee_drafts', function (Blueprint $table) {
            if (Schema::hasColumn('company_employee_drafts', 'duty_station')) {
                $table->dropColumn('duty_station');
            }
            if (Schema::hasColumn('company_employee_drafts', 'position')) {
                $table->dropColumn('position');
            }
        });
    }
};
