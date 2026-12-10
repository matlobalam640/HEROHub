<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('organization_enrollment_requests', function (Blueprint $table) {
            $table->string('payment_preference', 16)->nullable()->after('authorized'); // card | wire
            $table->index('payment_preference');
        });
    }

    public function down(): void
    {
        Schema::table('organization_enrollment_requests', function (Blueprint $table) {
            $table->dropIndex(['payment_preference']);
            $table->dropColumn('payment_preference');
        });
    }
};
