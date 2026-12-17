<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyEmployeeDraft;
use App\Models\Member;
use App\Models\Membership;
use App\Models\MembershipCoverageProfile;
use App\Support\MembershipNumberGenerator;
use Carbon\Carbon;
use Illuminate\Support\Str;

class CompanyEmployeeProvisionService
{
    public function __construct(
        private readonly MembershipNumberGenerator $membershipNumberGenerator = new MembershipNumberGenerator(),
        private readonly CompanyBillingService $billingService = new CompanyBillingService(),
        private readonly MembershipLifecycleService $lifecycle = new MembershipLifecycleService(),
    ) {}

    /**
     * Create loginless memberships for pending drafts.
     * Seat payment/sponsorship is recorded, but coverage stays Pending Enrollment
     * until the employee submits their private enrollment form.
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
            $membershipNumber = $this->membershipNumberGenerator->nextImportNumber();
            $plan = $draft->plan;
            $interval = strtolower((string) ($draft->billing_interval ?? $plan?->billing_interval ?? 'yearly'));
            $isShortTerm = (int) ($plan?->coverage_days ?? 0) > 0
                || in_array($interval, ['onetime', 'one_time'], true);

            $membership = Membership::create([
                'membership_number' => $membershipNumber,
                'plan_id' => $draft->plan_id,
                'account_user_id' => null,
                'company_id' => $company->id,
                'partner_id' => null,
                'coverage_starts_on' => null,
                'coverage_ends_on' => null,
                'auto_renew' => ! $isShortTerm,
                'status' => Membership::STATUS_PENDING_ENROLLMENT,
                'billing_provider' => 'company',
                'payment_billing_interval' => $interval,
            ]);

            $this->lifecycle->markPaid($membership);

            $email = strtolower(trim((string) ($draft->email ?? '')));

            Member::create([
                'membership_id' => $membership->id,
                'is_primary' => true,
                'first_name' => $draft->first_name,
                'last_name' => $draft->last_name,
                'date_of_birth' => $draft->date_of_birth?->toDateString(),
                'phone' => $draft->phone,
                'email' => $email !== '' ? $email : null,
                'position' => $draft->position,
                'duty_station' => $draft->duty_station,
                'qr_token' => (string) Str::uuid(),
            ]);

            if ($draft->arrival_date) {
                MembershipCoverageProfile::query()->updateOrCreate(
                    ['membership_id' => $membership->id],
                    ['preferred_coverage_start_date' => Carbon::parse($draft->arrival_date)->toDateString()]
                );
            }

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
