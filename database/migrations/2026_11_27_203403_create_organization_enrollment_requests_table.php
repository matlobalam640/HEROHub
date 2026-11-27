<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organization_enrollment_requests', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 32)->unique();
            $table->string('segment', 32); // small_business | corporate
            $table->string('status', 32)->default('submitted'); // submitted|in_review|converted|declined
            $table->string('company_name');
            $table->string('industry')->nullable();
            $table->string('contact_name');
            $table->string('contact_position')->nullable();
            $table->string('contact_email');
            $table->string('contact_phone')->nullable();
            $table->string('address')->nullable();
            $table->unsignedInteger('employee_count')->nullable();
            $table->string('billing_cycle', 16)->default('yearly'); // monthly|yearly
            $table->text('notes')->nullable();
            $table->json('plan_quantities')->nullable(); // [{plan_id,code,qty,unit_price}]
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('tax_amount', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->boolean('authorized')->default(false);
            $table->string('payment_token', 64)->nullable()->unique();
            $table->string('payment_status', 32)->default('unpaid'); // unpaid|paid|failed
            $table->string('payment_provider', 32)->nullable();
            $table->string('payment_reference')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('invoice_number')->nullable();
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('partner_assigned_at')->nullable();
            $table->foreignId('converted_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('converted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('converted_at')->nullable();
            $table->string('source', 64)->default('website');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->index(['status', 'segment']);
            $table->index('contact_email');
            $table->index('partner_id');
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->foreignId('partner_id')->nullable()->after('owner_user_id')->constrained('partners')->nullOnDelete();
            $table->timestamp('partner_assigned_at')->nullable()->after('partner_id');
        });

        Schema::table('partner_sales', function (Blueprint $table) {
            $table->string('sale_channel', 32)->default('retail')->after('partner_id'); // retail|small_business|corporate|website
            $table->foreignId('company_id')->nullable()->after('membership_id')->constrained('companies')->nullOnDelete();
            $table->foreignId('organization_enrollment_request_id')->nullable()->after('company_id')->constrained('organization_enrollment_requests')->nullOnDelete();
        });

        // Allow company/request-level commission rows without a membership.
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE partner_sales MODIFY membership_id BIGINT UNSIGNED NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE partner_sales ALTER COLUMN membership_id DROP NOT NULL');
        }
        // SQLite (CI): leave column as-is; tests do not require nullable membership_id here.
    }

    public function down(): void
    {
        Schema::table('partner_sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('organization_enrollment_request_id');
            $table->dropConstrainedForeignId('company_id');
            $table->dropColumn('sale_channel');
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE partner_sales MODIFY membership_id BIGINT UNSIGNED NOT NULL');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE partner_sales ALTER COLUMN membership_id SET NOT NULL');
        }

        Schema::table('companies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('partner_id');
            $table->dropColumn('partner_assigned_at');
        });

        Schema::dropIfExists('organization_enrollment_requests');
    }
};
