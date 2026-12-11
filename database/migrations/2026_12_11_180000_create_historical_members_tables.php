<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('historical_members', function (Blueprint $table) {
            $table->id();
            $table->string('identity_key', 64)->unique();
            $table->string('full_name')->nullable();
            $table->string('email')->nullable()->index();
            $table->string('phone', 60)->nullable();
            $table->string('company_name')->nullable();
            $table->string('sales_rep', 120)->nullable();
            $table->boolean('deleted_in_quickbooks')->default(false);
            $table->string('status', 40)->default('inactive')->index(); // inactive | reactivated
            $table->string('last_plan_code', 40)->nullable()->index();
            $table->string('last_product')->nullable();
            $table->string('last_category', 40)->nullable()->index(); // retail_local, retail_vip, small_business, corporate, other
            $table->decimal('last_amount', 12, 2)->nullable();
            $table->date('first_purchase_on')->nullable()->index();
            $table->date('last_purchase_on')->nullable()->index();
            $table->unsignedInteger('transaction_count')->default(0);
            $table->unsignedInteger('membership_transaction_count')->default(0);
            $table->json('previous_plan_codes')->nullable();
            $table->json('categories_seen')->nullable();
            $table->foreignId('matched_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('portal_match', 40)->nullable(); // linked_existing | none | no_email
            $table->string('import_batch', 64)->nullable()->index();
            $table->string('source', 40)->default('quickbooks');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['email']);
        });

        // Allow multiple null emails: drop unique on email if DB can't do partial unique easily.
        // MySQL unique allows multiple NULLs, so this is fine.

        Schema::create('historical_member_purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('historical_member_id')->constrained('historical_members')->cascadeOnDelete();
            $table->date('transaction_on')->nullable()->index();
            $table->string('product_full_name')->nullable();
            $table->string('plan_code', 40)->nullable()->index();
            $table->string('category', 40)->nullable()->index();
            $table->text('description')->nullable();
            $table->decimal('quantity', 12, 2)->nullable();
            $table->decimal('sales_price', 12, 2)->nullable();
            $table->decimal('amount', 12, 2)->nullable();
            $table->decimal('balance', 12, 2)->nullable();
            $table->string('sales_rep', 120)->nullable();
            $table->string('fingerprint', 64)->nullable();
            $table->timestamps();

            $table->unique(['historical_member_id', 'fingerprint']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_member_purchases');
        Schema::dropIfExists('historical_members');
    }
};
