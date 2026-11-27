<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyEmployeeDraft;
use App\Models\Member;
use App\Models\Membership;
use App\Support\MembershipNumberGenerator;
use App\Support\PortalInvite;
use Carbon\Carbon;
use Illuminate\Support\Str;

class CompanyEmployeeProvisionService
{
    public function __construct(
        private readonly CompanyEmployeeCsvImportService $employeeImportService = new CompanyEmployeeCsvImportService(),
        private readonly MembershipNumberGenerator $membershipNumberGenerator = new MembershipNumberGenerator(),
        private readonly CompanyBillingService $billingService = new CompanyBillingService(),
    ) {}

    /**
     * Create portal users + memberships for pending drafts and send invites for new users.
     *
     * @param  list<int>|null  $draftIds  When set, only these pending drafts are provisioned.
     * @return array{provisioned: int, invited: int}
     */
    public function provisionPendingDrafts(Company $company, ?array $draftIds = null): array
    {
        $drafts = $company->pendingEmployeeDrafts()
            ->with('plan')
            ->when($draftIds !== null, fn ($query) => $query->whereIn('id', $draftIds))
            ->orderBy('id')
            ->get();
        $provisioned = 0;
        $invited = 0;

        foreach ($drafts as $draft) {
            [$user] = $this->employeeImportService->resolveOrCreateEmployeeUser(
                $draft->email,
                $draft->first_name,
                $draft->last_name,
            );

            $membershipNumber = $this->membershipNumberGenerator->nextImportNumber();
            $plan = $draft->plan;
            $starts = $draft->arrival_date
                ? Carbon::parse($draft->arrival_date)->startOfDay()
                : now()->startOfDay();
            $ends = $plan
                ? $plan->coverageEndDateFrom($starts, $draft->billing_interval)
                : $starts->copy()->addYear();
            $isShortTerm = (int) ($plan?->coverage_days ?? 0) > 0
                || in_array(strtolower((string) $draft->billing_interval), ['onetime', 'one_time'], true);

            $membership = Membership::create([
                'membership_number' => $membershipNumber,
                'plan_id' => $draft->plan_id,
                'account_user_id' => $user->id,
                'company_id' => $company->id,
                'partner_id' => null,
                'coverage_starts_on' => $starts->toDateString(),
                'coverage_ends_on' => $ends->toDateString(),
                'auto_renew' => ! $isShortTerm,
                'status' => 'active',
                'billing_provider' => 'company',
            ]);

            Member::create([
                'membership_id' => $membership->id,
                'is_primary' => true,
                'first_name' => $draft->first_name,
                'last_name' => $draft->last_name,
                'date_of_birth' => $draft->date_of_birth?->toDateString(),
                'phone' => $draft->phone,
                'email' => $draft->email,
                'qr_token' => (string) Str::uuid(),
            ]);

            $detailLines = [
                'Company: '.$company->name,
                'Membership #: '.$membershipNumber,
                'Plan: '.($plan?->name ?? '—'),
                'Coverage start: '.$starts->toDateString(),
                'Coverage end: '.$ends->toDateString(),
            ];
            if ($draft->arrival_date) {
                $detailLines[] = 'Arrival / plan start: '.$draft->arrival_date->toDateString();
            }

            // Always email temporary portal credentials (same pattern as HR company invite).
            PortalInvite::sendCredentialsInvite(
                user: $user,
                subject: 'Your HERO member portal invitation',
                headline: 'You have been enrolled by '.$company->name.'.',
                detailLines: $detailLines,
                issueNewPassword: true,
                actionLabel: 'Sign in to the portal',
            );
            $invited++;

            $draft->forceFill([
                'status' => CompanyEmployeeDraft::STATUS_PROVISIONED,
                'membership_id' => $membership->id,
            ])->save();

            $provisioned++;
        }

        $this->billingService->recalculate($company->fresh());

        return compact('provisioned', 'invited');
    }
}
