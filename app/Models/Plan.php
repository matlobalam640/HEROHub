<?php

namespace App\Models;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'category',
        'tier',
        'retail_subgroup',
        'sort_order',
        'coverage_days',
        'min_members',
        'max_members',
        'billing_interval',
        'commitment_months',
        'price',
        'price_monthly',
        'features',
        'ideal_for',
        'included_members',
        'addon_price_yearly',
        'currency',
        'active',
    ];

    protected $casts = [
        'features' => 'array',
        'price_monthly' => 'decimal:2',
        'addon_price_yearly' => 'decimal:2',
        'active' => 'boolean',
    ];

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function isBusinessCategory(): bool
    {
        return in_array($this->category ?? '', ['business', 'corporate'], true);
    }

    public function isRetailCategory(): bool
    {
        return ($this->category ?? '') === 'retail';
    }

    /**
     * Spec v2: Manager / Executive Individual & Family use private per-person enrollment invitations.
     * On-site and Mobile keep the existing workplace process (no new invite requirement).
     */
    public function requiresPrivateEnrollmentInvitation(): bool
    {
        if (! $this->isBusinessCategory()) {
            return false;
        }

        if ($this->isExcludedFromPrivateEnrollmentInvitation()) {
            return false;
        }

        $tier = strtolower((string) ($this->tier ?? ''));
        if (in_array($tier, ['manager', 'executive'], true)) {
            return true;
        }

        $code = strtoupper((string) ($this->code ?? ''));

        return (bool) preg_match('/^H[BC]-0[34]/', $code);
    }

    /**
     * Spec v2: Workplace On-site / Mobile are outside the private invitation flow.
     */
    public function isExcludedFromPrivateEnrollmentInvitation(): bool
    {
        if (! $this->isBusinessCategory()) {
            return false;
        }

        $tier = strtolower((string) ($this->tier ?? ''));
        if ($tier === 'workplace') {
            return true;
        }

        $code = strtoupper((string) ($this->code ?? ''));
        if ((bool) preg_match('/^H[BC]-0[12]/', $code)) {
            return true;
        }

        $name = strtolower((string) ($this->name ?? ''));

        return str_contains($name, 'on-site')
            || str_contains($name, 'onsite')
            || (str_contains($name, 'workplace') && str_contains($name, 'mobile'));
    }

    /**
     * USD amount for Stripe Checkout (plan change), or null if Stripe cannot charge this interval.
     * Only USD plans are supported for this path.
     */
    public function unitAmountUsdForStripePlanChange(string $interval): ?float
    {
        $interval = strtolower($interval);
        if (! in_array($interval, ['monthly', 'yearly'], true)) {
            return null;
        }

        if (strtoupper((string) ($this->currency ?? 'USD')) !== 'USD') {
            return null;
        }

        if ($interval === 'monthly') {
            // Prefer the explicit monthly list price (e.g. HR-02: price=$250/yr, price_monthly=$27).
            // Do not fall back to `price` for yearly catalog rows — that charged the annual amount monthly.
            if ((float) ($this->price_monthly ?? 0) > 0) {
                return round((float) $this->price_monthly, 2);
            }

            // For monthly-billed plans, `price` is the monthly amount.
            if ($this->billing_interval === 'monthly' && (float) ($this->price ?? 0) > 0) {
                return round((float) $this->price, 2);
            }

            return null;
        }

        if ($this->billing_interval === 'yearly' && (float) ($this->price ?? 0) > 0) {
            return round((float) $this->price, 2);
        }

        $monthly = (float) ($this->price ?? 0);
        if ($monthly > 0) {
            return round($monthly * 12, 2);
        }

        $fromMonthlyField = (float) ($this->price_monthly ?? 0);
        if ($fromMonthlyField > 0) {
            return round($fromMonthlyField * 12, 2);
        }

        return null;
    }

    /**
     * Retail family plans (e.g. Family up to 4) require the extended coverage application form.
     */
    public function requiresExtendedCoverageForm(): bool
    {
        return $this->coverageFormVariant() !== 'basic';
    }

    /**
     * @return 'basic'|'individual_plan'|'vip_10_day'|'vip_individual'|'family'
     */
    public function coverageFormVariant(): string
    {
        if ($this->allowsFamilyDependents() || (int) ($this->included_members ?? 0) >= 4) {
            return 'family';
        }

        if (($this->tier ?? '') === 'vip' && $this->retail_subgroup === '10_day') {
            return 'vip_10_day';
        }

        if (($this->tier ?? '') === 'vip') {
            return 'vip_individual';
        }

        if ($this->requiresIndividualPlanCoverageForm()) {
            return 'individual_plan';
        }

        return 'basic';
    }

    public function requiresIndividualPlanCoverageForm(): bool
    {
        if (($this->category ?? '') !== 'retail') {
            return false;
        }

        return in_array($this->retail_subgroup, ['10_day', '1_month', 'annual_individual'], true)
            && ($this->tier ?? 'local') !== 'vip';
    }

    public function requiresVip10DayCoverageForm(): bool
    {
        return $this->coverageFormVariant() === 'vip_10_day';
    }

    public function requiresVipIndividualCoverageForm(): bool
    {
        return $this->coverageFormVariant() === 'vip_individual';
    }

    public function coverageFormTitle(): string
    {
        if ($this->requiresVip10DayCoverageForm()) {
            return 'HERO 10 Day VIP Plan';
        }

        if ($this->requiresVipIndividualCoverageForm()) {
            return 'Individual Plan VIP';
        }

        if ($this->coverageFormVariant() === 'individual_plan') {
            return 'Individual Plan';
        }

        $included = (int) ($this->included_members ?? 0);

        if ($included >= 4) {
            $capacity = $this->householdMemberCapacity();
            if ($capacity === $included && $included > 4) {
                return 'Family of '.$included.' plan';
            }

            return 'Family up to '.$included.' plan';
        }

        if ($this->coverageFormVariant() === 'family') {
            return 'Family coverage plan';
        }

        return $this->name ?? 'Coverage plan';
    }

    /**
     * Retail (and similar) plans where the member may add household dependents in the customer portal.
     * Also includes Small Business / Corporate family packages used in household enrollments.
     */
    public function allowsFamilyDependents(): bool
    {
        if ($this->retail_subgroup === 'annual_family') {
            return true;
        }

        return $this->isBusinessCategory() && (int) ($this->included_members ?? 0) >= 4;
    }

    /**
     * B2B Manager/Executive Family plans that sell Family of 4/5/6 seat packages.
     */
    public function isOrganizationFamilyPlan(): bool
    {
        if (! $this->isBusinessCategory()) {
            return false;
        }

        return (int) ($this->included_members ?? 0) >= 4
            && (int) ($this->max_members ?? 0) >= 5
            && (float) ($this->addon_price_yearly ?? 0) > 0;
    }

    /**
     * Separate Family of 5 / Family of 6 catalog rows (HB-04B-5, HC-04B-6, …).
     */
    public function isOrganizationFamilySizeVariant(): bool
    {
        if (! $this->isBusinessCategory()) {
            return false;
        }

        $code = strtoupper((string) ($this->code ?? ''));

        return (bool) preg_match('/^H[BC]-04B-[56]$/', $code);
    }

    /**
     * Executive Family up to 4 has its own Family of 5 and Family of 6 cards.
     * Those larger households are selected on those cards, not on the up-to-4 card.
     */
    public function usesSeparateExecutiveFamilySizeCards(): bool
    {
        $code = strtoupper((string) ($this->code ?? ''));

        return in_array($code, ['HB-04B', 'HC-04B'], true);
    }

    /**
     * Supported family seat sizes for organization enrollment.
     * Manager Family still offers 4, 5, and 6 on one card.
     * Executive Family up to 4 offers only its included size.
     *
     * @return list<int>
     */
    public function organizationFamilySizes(): array
    {
        if (! $this->isOrganizationFamilyPlan()) {
            return [];
        }

        $included = max(4, (int) $this->included_members);

        if ($this->usesSeparateExecutiveFamilySizeCards()) {
            return [$included];
        }

        $max = max($included, min(6, (int) ($this->max_members ?: 6)));

        return range($included, $max);
    }

    /**
     * Unit price for one family seat package of the given size (yearly/monthly/onetime).
     * Family of 4 = base; of 5/6 = base + addon × extra members.
     */
    public function unitPriceForFamilySize(int $familySize, string $interval = 'yearly'): float
    {
        $interval = strtolower($interval);
        $baseYearly = (float) ($this->price ?: (($this->price_monthly ?? 0) * 12));
        $baseMonthly = (float) ($this->price_monthly ?: $this->price);
        $included = max(1, (int) ($this->included_members ?: 4));
        $extra = max(0, $familySize - $included);
        $addonYearly = (float) ($this->addon_price_yearly ?? 0);

        if ($interval === 'monthly') {
            $addonMonthly = $addonYearly > 0 ? round($addonYearly / 12, 2) : 0.0;

            return round($baseMonthly + ($extra * $addonMonthly), 2);
        }

        // yearly + onetime use the annual list price.
        return round($baseYearly + ($extra * $addonYearly), 2);
    }

    public function familySizeLabel(int $familySize): string
    {
        $included = max(4, (int) ($this->included_members ?: 4));
        if ($familySize <= $included) {
            return 'Family of up to '.$included;
        }

        return 'Family of '.$familySize;
    }

    /**
     * Total people covered on a household plan (primary member + dependents).
     * Uses plan maximum when set (e.g. 6 with paid add-ons).
     */
    public function householdMemberCapacity(): int
    {
        $max = (int) ($this->max_members ?? 0);
        if ($max > 0) {
            return $max;
        }

        return $this->includedMemberCapacity();
    }

    /**
     * People included in the base plan price (e.g. Family up to 4).
     */
    public function includedMemberCapacity(): int
    {
        $included = (int) ($this->included_members ?? 0);

        return $included > 0 ? $included : 4;
    }

    /**
     * Dependents included in the base plan (excludes primary member).
     */
    public function includedDependentLimit(): int
    {
        return max($this->includedMemberCapacity() - 1, 0);
    }

    /**
     * Maximum household dependents the primary member may add (excludes visitors).
     */
    public function householdDependentLimit(): int
    {
        return max($this->householdMemberCapacity() - 1, 0);
    }

    /**
     * Coverage end date from a start date (arrival / activation).
     * Short-term / one-time plans with coverage_days use that length; otherwise monthly or yearly.
     */
    public function coverageEndDateFrom(CarbonInterface|string $start, ?string $checkoutInterval = null): CarbonInterface
    {
        $startDay = Carbon::parse($start)->startOfDay();
        $interval = strtolower((string) ($checkoutInterval ?? $this->billing_interval ?? 'yearly'));
        $coverageDays = (int) ($this->coverage_days ?? 0);

        if ($coverageDays > 0 && (
            $this->billing_interval === 'one_time'
            || in_array($interval, ['onetime', 'one_time'], true)
        )) {
            return $startDay->copy()->addDays($coverageDays);
        }

        if (in_array($interval, ['monthly', 'month'], true) || $this->billing_interval === 'monthly') {
            return $startDay->copy()->addMonth();
        }

        return $startDay->copy()->addYear();
    }

    /**
     * Primary list price line for catalog cards.
     */
    public function catalogPrimaryPriceLine(): string
    {
        if ($this->billing_interval === 'yearly' && $this->price_monthly && (float) $this->price_monthly > 0) {
            return '$'.number_format((float) $this->price, 2).' / year · $'.number_format((float) $this->price_monthly, 2).' / month';
        }

        if ($this->billing_interval === 'one_time' && $this->coverage_days) {
            return '$'.number_format((float) $this->price, 2).' — '.$this->coverage_days.'-day coverage';
        }

        if ($this->billing_interval === 'monthly' && $this->price) {
            return '$'.number_format((float) $this->price, 2).' / month';
        }

        return $this->price ? '$'.number_format((float) $this->price, 2) : '—';
    }

    /**
     * Formatted USD amount for the monthly subscribe button (list pricing from catalog).
     */
    public function checkoutMonthlyButtonPriceLabel(): ?string
    {
        if ((float) ($this->price_monthly ?? 0) > 0) {
            return '$'.number_format((float) $this->price_monthly, 2);
        }

        if ($this->billing_interval === 'monthly' && (float) ($this->price ?? 0) > 0) {
            return '$'.number_format((float) $this->price, 2);
        }

        return null;
    }

    /**
     * Formatted USD amount for the annual subscribe button (list pricing from catalog).
     */
    public function checkoutYearlyButtonPriceLabel(): ?string
    {
        if ($this->billing_interval === 'yearly' && (float) ($this->price ?? 0) > 0) {
            return '$'.number_format((float) $this->price, 2);
        }

        if ($this->billing_interval === 'one_time' && (float) ($this->price ?? 0) > 0) {
            return '$'.number_format((float) $this->price, 2);
        }

        return null;
    }

    /**
     * Retail plans grouped for catalog UI (dashboard / plans page).
     *
     * @return Collection<int, array{key: string, label: string, plans: Collection<int, Plan>}>
     */
    public static function retailCatalogSections(): Collection
    {
        $order = ['10_day', '1_month', 'annual_individual', 'annual_family'];
        $labels = [
            '10_day' => 'Short-term (10-Day) Plans',
            '1_month' => '1-Month Plans',
            'annual_individual' => 'Annual — Individual',
            'annual_family' => 'Annual — Family',
        ];

        $grouped = static::query()
            ->where('category', 'retail')
            ->whereNotNull('retail_subgroup')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get()
            ->groupBy('retail_subgroup');

        return collect($order)
            ->map(fn (string $key) => [
                'key' => $key,
                'label' => $labels[$key] ?? $key,
                'plans' => $grouped->get($key, collect()),
            ])
            ->filter(fn (array $section) => $section['plans']->isNotEmpty())
            ->values();
    }

    /**
     * Small business plans grouped for catalog UI.
     *
     * @return Collection<int, array{key: string, label: string, plans: Collection<int, Plan>}>
     */
    public static function smallBusinessCatalogSections(): Collection
    {
        return static::businessCatalogSectionsForCategory('business');
    }

    /**
     * Corporate plans grouped for catalog UI.
     *
     * @return Collection<int, array{key: string, label: string, plans: Collection<int, Plan>}>
     */
    public static function corporateCatalogSections(): Collection
    {
        return static::businessCatalogSectionsForCategory('corporate');
    }

    /**
     * @return Collection<int, array{key: string, label: string, plans: Collection<int, Plan>}>
     */
    private static function businessCatalogSectionsForCategory(string $category): Collection
    {
        $order = ['workplace', 'manager', 'executive'];
        $labels = [
            'workplace' => 'Workplace Coverage',
            'manager' => 'Manager Plans',
            'executive' => 'Executive Plans',
        ];

        $grouped = static::query()
            ->where('category', $category)
            ->whereNotNull('tier')
            ->orderBy('sort_order')
            ->orderBy('code')
            ->get()
            ->groupBy('tier');

        return collect($order)
            ->map(fn (string $key) => [
                'key' => $key,
                'label' => $labels[$key] ?? ucfirst($key),
                'plans' => $grouped->get($key, collect()),
            ])
            ->filter(fn (array $section) => $section['plans']->isNotEmpty())
            ->values();
    }

    /**
     * Short label for dispatch verification (retail vs business vs corporate).
     */
    public function dispatchMembershipTypeLabel(): string
    {
        return match ($this->category) {
            'retail' => 'Retail',
            'business' => 'Small business',
            'corporate' => 'Corporate',
            default => $this->category ? ucfirst((string) $this->category) : '—',
        };
    }

    /**
     * Human-readable coverage tier / subgroup for dispatch screens.
     */
    public function dispatchCoverageLevelLabel(): string
    {
        if ($this->retail_subgroup) {
            return match ($this->retail_subgroup) {
                '10_day' => 'Short-term (10-day)',
                '1_month' => '1-month',
                'annual_individual' => 'Annual — individual',
                'annual_family' => 'Annual — family',
                default => str_replace('_', ' ', (string) $this->retail_subgroup),
            };
        }

        if ($this->tier) {
            return match ($this->tier) {
                'workplace' => 'Workplace',
                'manager' => 'Manager',
                'executive' => 'Executive',
                default => ucfirst(str_replace('_', ' ', (string) $this->tier)),
            };
        }

        return $this->name ?: '—';
    }

    /**
     * Prefixed label for portal plan dropdowns, e.g.
     * Retail · Short-term (10-day) — VIP – Individual (HR-01AC)
     */
    public function portalSelectLabel(bool $withPrice = false): string
    {
        $coverage = $this->dispatchCoverageLevelLabel();
        $type = $this->dispatchMembershipTypeLabel();
        $prefixParts = array_values(array_filter([
            $type !== '—' ? $type : null,
            ($coverage && $coverage !== '—' && $coverage !== ($this->name ?: '')) ? $coverage : null,
        ]));

        $prefix = $prefixParts !== [] ? implode(' · ', $prefixParts).' — ' : '';
        $label = $prefix.($this->name ?: 'Plan').' ('.$this->code.')';

        if ($withPrice) {
            $price = $this->portalSelectPriceSuffix();
            if ($price !== null) {
                $label .= ' — '.$price;
            }
        }

        return $label;
    }

    /**
     * Normalized search blob for typeahead filtering in plan pickers.
     */
    public function portalSelectSearchText(): string
    {
        return mb_strtolower(trim(implode(' ', array_filter([
            $this->code,
            $this->name,
            $this->category,
            $this->tier,
            $this->retail_subgroup,
            $this->dispatchMembershipTypeLabel(),
            $this->dispatchCoverageLevelLabel(),
            'short term',
            'short-term',
            '10 day',
            '10-day',
        ]))));
    }

    /**
     * @return array{id: int, label: string, search: string, code: string}
     */
    public function toPortalSelectOption(bool $withPrice = false): array
    {
        return [
            'id' => (int) $this->id,
            'label' => $this->portalSelectLabel($withPrice),
            'search' => $this->portalSelectSearchText(),
            'code' => (string) $this->code,
        ];
    }

    public function portalSelectPriceSuffix(): ?string
    {
        if ((float) ($this->price ?? 0) > 0) {
            return '$'.number_format((float) $this->price, 2);
        }

        if ((float) ($this->price_monthly ?? 0) > 0) {
            return '$'.number_format((float) $this->price_monthly, 2).'/mo';
        }

        return null;
    }
}
