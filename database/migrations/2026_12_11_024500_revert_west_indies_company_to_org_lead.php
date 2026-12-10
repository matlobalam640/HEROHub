<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Undo convert-to-invoice for West Indies Power & Renewables S.A.
     * Restores the organization enrollment lead so staff can convert again.
     */
    public function up(): void
    {
        if (! Schema::hasTable('organization_enrollment_requests') || ! Schema::hasTable('companies')) {
            return;
        }

        $lead = DB::table('organization_enrollment_requests')
            ->where('company_name', 'West Indies Power & Renewables S.A.')
            ->orderByDesc('id')
            ->first();

        if (! $lead) {
            return;
        }

        $companyId = $lead->converted_company_id
            ? (int) $lead->converted_company_id
            : null;

        if (! $companyId && filled($lead->invoice_number) && str_starts_with((string) $lead->invoice_number, 'ORG-')) {
            // Fallback: ORG-{companyId}-{timestamp}
            $parts = explode('-', (string) $lead->invoice_number);
            if (isset($parts[1]) && ctype_digit($parts[1])) {
                $companyId = (int) $parts[1];
            }
        }

        if (! $companyId) {
            $companyId = DB::table('companies')
                ->where('name', 'West Indies Power & Renewables S.A.')
                ->value('id');
            $companyId = $companyId ? (int) $companyId : null;
        }

        DB::transaction(function () use ($lead, $companyId) {
            if (Schema::hasTable('partner_sales') && Schema::hasColumn('partner_sales', 'organization_enrollment_request_id')) {
                DB::table('partner_sales')
                    ->where('organization_enrollment_request_id', $lead->id)
                    ->delete();
            }

            if ($companyId) {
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

                if (Schema::hasTable('memberships')) {
                    $membershipIds = DB::table('memberships')
                        ->where('company_id', $companyId)
                        ->pluck('id');

                    if ($membershipIds->isNotEmpty()) {
                        if (Schema::hasTable('members')) {
                            DB::table('members')->whereIn('membership_id', $membershipIds->all())->delete();
                        }
                        if (Schema::hasTable('member_dependents')) {
                            DB::table('member_dependents')->whereIn('membership_id', $membershipIds->all())->delete();
                        }
                        if (Schema::hasTable('membership_coverage_profiles')) {
                            DB::table('membership_coverage_profiles')->whereIn('membership_id', $membershipIds->all())->delete();
                        }
                        DB::table('memberships')->whereIn('id', $membershipIds->all())->delete();
                    }
                }

                if (Schema::hasTable('partner_sales') && Schema::hasColumn('partner_sales', 'company_id')) {
                    DB::table('partner_sales')->where('company_id', $companyId)->delete();
                }

                // Clear lead FK before deleting company (safety if nullOnDelete is absent locally).
                DB::table('organization_enrollment_requests')
                    ->where('id', $lead->id)
                    ->update([
                        'converted_company_id' => null,
                        'updated_at' => now(),
                    ]);

                DB::table('companies')->where('id', $companyId)->delete();
            }

            DB::table('organization_enrollment_requests')
                ->where('id', $lead->id)
                ->update([
                    'status' => 'in_review',
                    'payment_status' => 'awaiting_wire',
                    'invoice_number' => null,
                    'converted_company_id' => null,
                    'converted_by' => null,
                    'converted_at' => null,
                    'payment_provider' => null,
                    'payment_reference' => null,
                    'paid_at' => null,
                    'updated_at' => now(),
                ]);
        });
    }

    public function down(): void
    {
        // Irreversible data repair.
    }
};
