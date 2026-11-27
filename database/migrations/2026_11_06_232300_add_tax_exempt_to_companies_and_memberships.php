<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->boolean('tax_exempt')->default(false)->after('billing_email');
            $table->timestamp('tax_exempt_set_at')->nullable()->after('tax_exempt');
            $table->foreignId('tax_exempt_set_by')->nullable()->after('tax_exempt_set_at')->constrained('users')->nullOnDelete();
            $table->string('tax_exempt_note', 255)->nullable()->after('tax_exempt_set_by');
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->boolean('tax_exempt')->default(false)->after('status');
            $table->timestamp('tax_exempt_set_at')->nullable()->after('tax_exempt');
            $table->foreignId('tax_exempt_set_by')->nullable()->after('tax_exempt_set_at')->constrained('users')->nullOnDelete();
            $table->string('tax_exempt_note', 255)->nullable()->after('tax_exempt_set_by');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tax_exempt_set_by');
            $table->dropColumn(['tax_exempt', 'tax_exempt_set_at', 'tax_exempt_note']);
        });

        Schema::table('memberships', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tax_exempt_set_by');
            $table->dropColumn(['tax_exempt', 'tax_exempt_set_at', 'tax_exempt_note']);
        });
    }
};
