<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Delete every organization enrollment lead (admin request).
     */
    public function up(): void
    {
        if (! Schema::hasTable('organization_enrollment_requests')) {
            return;
        }

        $ids = DB::table('organization_enrollment_requests')->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }

        $idList = $ids->all();

        DB::transaction(function () use ($idList) {
            if (Schema::hasTable('partner_sales')
                && Schema::hasColumn('partner_sales', 'organization_enrollment_request_id')) {
                DB::table('partner_sales')
                    ->whereIn('organization_enrollment_request_id', $idList)
                    ->delete();
            }

            if (Schema::hasTable('company_plan_seats')
                && Schema::hasColumn('company_plan_seats', 'source_enrollment_request_id')) {
                DB::table('company_plan_seats')
                    ->whereIn('source_enrollment_request_id', $idList)
                    ->update(['source_enrollment_request_id' => null]);
            }

            DB::table('organization_enrollment_requests')
                ->whereIn('id', $idList)
                ->delete();
        });
    }

    public function down(): void
    {
        // Irreversible data cleanup.
    }
};
