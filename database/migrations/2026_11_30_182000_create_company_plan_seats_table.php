<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_plan_seats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->string('billing_interval', 16)->default('yearly'); // monthly|yearly|onetime
            $table->unsignedInteger('purchased_qty')->default(0);
            $table->unsignedInteger('used_qty')->default(0);
            $table->foreignId('source_enrollment_request_id')->nullable()->constrained('organization_enrollment_requests')->nullOnDelete();
            $table->foreignId('source_payment_id')->nullable()->constrained('company_payments')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'plan_id', 'billing_interval'], 'company_plan_seats_unique');
            $table->index(['company_id', 'billing_interval']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_plan_seats');
    }
};
