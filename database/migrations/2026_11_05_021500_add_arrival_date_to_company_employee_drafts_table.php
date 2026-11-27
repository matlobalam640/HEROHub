<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_employee_drafts', function (Blueprint $table) {
            $table->date('arrival_date')->nullable()->after('date_of_birth');
        });
    }

    public function down(): void
    {
        Schema::table('company_employee_drafts', function (Blueprint $table) {
            $table->dropColumn('arrival_date');
        });
    }
};
