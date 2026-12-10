<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove known testing org-enrollment leads. Keep West Indies Power & Renewables S.A.
     */
    public function up(): void
    {
        if (! Schema::hasTable('organization_enrollment_requests')) {
            return;
        }

        $references = [
            'OER-MAHLB3H4JC', // halo
            'OER-3D84QXZOAK', // Zoftie Wire E2E
            'OER-PIBJTGGK7J', // Zoftie Solutions Wire Test
            'OER-8IZ0XYG7QA', // Zoftie Solutions
        ];

        $ids = DB::table('organization_enrollment_requests')
            ->whereIn('reference', $references)
            ->where('company_name', '!=', 'West Indies Power & Renewables S.A.')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        if (Schema::hasTable('partner_sales') && Schema::hasColumn('partner_sales', 'organization_enrollment_request_id')) {
            DB::table('partner_sales')
                ->whereIn('organization_enrollment_request_id', $ids->all())
                ->delete();
        }

        if (Schema::hasTable('company_plan_seats') && Schema::hasColumn('company_plan_seats', 'source_enrollment_request_id')) {
            DB::table('company_plan_seats')
                ->whereIn('source_enrollment_request_id', $ids->all())
                ->update(['source_enrollment_request_id' => null]);
        }

        DB::table('organization_enrollment_requests')
            ->whereIn('id', $ids->all())
            ->delete();
    }

    public function down(): void
    {
        // Irreversible data cleanup.
    }
};
