<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_payments', function (Blueprint $table) {
            $table->string('receipt_path')->nullable()->after('provider_reference');
            $table->string('payment_notes', 500)->nullable()->after('receipt_path');
        });
    }

    public function down(): void
    {
        Schema::table('company_payments', function (Blueprint $table) {
            $table->dropColumn(['receipt_path', 'payment_notes']);
        });
    }
};
