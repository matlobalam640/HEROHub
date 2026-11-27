<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->string('enrollment_payment_method', 40)->nullable()->after('billing_provider');
            $table->decimal('payment_base_amount', 10, 2)->nullable()->after('enrollment_payment_method');
            $table->decimal('payment_tax_amount', 10, 2)->nullable()->after('payment_base_amount');
            $table->decimal('payment_total_amount', 10, 2)->nullable()->after('payment_tax_amount');
            $table->string('payment_billing_interval', 20)->nullable()->after('payment_total_amount');
            $table->string('payment_link_token', 80)->nullable()->unique()->after('payment_billing_interval');
            $table->timestamp('payment_link_expires_at')->nullable()->after('payment_link_token');
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropColumn([
                'enrollment_payment_method',
                'payment_base_amount',
                'payment_tax_amount',
                'payment_total_amount',
                'payment_billing_interval',
                'payment_link_token',
                'payment_link_expires_at',
            ]);
        });
    }
};
