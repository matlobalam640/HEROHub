<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('status');
            $table->timestamp('enrollment_submitted_at')->nullable()->after('paid_at');
            $table->timestamp('activation_scheduled_at')->nullable()->after('enrollment_submitted_at');
            $table->timestamp('activated_at')->nullable()->after('activation_scheduled_at');
            $table->timestamp('enrollment_reminder_sent_at')->nullable()->after('activated_at');
            $table->unsignedTinyInteger('enrollment_reminder_count')->default(0)->after('enrollment_reminder_sent_at');
            $table->timestamp('activation_email_sent_at')->nullable()->after('enrollment_reminder_count');

            $table->index('status');
            $table->index('enrollment_submitted_at');
            $table->index('activation_scheduled_at');
        });
    }

    public function down(): void
    {
        Schema::table('memberships', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropIndex(['enrollment_submitted_at']);
            $table->dropIndex(['activation_scheduled_at']);
            $table->dropColumn([
                'paid_at',
                'enrollment_submitted_at',
                'activation_scheduled_at',
                'activated_at',
                'enrollment_reminder_sent_at',
                'enrollment_reminder_count',
                'activation_email_sent_at',
            ]);
        });
    }
};
