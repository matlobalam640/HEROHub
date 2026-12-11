<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('household_orders', function (Blueprint $table) {
            $table->string('payer_type', 20)->default('individual')->after('payer_phone');
            $table->string('payer_company_name')->nullable()->after('payer_type');
        });
    }

    public function down(): void
    {
        Schema::table('household_orders', function (Blueprint $table) {
            $table->dropColumn(['payer_type', 'payer_company_name']);
        });
    }
};
