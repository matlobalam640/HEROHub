<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Idempotent: a prior deploy created historical_members then failed on a too-long index name.
        if (! Schema::hasTable('historical_members')) {
            Schema::create('historical_members', function (Blueprint $table) {
                $table->id();
                $table->string('identity_key', 64)->unique('hm_identity_key_unique');
                $table->string('full_name')->nullable();
                $table->string('email')->nullable();
                $table->string('phone', 60)->nullable();
                $table->string('company_name')->nullable();
                $table->string('sales_rep', 120)->nullable();
                $table->boolean('deleted_in_quickbooks')->default(false);
                $table->string('status', 40)->default('inactive')->index('hm_status_index');
                $table->string('last_plan_code', 40)->nullable()->index('hm_last_plan_code_index');
                $table->string('last_product')->nullable();
                $table->string('last_category', 40)->nullable()->index('hm_last_category_index');
                $table->decimal('last_amount', 12, 2)->nullable();
                $table->date('first_purchase_on')->nullable()->index('hm_first_purchase_on_index');
                $table->date('last_purchase_on')->nullable()->index('hm_last_purchase_on_index');
                $table->unsignedInteger('transaction_count')->default(0);
                $table->unsignedInteger('membership_transaction_count')->default(0);
                $table->json('previous_plan_codes')->nullable();
                $table->json('categories_seen')->nullable();
                $table->foreignId('matched_user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('portal_match', 40)->nullable();
                $table->string('import_batch', 64)->nullable()->index('hm_import_batch_index');
                $table->string('source', 40)->default('quickbooks');
                $table->text('notes')->nullable();
                $table->timestamps();

                // MySQL allows multiple NULLs on a UNIQUE column.
                $table->unique('email', 'hm_email_unique');
            });
        }

        if (! Schema::hasTable('historical_member_purchases')) {
            Schema::create('historical_member_purchases', function (Blueprint $table) {
                $table->id();
                $table->foreignId('historical_member_id')->constrained('historical_members')->cascadeOnDelete();
                $table->date('transaction_on')->nullable()->index('hm_purchases_txn_on_index');
                $table->string('product_full_name')->nullable();
                $table->string('plan_code', 40)->nullable()->index('hm_purchases_plan_code_index');
                $table->string('category', 40)->nullable()->index('hm_purchases_category_index');
                $table->text('description')->nullable();
                $table->decimal('quantity', 12, 2)->nullable();
                $table->decimal('sales_price', 12, 2)->nullable();
                $table->decimal('amount', 12, 2)->nullable();
                $table->decimal('balance', 12, 2)->nullable();
                $table->string('sales_rep', 120)->nullable();
                $table->string('fingerprint', 64)->nullable();
                $table->timestamps();

                // Keep under MySQL's 64-char identifier limit.
                $table->unique(['historical_member_id', 'fingerprint'], 'hm_purchases_member_fp_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('historical_member_purchases');
        Schema::dropIfExists('historical_members');
    }
};
