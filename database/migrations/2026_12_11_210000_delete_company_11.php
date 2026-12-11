<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove company id 11 from production (admin request).
     * Cascades related seats, payments, drafts, profiles, and memberships.
     */
    public function up(): void
    {
        if (! Schema::hasTable('companies')) {
            return;
        }

        $companyId = 11;
        $company = DB::table('companies')->where('id', $companyId)->first();
        if (! $company) {
            return;
        }

        DB::transaction(function () use ($companyId) {
            if (Schema::hasTable('organization_enrollment_requests')
                && Schema::hasColumn('organization_enrollment_requests', 'converted_company_id')) {
                DB::table('organization_enrollment_requests')
                    ->where('converted_company_id', $companyId)
                    ->update([
                        'converted_company_id' => null,
                        'updated_at' => now(),
                    ]);
            }

            if (Schema::hasTable('company_plan_seats')) {
                DB::table('company_plan_seats')->where('company_id', $companyId)->delete();
            }

            if (Schema::hasTable('company_payments')) {
                DB::table('company_payments')->where('company_id', $companyId)->delete();
            }

            if (Schema::hasTable('company_employee_drafts')) {
                DB::table('company_employee_drafts')->where('company_id', $companyId)->delete();
            }

            if (Schema::hasTable('company_enrollment_profiles')) {
                DB::table('company_enrollment_profiles')->where('company_id', $companyId)->delete();
            }

            if (Schema::hasTable('partner_sales') && Schema::hasColumn('partner_sales', 'company_id')) {
                DB::table('partner_sales')->where('company_id', $companyId)->delete();
            }

            if (Schema::hasTable('memberships')) {
                $membershipIds = DB::table('memberships')
                    ->where('company_id', $companyId)
                    ->pluck('id');

                if ($membershipIds->isNotEmpty()) {
                    $ids = $membershipIds->all();

                    if (Schema::hasTable('members')) {
                        DB::table('members')->whereIn('membership_id', $ids)->delete();
                    }
                    if (Schema::hasTable('member_dependents')) {
                        DB::table('member_dependents')->whereIn('membership_id', $ids)->delete();
                    }
                    if (Schema::hasTable('membership_coverage_profiles')) {
                        DB::table('membership_coverage_profiles')->whereIn('membership_id', $ids)->delete();
                    }

                    DB::table('memberships')->whereIn('id', $ids)->delete();
                }
            }

            DB::table('companies')->where('id', $companyId)->delete();
        });
    }

    public function down(): void
    {
        // Irreversible data deletion.
    }
};
