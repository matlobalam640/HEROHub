<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('billing_contact_first_name', 80)->nullable()->after('billing_email');
            $table->string('billing_contact_last_name', 80)->nullable()->after('billing_contact_first_name');
            $table->string('billing_phone', 40)->nullable()->after('billing_contact_last_name');
            $table->string('billing_state', 80)->nullable()->after('city');
            $table->string('billing_card_last4', 4)->nullable()->after('billing_subscription_id');
            $table->string('billing_card_exp', 7)->nullable()->after('billing_card_last4');
            $table->string('billing_card_brand', 40)->nullable()->after('billing_card_exp');
            $table->timestamp('billing_card_updated_at')->nullable()->after('billing_card_brand');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn([
                'billing_contact_first_name',
                'billing_contact_last_name',
                'billing_phone',
                'billing_state',
                'billing_card_last4',
                'billing_card_exp',
                'billing_card_brand',
                'billing_card_updated_at',
            ]);
        });
    }
};
