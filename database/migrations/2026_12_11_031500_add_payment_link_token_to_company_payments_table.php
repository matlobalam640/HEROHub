<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_payments', function (Blueprint $table) {
            $table->string('payment_link_token', 80)->nullable()->unique()->after('due_at');
            $table->timestamp('payment_link_expires_at')->nullable()->after('payment_link_token');
        });
    }

    public function down(): void
    {
        Schema::table('company_payments', function (Blueprint $table) {
            $table->dropColumn(['payment_link_token', 'payment_link_expires_at']);
        });
    }
};
