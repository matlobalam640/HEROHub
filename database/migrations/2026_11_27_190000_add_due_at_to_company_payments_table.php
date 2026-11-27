<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('company_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('company_payments', 'due_at')) {
                $table->timestamp('due_at')->nullable()->after('paid_at');
                $table->index(['company_id', 'due_at']);
            }
        });
    }

    public function down(): void
    {
        Schema::table('company_payments', function (Blueprint $table) {
            if (Schema::hasColumn('company_payments', 'due_at')) {
                $table->dropIndex(['company_id', 'due_at']);
                $table->dropColumn('due_at');
            }
        });
    }
};
