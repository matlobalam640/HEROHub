<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_employee_drafts', function (Blueprint $table) {
            $table->string('payment_decision', 30)->default('needs_collect')->after('arrival_date');
            $table->string('invoice_reference', 80)->nullable()->after('payment_decision');
            $table->string('payment_source', 120)->nullable()->after('invoice_reference');
        });
    }

    public function down(): void
    {
        Schema::table('company_employee_drafts', function (Blueprint $table) {
            $table->dropColumn(['payment_decision', 'invoice_reference', 'payment_source']);
        });
    }
};
