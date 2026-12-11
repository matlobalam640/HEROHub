<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\BusinessEnrollmentService;
use App\Services\BusinessPlanCheckoutService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BusinessEnrollmentController extends Controller
{
    public function __construct(
        private readonly BusinessEnrollmentService $enrollmentService,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $plans = Plan::query()
            ->where('active', true)
            ->whereIn('category', BusinessPlanCheckoutService::ALLOWED_CATEGORIES)
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        return view('admin.business-enrollment.index', [
            'result' => $request->session()->get('business_enrollment_result'),
            'plans' => $plans,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->hasAnyRole(['admin', 'dispatch']), 403);

        $validated = $request->validate([
            'company_name' => ['required', 'string', 'max:160'],
            'billing_email' => ['nullable', 'email', 'max:255'],
            'company_phone' => ['nullable', 'string', 'max:30'],
            'company_city' => ['nullable', 'string', 'max:80'],
            'company_country' => ['nullable', 'string', 'max:80'],
            'address_line1' => ['nullable', 'string', 'max:160'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'hr_first_name' => ['required', 'string', 'max:80'],
            'hr_last_name' => ['required', 'string', 'max:80'],
            'hr_email' => ['required', 'email', 'max:255'],
            'hr_phone' => ['nullable', 'string', 'max:30'],
            'employees' => ['nullable', 'array'],
            'employees.*.first_name' => ['nullable', 'string', 'max:80'],
            'employees.*.last_name' => ['nullable', 'string', 'max:80'],
            'employees.*.email' => ['nullable', 'email', 'max:255'],
            'employees.*.phone' => ['nullable', 'string', 'max:30'],
            'employees.*.date_of_birth' => ['nullable', 'date', 'before_or_equal:today'],
            'employees.*.plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'employees.*.billing_interval' => ['nullable', 'in:yearly,monthly,onetime'],
            'tax_exempt' => ['sometimes', 'boolean'],
            'cart_discount_amount' => ['nullable', 'numeric', 'min:0'],
        ]);

        // Default taxed. Only admins may grant the rare company-level tax exemption.
        $validated['tax_exempt'] = $request->user()?->hasRole('admin') && $request->boolean('tax_exempt');
        $validated['cart_discount_amount'] = \App\Support\EnrollmentTotalDiscount::normalize(
            isset($validated['cart_discount_amount']) ? (string) $validated['cart_discount_amount'] : null
        );

        $employeeRows = [];
        foreach ($validated['employees'] ?? [] as $row) {
            $first = trim((string) ($row['first_name'] ?? ''));
            $last = trim((string) ($row['last_name'] ?? ''));
            $email = trim((string) ($row['email'] ?? ''));
            if ($first === '' && $last === '' && $email === '') {
                continue;
            }

            if ($first === '' || $last === '' || empty($row['plan_id'])) {
                return back()
                    ->withInput()
                    ->withErrors(['employees' => 'Each employee row needs first name, last name, and plan. Email is optional.']);
            }

            $employeeRows[] = [
                'first_name' => $first,
                'last_name' => $last,
                'email' => $email !== '' ? strtolower($email) : null,
                'phone' => $row['phone'] ?? null,
                'date_of_birth' => $row['date_of_birth'] ?? null,
                'plan_id' => (int) $row['plan_id'],
                'billing_interval' => $row['billing_interval'] ?? 'yearly',
            ];
        }

        $validated['employees'] = $employeeRows;

        $created = $this->enrollmentService->enrollPendingCompany($validated, $request->user());

        $status = 'Business enrolled as an active company portal. Invite sent to the HR person.';
        if ($validated['tax_exempt']) {
            $status .= ' Tax exempt enabled — TCA waived for this company and its employees.';
        }
        if (($created['employees_provisioned'] ?? 0) > 0) {
            $status .= ' '.$created['employees_provisioned'].' employee(s) enrolled with plans.';
        } else {
            $status .= ' HR can add or import employees (each with their own plan).';
        }

        return redirect()
            ->route('admin.business-enrollment.index')
            ->with('business_enrollment_result', [
                'company_id' => $created['company']->id,
                'company_name' => $created['company']->name,
                'hr_name' => $created['owner']->name,
                'hr_email' => $created['owner']->email,
                'owner_created' => $created['owner_created'],
                'drafts_created' => $created['drafts_created'],
                'employees_provisioned' => $created['employees_provisioned'] ?? 0,
                'tax_exempt' => (bool) $created['company']->tax_exempt,
            ])
            ->with('status', $status);
    }
}
