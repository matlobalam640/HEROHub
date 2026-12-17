<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CompanyEnrollmentProfile;
use App\Models\HouseholdOrder;
use App\Models\Membership;
use App\Models\MembershipCoverageProfile;
use App\Models\OrganizationEnrollmentRequest;
use App\Support\ListingPerPage;
use App\Support\ListingSort;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EnrollmentDataController extends Controller
{
    public const TYPES = [
        'attention',
        'walk_in',
        'household',
        'org',
        'forms',
    ];

    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $type = (string) $request->query('type', 'attention');
        if (! in_array($type, self::TYPES, true)) {
            $type = 'attention';
        }

        $search = trim((string) $request->query('q', ''));
        $perPage = ListingPerPage::resolve($request, 25);

        return match ($type) {
            'walk_in' => $this->walkInIndex($request, $search, $perPage, $type),
            'household' => $this->householdIndex($request, $search, $perPage, $type),
            'org' => $this->orgIndex($request, $search, $perPage, $type),
            'forms' => $this->formsIndex($request, $search, $perPage, $type),
            default => $this->attentionIndex($request, $search, $perPage, $type),
        };
    }

    private function attentionIndex(Request $request, string $search, int $perPage, string $type): View
    {
        $walkIns = $this->walkInQuery($search)
            ->orderByDesc('updated_at')
            ->limit(15)
            ->get()
            ->map(fn (Membership $m) => $this->mapWalkIn($m));

        $households = $this->householdQuery($search, attentionOnly: true)
            ->orderByDesc('updated_at')
            ->limit(15)
            ->get()
            ->map(fn (HouseholdOrder $o) => $this->mapHousehold($o));

        $orgLeads = $this->orgQuery($search, unpaidOnly: true)
            ->orderByDesc('updated_at')
            ->limit(15)
            ->get()
            ->map(fn (OrganizationEnrollmentRequest $r) => $this->mapOrg($r));

        $coveragePending = Membership::query()
            ->with(['plan', 'accountUser'])
            ->whereNull('enrollment_submitted_at')
            ->whereNotNull('paid_at')
            ->whereIn('status', [
                Membership::STATUS_PENDING_ENROLLMENT,
                Membership::STATUS_PENDING_ACTIVATION,
            ])
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('membership_number', 'like', $like)
                        ->orWhereHas('accountUser', function ($user) use ($like) {
                            $user->where('name', 'like', $like)->orWhere('email', 'like', $like);
                        });
                });
            })
            ->orderByDesc('paid_at')
            ->limit(15)
            ->get()
            ->map(fn (Membership $m) => [
                'kind' => 'coverage_pending',
                'reference' => $m->membership_number,
                'party' => $m->accountUser?->name ?: '—',
                'email' => $m->accountUser?->email,
                'status' => $m->status,
                'detail' => $m->plan?->name,
                'amount' => $m->payment_total_amount,
                'updated_at' => $m->paid_at ?? $m->updated_at,
                'url' => route('portal.membership.show', $m),
            ]);

        $rows = $walkIns
            ->concat($households)
            ->concat($orgLeads)
            ->concat($coveragePending)
            ->sortByDesc(fn ($row) => optional($row['updated_at'])->timestamp ?? 0)
            ->values();

        return view('admin.enrollment-data.index', [
            'type' => $type,
            'search' => $search,
            'attentionRows' => $rows,
            'rows' => null,
            'listingSort' => null,
            'perPageDefault' => 25,
            'counts' => $this->tabCounts($search),
        ]);
    }

    private function walkInIndex(Request $request, string $search, int $perPage, string $type): View
    {
        $query = $this->walkInQuery($search);

        $listingSort = ListingSort::apply($query, $request, [
            'reference' => 'membership_number',
            'status' => 'status',
            'paid_at' => 'paid_at',
            'updated_at' => 'updated_at',
            'id' => 'id',
        ], 'updated_at', 'desc');

        $paginator = $query->paginate($perPage)->withQueryString();
        $rows = $paginator->getCollection()->map(fn (Membership $m) => $this->mapWalkIn($m));
        $paginator->setCollection($rows);

        return view('admin.enrollment-data.index', [
            'type' => $type,
            'search' => $search,
            'attentionRows' => null,
            'rows' => $paginator,
            'listingSort' => $listingSort,
            'perPageDefault' => 25,
            'counts' => $this->tabCounts($search),
        ]);
    }

    private function householdIndex(Request $request, string $search, int $perPage, string $type): View
    {
        $query = $this->householdQuery($search, attentionOnly: false);

        $listingSort = ListingSort::apply($query, $request, [
            'reference' => 'reference',
            'status' => 'status',
            'total' => 'total_amount',
            'updated_at' => 'updated_at',
            'id' => 'id',
        ], 'updated_at', 'desc');

        $paginator = $query->paginate($perPage)->withQueryString();
        $rows = $paginator->getCollection()->map(fn (HouseholdOrder $o) => $this->mapHousehold($o));
        $paginator->setCollection($rows);

        return view('admin.enrollment-data.index', [
            'type' => $type,
            'search' => $search,
            'attentionRows' => null,
            'rows' => $paginator,
            'listingSort' => $listingSort,
            'perPageDefault' => 25,
            'counts' => $this->tabCounts($search),
        ]);
    }

    private function orgIndex(Request $request, string $search, int $perPage, string $type): View
    {
        $query = $this->orgQuery($search, unpaidOnly: false);

        $listingSort = ListingSort::apply($query, $request, [
            'reference' => 'reference',
            'company' => 'company_name',
            'status' => 'status',
            'payment' => 'payment_status',
            'updated_at' => 'updated_at',
            'id' => 'id',
        ], 'updated_at', 'desc');

        $paginator = $query->paginate($perPage)->withQueryString();
        $rows = $paginator->getCollection()->map(fn (OrganizationEnrollmentRequest $r) => $this->mapOrg($r));
        $paginator->setCollection($rows);

        return view('admin.enrollment-data.index', [
            'type' => $type,
            'search' => $search,
            'attentionRows' => null,
            'rows' => $paginator,
            'listingSort' => $listingSort,
            'perPageDefault' => 25,
            'counts' => $this->tabCounts($search),
        ]);
    }

    private function formsIndex(Request $request, string $search, int $perPage, string $type): View
    {
        $coverage = MembershipCoverageProfile::query()
            ->with(['membership.plan', 'membership.accountUser'])
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->whereHas('membership', function ($m) use ($like) {
                    $m->where('membership_number', 'like', $like)
                        ->orWhereHas('accountUser', function ($user) use ($like) {
                            $user->where('name', 'like', $like)->orWhere('email', 'like', $like);
                        });
                });
            })
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(function (MembershipCoverageProfile $profile) {
                $m = $profile->membership;

                return [
                    'kind' => 'coverage_form',
                    'reference' => $m?->membership_number ?? '—',
                    'party' => $m?->accountUser?->name ?: '—',
                    'email' => $m?->accountUser?->email,
                    'status' => $m?->enrollment_submitted_at ? 'submitted' : 'draft',
                    'detail' => $m?->plan?->name,
                    'amount' => null,
                    'updated_at' => $profile->updated_at,
                    'url' => $m ? route('portal.membership.show', $m).'#enrollment-form' : null,
                ];
            });

        $companyForms = CompanyEnrollmentProfile::query()
            ->with('company')
            ->where(function ($q) {
                $q->whereNotNull('submitted_at')
                    ->orWhereNotNull('small_business_submitted_at');
            })
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('business_name', 'like', $like)
                        ->orWhere('contact_first_name', 'like', $like)
                        ->orWhere('contact_last_name', 'like', $like)
                        ->orWhereHas('company', fn ($c) => $c->where('name', 'like', $like)->orWhere('billing_email', 'like', $like));
                });
            })
            ->orderByDesc('updated_at')
            ->limit(100)
            ->get()
            ->map(function (CompanyEnrollmentProfile $profile) {
                $submitted = $profile->submitted_at ?? $profile->small_business_submitted_at;

                return [
                    'kind' => 'company_form',
                    'reference' => $profile->company?->name ?? ($profile->business_name ?: '—'),
                    'party' => trim(($profile->contact_first_name ?? '').' '.($profile->contact_last_name ?? '')) ?: '—',
                    'email' => $profile->company?->billing_email,
                    'status' => $submitted ? 'submitted' : 'draft',
                    'detail' => $profile->enrollment_kind ?: 'Company enrollment',
                    'amount' => null,
                    'updated_at' => $submitted ?? $profile->updated_at,
                    'url' => $profile->company_id
                        ? route('admin.companies.show', $profile->company).'#enrollment-form'
                        : null,
                ];
            });

        $merged = $coverage->concat($companyForms)
            ->sortByDesc(fn ($row) => optional($row['updated_at'])->timestamp ?? 0)
            ->values();

        $page = max(1, (int) $request->query('page', 1));
        $slice = $merged->slice(($page - 1) * $perPage, $perPage)->values();
        $paginator = new \Illuminate\Pagination\LengthAwarePaginator(
            $slice,
            $merged->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.enrollment-data.index', [
            'type' => $type,
            'search' => $search,
            'attentionRows' => null,
            'rows' => $paginator,
            'listingSort' => null,
            'perPageDefault' => 25,
            'counts' => $this->tabCounts($search),
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function tabCounts(string $search): array
    {
        return [
            'attention' => $this->walkInQuery($search)->count()
                + $this->householdQuery($search, attentionOnly: true)->count()
                + $this->orgQuery($search, unpaidOnly: true)->count(),
            'walk_in' => $this->walkInQuery($search)->count(),
            'household' => $this->householdQuery($search, attentionOnly: false)->count(),
            'org' => $this->orgQuery($search, unpaidOnly: false)->count(),
            'forms' => MembershipCoverageProfile::query()->count()
                + CompanyEnrollmentProfile::query()
                    ->where(function ($q) {
                        $q->whereNotNull('submitted_at')
                            ->orWhereNotNull('small_business_submitted_at');
                    })
                    ->count(),
        ];
    }

    private function walkInQuery(string $search)
    {
        return Membership::query()
            ->with(['plan', 'accountUser'])
            ->whereNull('company_id')
            ->where(function ($q) {
                $q->where(function ($unpaid) {
                    $unpaid->where('enrollment_payment_method', 'email_link')
                        ->whereNull('paid_at');
                })->orWhereIn('status', [
                    Membership::STATUS_PENDING_ENROLLMENT,
                    Membership::STATUS_INACTIVE,
                ]);
            })
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('membership_number', 'like', $like)
                        ->orWhereHas('accountUser', function ($user) use ($like) {
                            $user->where('name', 'like', $like)->orWhere('email', 'like', $like);
                        });
                });
            });
    }

    private function householdQuery(string $search, bool $attentionOnly)
    {
        return HouseholdOrder::query()
            ->with(['accountUser', 'createdBy'])
            ->when($attentionOnly, function ($q) {
                $q->whereIn('status', [
                    HouseholdOrder::STATUS_DRAFT,
                    HouseholdOrder::STATUS_AWAITING_PAYMENT,
                ]);
            }, function ($q) {
                $q->where('status', '!=', HouseholdOrder::STATUS_CANCELLED);
            })
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('reference', 'like', $like)
                        ->orWhere('payer_email', 'like', $like)
                        ->orWhere('payer_first_name', 'like', $like)
                        ->orWhere('payer_last_name', 'like', $like)
                        ->orWhere('payer_company_name', 'like', $like);
                });
            });
    }

    private function orgQuery(string $search, bool $unpaidOnly)
    {
        return OrganizationEnrollmentRequest::query()
            ->with('partner')
            ->when($unpaidOnly, function ($q) {
                $q->where(function ($inner) {
                    $inner->whereIn('payment_status', ['unpaid', 'failed', 'pending'])
                        ->orWhereNull('payment_status');
                });
            })
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.$search.'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('reference', 'like', $like)
                        ->orWhere('company_name', 'like', $like)
                        ->orWhere('contact_name', 'like', $like)
                        ->orWhere('contact_email', 'like', $like);
                });
            });
    }

    /**
     * @return array<string, mixed>
     */
    private function mapWalkIn(Membership $m): array
    {
        return [
            'kind' => 'walk_in',
            'reference' => $m->membership_number,
            'party' => $m->accountUser?->name ?: '—',
            'email' => $m->accountUser?->email,
            'status' => $m->paid_at ? $m->status : 'awaiting_payment',
            'detail' => $m->plan?->name,
            'amount' => $m->payment_total_amount,
            'updated_at' => $m->updated_at,
            'url' => route('portal.membership.show', $m),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapHousehold(HouseholdOrder $o): array
    {
        $url = in_array($o->status, [HouseholdOrder::STATUS_DRAFT, HouseholdOrder::STATUS_AWAITING_PAYMENT], true)
            ? route('admin.household-enrollment.edit', $o)
            : ($o->account_user_id
                ? route('portal.customers.show', $o->account_user_id)
                : route('admin.household-enrollment.index'));

        return [
            'kind' => 'household',
            'reference' => $o->reference,
            'party' => $o->payerFullName(),
            'email' => $o->payer_email,
            'status' => $o->status,
            'detail' => $o->isCompanyPayer() ? ($o->payer_company_name ?: 'Company payer') : 'Individual payer',
            'amount' => $o->total_amount,
            'updated_at' => $o->updated_at,
            'url' => $url,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mapOrg(OrganizationEnrollmentRequest $r): array
    {
        return [
            'kind' => 'org',
            'reference' => $r->reference,
            'party' => $r->company_name,
            'email' => $r->contact_email,
            'status' => $r->status,
            'detail' => trim(($r->payment_preference ?: '—').' · '.($r->payment_status ?: '—')),
            'amount' => $r->total_amount,
            'updated_at' => $r->updated_at,
            'url' => route('admin.organization-enrollment-requests.show', $r),
        ];
    }
}
