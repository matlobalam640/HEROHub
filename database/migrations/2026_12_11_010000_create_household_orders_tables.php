<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('household_orders', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->string('status', 32)->default('draft')->index(); // draft|awaiting_payment|paid|cancelled
            $table->string('payer_first_name');
            $table->string('payer_last_name');
            $table->string('payer_email');
            $table->string('payer_phone', 40)->nullable();
            $table->foreignId('account_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_method', 32)->nullable(); // usa_payments|manual|email_link
            $table->string('payment_status', 32)->default('unpaid')->index();
            $table->string('payment_provider', 32)->nullable();
            $table->string('payment_reference')->nullable();
            $table->string('payment_link_token', 80)->nullable()->unique();
            $table->timestamp('payment_link_expires_at')->nullable();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->boolean('tax_exempt')->default(false);
            $table->timestamp('tax_exempt_set_at')->nullable();
            $table->foreignId('tax_exempt_set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('household_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('household_order_id')->constrained('household_orders')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->foreignId('plan_id')->constrained('plans')->restrictOnDelete();
            $table->string('billing_interval', 16)->default('yearly'); // monthly|yearly|onetime
            $table->unsignedInteger('qty')->default(1);
            $table->boolean('auto_renew')->default(true);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->json('covered_people')->nullable();
            $table->foreignId('membership_id')->nullable()->constrained('memberships')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->foreignId('household_order_id')
                ->nullable()
                ->after('partner_id')
                ->constrained('household_orders')
                ->nullOnDelete();
            $table->index('household_order_id');
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropConstrainedForeignId('household_order_id');
        });
        Schema::dropIfExists('household_order_lines');
        Schema::dropIfExists('household_orders');
    }
};
