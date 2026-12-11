<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('memberships') && ! Schema::hasColumn('memberships', 'payment_discount_amount')) {
            Schema::table('memberships', function (Blueprint $table) {
                $table->decimal('payment_discount_amount', 10, 2)->nullable()->after('payment_base_amount');
            });
        }

        if (Schema::hasTable('household_orders') && ! Schema::hasColumn('household_orders', 'discount_amount')) {
            Schema::table('household_orders', function (Blueprint $table) {
                $table->decimal('discount_amount', 10, 2)->default(0)->after('subtotal');
            });
        }

        if (Schema::hasTable('company_payments') && ! Schema::hasColumn('company_payments', 'discount')) {
            Schema::table('company_payments', function (Blueprint $table) {
                $table->decimal('discount', 12, 2)->default(0)->after('subtotal');
            });
        }

        if (Schema::hasTable('companies') && ! Schema::hasColumn('companies', 'cart_discount_amount')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->decimal('cart_discount_amount', 12, 2)->nullable()->after('billing_per_employee_override');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('memberships') && Schema::hasColumn('memberships', 'payment_discount_amount')) {
            Schema::table('memberships', function (Blueprint $table) {
                $table->dropColumn('payment_discount_amount');
            });
        }

        if (Schema::hasTable('household_orders') && Schema::hasColumn('household_orders', 'discount_amount')) {
            Schema::table('household_orders', function (Blueprint $table) {
                $table->dropColumn('discount_amount');
            });
        }

        if (Schema::hasTable('company_payments') && Schema::hasColumn('company_payments', 'discount')) {
            Schema::table('company_payments', function (Blueprint $table) {
                $table->dropColumn('discount');
            });
        }

        if (Schema::hasTable('companies') && Schema::hasColumn('companies', 'cart_discount_amount')) {
            Schema::table('companies', function (Blueprint $table) {
                $table->dropColumn('cart_discount_amount');
            });
        }
    }
};
