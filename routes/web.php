<?php

use App\Http\Controllers\Admin\BusinessEnrollmentController;
use App\Http\Controllers\Admin\CompanyController;
use App\Http\Controllers\Admin\HistoricalMemberController;
use App\Http\Controllers\Admin\NewsletterController;
use App\Http\Controllers\NewsletterUnsubscribeController;
use App\Http\Controllers\Admin\MembershipImportController;
use App\Http\Controllers\Admin\OrganizationEnrollmentRequestController;
use App\Http\Controllers\Admin\PortalInviteController;
use App\Http\Controllers\GuestOrganizationEnrollmentPaymentController;
use App\Http\Controllers\GuestWalkInPaymentController;
use App\Http\Controllers\GuestCompanyInvoicePaymentController;
use App\Http\Controllers\PublicOrganizationEnrollmentController;
use App\Http\Controllers\Admin\HouseholdEnrollmentController;
use App\Http\Controllers\Admin\WalkInEnrollmentController;
use App\Http\Controllers\GuestEmployeeEnrollmentController;
use App\Http\Controllers\GuestHouseholdPaymentController;
use App\Http\Controllers\Admin\PlanManageController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Business\BillingController;
use App\Http\Controllers\Business\CorporateEnrollmentController;
use App\Http\Controllers\Business\EmployeeController;
use App\Http\Controllers\Business\PaymentHistoryController;
use App\Http\Controllers\Business\PlanCheckoutController as BusinessPlanCheckoutController;
use App\Http\Controllers\Business\SmallBusinessEnrollmentController;
use App\Http\Controllers\Business\PortalController as BusinessPortalController;
use App\Http\Controllers\ComingSoonController;
use App\Http\Controllers\StaffCustomerController;
use App\Http\Controllers\StaffMembershipController;
use App\Http\Controllers\Customer\CoverageInformationController;
use App\Http\Controllers\Customer\MembershipController;
use App\Http\Controllers\Customer\MembershipPaymentMethodController;
use App\Http\Controllers\Customer\MembershipStripePlanCheckoutController;
use App\Http\Controllers\Customer\MembershipUsaPaymentsCheckoutController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Dispatch\VerificationController;
use App\Http\Controllers\Partner\CommissionReportController;
use App\Http\Controllers\Partner\EnrollmentController as PartnerEnrollmentController;
use App\Http\Controllers\Partner\PortalController as PartnerPortalController;
use App\Http\Controllers\Partner\SalesController as PartnerSalesController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\PortalLocaleController;
use App\Http\Controllers\PortalGlobalSearchController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StripeWebhookController;
use App\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::post('/stripe/webhook', [StripeWebhookController::class, 'handle'])
    ->middleware('throttle:120,1')
    ->name('stripe.webhook');

Route::get('/', function () {
    if (! auth()->check()) {
        return redirect()->route('login');
    }

    $home = RouteServiceProvider::homeUrlFor(auth()->user());

    return redirect()->to($home);
});

// Guest walk-in payment links (emailed to members)
Route::prefix('pay/walk-in')->name('walk-in.pay.')->group(function () {
    Route::get('/success/{membership}', [GuestWalkInPaymentController::class, 'success'])->name('success');
    Route::get('/{token}', [GuestWalkInPaymentController::class, 'show'])->name('show');
    Route::post('/{token}', [GuestWalkInPaymentController::class, 'submit'])->name('submit');
});

// Guest household package payment links
Route::prefix('pay/household')->name('household.pay.')->group(function () {
    Route::get('/success/{reference}', [GuestHouseholdPaymentController::class, 'success'])->name('success');
    Route::get('/{token}/invoice.pdf', [GuestHouseholdPaymentController::class, 'invoice'])->name('invoice');
    Route::get('/{token}', [GuestHouseholdPaymentController::class, 'show'])->name('show');
    Route::post('/{token}', [GuestHouseholdPaymentController::class, 'submit'])->name('submit');
});

// Guest company invoice payment links (shareable after convert-to-invoice)
Route::prefix('pay/company')->name('company.pay.')->group(function () {
    Route::get('/success/{invoiceNumber}', [GuestCompanyInvoicePaymentController::class, 'success'])->name('success');
    Route::get('/{token}', [GuestCompanyInvoicePaymentController::class, 'show'])->name('show');
    Route::post('/{token}', [GuestCompanyInvoicePaymentController::class, 'submit'])
        ->middleware('throttle:20,1')
        ->name('submit');
});

Route::get('/newsletters/unsubscribe', NewsletterUnsubscribeController::class)
    ->middleware('throttle:30,1')
    ->name('newsletters.unsubscribe');

// Guest employee enrollment links (HR-issued private forms)
Route::prefix('enroll/employee')->name('employee.enrollment.')->middleware('throttle:60,1')->group(function () {
    Route::get('/{token}/success', [GuestEmployeeEnrollmentController::class, 'success'])->name('success');
    Route::get('/{token}', [GuestEmployeeEnrollmentController::class, 'show'])->name('show');
    Route::put('/{token}', [GuestEmployeeEnrollmentController::class, 'update'])->name('update');
});

// Public Small Business / Corporate enrollment (website CTA)
Route::prefix('enroll/organization')->name('public.organization-enrollment.')->group(function () {
    Route::get('/', [PublicOrganizationEnrollmentController::class, 'create'])->name('create');
    Route::post('/', [PublicOrganizationEnrollmentController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('store');
    Route::get('/thanks/{reference}', [PublicOrganizationEnrollmentController::class, 'thanks'])->name('thanks');
    Route::get('/inquiry-thanks/{reference}', [PublicOrganizationEnrollmentController::class, 'inquiryThanks'])->name('inquiry-thanks');
    Route::get('/pay/{token}', [GuestOrganizationEnrollmentPaymentController::class, 'show'])->name('pay.show');
    Route::post('/pay/{token}', [GuestOrganizationEnrollmentPaymentController::class, 'submit'])
        ->middleware('throttle:20,1')
        ->name('pay.submit');
});

Route::get('/dashboard', DashboardController::class)
    ->middleware(['auth', 'verified'])
    ->name('dashboard');

Route::middleware('auth')->group(function () {
    Route::post('/portal/locale', [PortalLocaleController::class, 'update'])->name('portal.locale.update');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');

    Route::get('/dispatch/verification', [VerificationController::class, 'index'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('dispatch.verification');

    Route::get('/portal/search', PortalGlobalSearchController::class)
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('portal.search');

    Route::middleware('role:customer|business')->group(function () {
        Route::get('/my/membership', [MembershipController::class, 'show'])
            ->name('customer.membership');
        Route::get('/my/membership/coverage-information', [CoverageInformationController::class, 'show'])
            ->name('customer.membership.coverage');
        Route::put('/my/membership/coverage-information', [CoverageInformationController::class, 'update'])
            ->name('customer.membership.coverage.update');
        Route::get('/my/membership/plan', [MembershipController::class, 'plan'])
            ->name('customer.membership.plan');
        Route::post('/my/membership/plan', [MembershipController::class, 'updatePlan'])
            ->name('customer.membership.plan.update');
        Route::get('/my/membership/plan/subscribe/{plan}/{interval}', [MembershipController::class, 'subscribeFromCatalog'])
            ->whereIn('interval', ['monthly', 'yearly'])
            ->name('customer.membership.plan.subscribe');
        Route::get('/my/membership/plan/stripe-checkout/{token}', [MembershipStripePlanCheckoutController::class, 'showReview'])
            ->name('customer.membership.plan.stripe.review');
        Route::post('/my/membership/plan/stripe-checkout', [MembershipStripePlanCheckoutController::class, 'startCheckout'])
            ->name('customer.membership.plan.stripe.start');
        Route::get('/my/membership/plan/stripe/success', [MembershipStripePlanCheckoutController::class, 'success'])
            ->name('customer.membership.plan.stripe.success');
        Route::get('/my/membership/renew', [MembershipUsaPaymentsCheckoutController::class, 'showRenew'])
            ->name('customer.membership.renew');
        Route::get('/my/membership/plan/usa-payments-checkout/{token}', [MembershipUsaPaymentsCheckoutController::class, 'showReview'])
            ->name('customer.membership.plan.usa-payments.review');
        Route::post('/my/membership/usa-payments-checkout', [MembershipUsaPaymentsCheckoutController::class, 'submit'])
            ->name('customer.membership.usa-payments.submit');
        Route::post('/my/membership/dependents', [MembershipController::class, 'storeDependent'])
            ->name('customer.membership.dependents.store');
        Route::delete('/my/membership/dependents/{dependentId}', [MembershipController::class, 'destroyDependent'])
            ->name('customer.membership.dependents.destroy');
        Route::post('/my/membership/visitors', [MembershipController::class, 'storeVisitor'])
            ->name('customer.membership.visitors.store');
        Route::delete('/my/membership/visitors/{dependentId}', [MembershipController::class, 'destroyVisitor'])
            ->name('customer.membership.visitors.destroy');
        Route::get('/my/membership/visitor-coverage', [MembershipController::class, 'visitorCoverage'])
            ->name('customer.membership.visitors');
        Route::get('/my/membership/family-members', [MembershipController::class, 'familyMembers'])
            ->name('customer.membership.family');
        Route::post('/my/membership/billing', [MembershipPaymentMethodController::class, 'updateBillingMeta'])
            ->name('customer.membership.billing.update');
        Route::get('/my/membership/payment-method', [MembershipPaymentMethodController::class, 'show'])
            ->name('customer.membership.billing');
        Route::post('/my/membership/payment-method/usa-payments', [MembershipPaymentMethodController::class, 'updateUsaPaymentsCard'])
            ->name('customer.membership.payment-method.usa-payments');
        Route::post('/my/membership/auto-renew', [MembershipController::class, 'updateAutoRenew'])
            ->name('customer.membership.auto-renew.update');
        Route::post('/my/membership/cancel-subscription', [MembershipController::class, 'cancelSubscription'])
            ->name('customer.membership.cancel-subscription');
        Route::get('/my/membership/card.pdf', [MembershipController::class, 'downloadCard'])
            ->name('customer.membership.card-pdf');
        Route::get('/my/membership/payments', [MembershipController::class, 'payments'])
            ->name('customer.membership.payments');
        Route::get('/my/membership/invoices/{invoiceRef}', [MembershipController::class, 'downloadInvoice'])
            ->name('customer.membership.invoices.download');
        Route::get('/my/membership/household-invoice.pdf', [MembershipController::class, 'downloadHouseholdInvoice'])
            ->name('customer.membership.household-invoice');
    });

    Route::middleware(['verified', 'role:partner'])->prefix('partner')->name('partner.')->group(function () {
        Route::get('/', [PartnerPortalController::class, 'index'])->name('portal');
        Route::get('/enroll', [PartnerEnrollmentController::class, 'create'])->name('enroll.create');
        Route::post('/enroll', [PartnerEnrollmentController::class, 'store'])->name('enroll.store');
        Route::get('/sales', [PartnerSalesController::class, 'index'])->name('sales.index');
        Route::get('/commissions', CommissionReportController::class)->name('commissions');
    });

    Route::middleware(['verified', 'role:business'])->prefix('company')->name('business.')->group(function () {
        Route::get('/', [BusinessPortalController::class, 'index'])->name('portal');
        Route::post('/current-company', [BusinessPortalController::class, 'switchCompany'])->name('company.switch');

        Route::get('/plan-checkout', [BusinessPlanCheckoutController::class, 'show'])->name('plan-checkout.show');
        Route::post('/plan-checkout', [BusinessPlanCheckoutController::class, 'store'])->name('plan-checkout.store');

        Route::get('/payments', [PaymentHistoryController::class, 'index'])->name('payments.index');
        Route::post('/payments/upcoming/pay', [PaymentHistoryController::class, 'openUpcomingPay'])
            ->name('payments.upcoming.pay');
        Route::post('/payments/upcoming/mark-paid', [PaymentHistoryController::class, 'openUpcomingMarkPaid'])
            ->name('payments.upcoming.mark-paid');
        Route::get('/payments/invoices/{invoiceNumber}', [PaymentHistoryController::class, 'downloadInvoice'])
            ->name('payments.invoice');
        Route::get('/payments/invoices/{invoiceNumber}/pay', [PaymentHistoryController::class, 'showPay'])
            ->name('payments.pay.show');
        Route::post('/payments/invoices/{invoiceNumber}/pay', [PaymentHistoryController::class, 'submitPay'])
            ->name('payments.pay.store');
        Route::get('/payments/invoices/{invoiceNumber}/mark-paid', [PaymentHistoryController::class, 'showMarkPaid'])
            ->name('payments.mark-paid.show');
        Route::post('/payments/invoices/{invoiceNumber}/mark-paid', [PaymentHistoryController::class, 'submitMarkPaid'])
            ->name('payments.mark-paid.store');
        Route::get('/payments/invoices/{invoiceNumber}/receipt', [PaymentHistoryController::class, 'downloadReceipt'])
            ->name('payments.receipt');

        Route::get('/employees', [EmployeeController::class, 'index'])->name('employees.index');
        Route::get('/employees/add', [EmployeeController::class, 'create'])->name('employees.create');
        Route::get('/employees/plan-csvs.zip', [EmployeeController::class, 'downloadPlanCsvZip'])->name('employees.plan-csvs.zip');
        Route::get('/employees/plan-csvs/{key}', [EmployeeController::class, 'downloadPlanCsv'])->name('employees.plan-csvs.show');
        Route::post('/employees/plan-csvs', [EmployeeController::class, 'importPlanCsv'])->name('employees.plan-csvs.import');
        Route::post('/employees', [EmployeeController::class, 'store'])->name('employees.store');
        Route::post('/employees/drafts', [EmployeeController::class, 'storeDraft'])->name('employees.drafts.store');
        Route::delete('/employees/drafts/{draft}', [EmployeeController::class, 'destroyDraft'])->name('employees.drafts.destroy');
        Route::get('/employees/{membership}/edit', [EmployeeController::class, 'edit'])->name('employees.edit');
        Route::put('/employees/{membership}', [EmployeeController::class, 'update'])->name('employees.update');
        Route::get('/employees/{membership}/card.pdf', [EmployeeController::class, 'downloadCard'])->name('employees.card-pdf');
        Route::delete('/employees/{membership}', [EmployeeController::class, 'destroy'])->name('employees.destroy');
        Route::patch('/employees/{membership}/status', [EmployeeController::class, 'updateStatus'])->name('employees.status');
        Route::post('/employees/{membership}/send-enrollment', [EmployeeController::class, 'sendEnrollmentForm'])
            ->name('employees.send-enrollment');

        Route::get('/billing', [BillingController::class, 'edit'])->name('billing.edit');
        Route::patch('/billing', [BillingController::class, 'update'])->name('billing.update');

        Route::get('/enrollment', [CorporateEnrollmentController::class, 'show'])->name('enrollment');
        Route::put('/enrollment', [CorporateEnrollmentController::class, 'update'])->name('enrollment.update');

        Route::get('/small-business-enrollment', [SmallBusinessEnrollmentController::class, 'show'])->name('small-business.enrollment');
        Route::put('/small-business-enrollment', [SmallBusinessEnrollmentController::class, 'update'])->name('small-business.enrollment.update');
    });

    Route::redirect('/portal/plans', '/portal/plans/retail')->name('portal.plans');
    Route::get('/portal/plans/retail', [PlanController::class, 'retail'])->name('portal.plans.retail');
    Route::get('/portal/plans/small-business', [PlanController::class, 'smallBusiness'])->name('portal.plans.small-business');
    Route::get('/portal/plans/corporate', [PlanController::class, 'corporate'])->name('portal.plans.corporate');

    Route::get('/admin/plans/create', [PlanManageController::class, 'create'])->name('admin.plans.create');
    Route::post('/admin/plans', [PlanManageController::class, 'store'])->name('admin.plans.store');
    Route::get('/admin/plans/{plan}/edit', [PlanManageController::class, 'edit'])->name('admin.plans.edit');
    Route::patch('/admin/plans/{plan}', [PlanManageController::class, 'update'])->name('admin.plans.update');

    Route::delete('/admin/users/{user}', [UserManagementController::class, 'destroy'])
        ->middleware(['verified', 'role:admin'])
        ->name('admin.users.destroy');

    Route::middleware(['verified', 'role:admin'])->prefix('admin/migration')->name('admin.migration.')->group(function () {
        Route::get('/', [MembershipImportController::class, 'index'])->name('index');
        Route::get('/template.csv', [MembershipImportController::class, 'template'])->name('template');
        Route::post('/preview', [MembershipImportController::class, 'preview'])->name('preview');
        Route::post('/import', [MembershipImportController::class, 'import'])->name('import');
        Route::delete('/preview', [MembershipImportController::class, 'reset'])->name('reset');
    });

    Route::middleware(['verified', 'role:admin'])->prefix('admin/companies')->name('admin.companies.')->group(function () {
        Route::get('/', [CompanyController::class, 'index'])->name('index');
        Route::post('/{company}/tax-exempt', [CompanyController::class, 'updateTaxExempt'])->name('tax-exempt');
    });

    Route::middleware(['verified', 'role:admin|dispatch'])->prefix('admin/historical-members')->name('admin.historical-members.')->group(function () {
        Route::get('/', [HistoricalMemberController::class, 'index'])->name('index');
        Route::get('/import', [HistoricalMemberController::class, 'importForm'])->middleware('role:admin')->name('import');
        Route::post('/import', [HistoricalMemberController::class, 'import'])->middleware('role:admin')->name('import.store');
        Route::post('/newsletter', [HistoricalMemberController::class, 'composeNewsletter'])->middleware('role:admin')->name('newsletter');
        Route::get('/{historicalMember}', [HistoricalMemberController::class, 'show'])->name('show');
        Route::delete('/{historicalMember}', [HistoricalMemberController::class, 'destroy'])->middleware('role:admin')->name('destroy');
    });

    Route::middleware(['verified', 'role:admin|dispatch'])->prefix('admin/newsletters')->name('admin.newsletters.')->group(function () {
        Route::get('/', [NewsletterController::class, 'index'])->name('index');
        Route::get('/create', [NewsletterController::class, 'create'])->middleware('role:admin')->name('create');
        Route::get('/audience-count', [NewsletterController::class, 'audienceCount'])->middleware('role:admin')->name('audience-count');
        Route::post('/', [NewsletterController::class, 'store'])->middleware('role:admin')->name('store');
        Route::get('/{newsletter}', [NewsletterController::class, 'show'])->name('show');
        Route::get('/{newsletter}/preview', [NewsletterController::class, 'previewHtml'])->name('preview');
        Route::post('/{newsletter}/template', [NewsletterController::class, 'applyTemplate'])->middleware('role:admin')->name('template');
        Route::post('/{newsletter}/test', [NewsletterController::class, 'sendTest'])->middleware('role:admin')->name('test');
        Route::post('/{newsletter}/send', [NewsletterController::class, 'send'])->middleware('role:admin')->name('send');
    });

    Route::middleware(['verified', 'role:admin|dispatch'])->prefix('admin/companies')->name('admin.companies.')->group(function () {
        Route::get('/{company}', [CompanyController::class, 'show'])->name('show');
        Route::post('/{company}/enrollment', [CompanyController::class, 'updateEnrollment'])->name('enrollment.update');
        Route::get('/{company}/tax-exempt-confirmation.pdf', [CompanyController::class, 'downloadTaxExemptConfirmation'])->name('tax-exempt-confirmation');
        Route::get('/{company}/payments/{invoiceNumber}', [CompanyController::class, 'previewInvoice'])->name('payments.preview');
        Route::post('/{company}/payments/{invoiceNumber}/send', [CompanyController::class, 'sendInvoice'])->name('payments.send');
        Route::get('/{company}/payments/{invoiceNumber}/invoice.pdf', [CompanyController::class, 'downloadInvoice'])->name('payments.invoice');
        Route::get('/{company}/payments/{invoiceNumber}/receipt', [CompanyController::class, 'downloadReceipt'])->name('payments.receipt');
        Route::get('/{company}/drafts/csv-template', [CompanyController::class, 'downloadDraftCsvTemplate'])->name('drafts.csv-template');
        Route::get('/{company}/drafts/plan-csvs.zip', [CompanyController::class, 'downloadPlanCsvZip'])->name('drafts.plan-csvs.zip');
        Route::get('/{company}/drafts/plan-csvs/{key}', [CompanyController::class, 'downloadPlanCsv'])->name('drafts.plan-csvs.show');
        Route::post('/{company}/drafts', [CompanyController::class, 'storeDraft'])->name('drafts.store');
        Route::post('/{company}/drafts/bulk', [CompanyController::class, 'storeDraftsBulk'])->name('drafts.bulk');
        Route::post('/{company}/drafts/csv', [CompanyController::class, 'importDraftsCsv'])->name('drafts.csv');
        Route::post('/{company}/drafts/activate-paid', [CompanyController::class, 'activatePendingPaid'])->name('drafts.activate-paid');
        Route::delete('/{company}/drafts/{draft}', [CompanyController::class, 'destroyDraft'])->name('drafts.destroy');
        Route::post('/{company}/drafts/{draft}/plan', [CompanyController::class, 'updateDraftPlan'])->name('drafts.plan');
        Route::post('/{company}/notify-hr', [CompanyController::class, 'notifyHr'])->name('notify-hr');
        Route::post('/{company}/cart-invoice', [CompanyController::class, 'issueCartInvoice'])->name('cart-invoice');
        Route::post('/{company}/cart-discount', [CompanyController::class, 'updateCartDiscount'])->name('cart-discount');
    });

    Route::post('/admin/companies/{company}/resend-invite', [PortalInviteController::class, 'resendCompany'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('admin.companies.resend-invite');

    Route::post('/admin/companies/{company}/reset-password', [PortalInviteController::class, 'resetCompanyPassword'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('admin.companies.reset-password');

    Route::middleware(['verified', 'role:admin|dispatch'])->prefix('admin/business-enrollment')->name('admin.business-enrollment.')->group(function () {
        Route::get('/', [BusinessEnrollmentController::class, 'index'])->name('index');
        Route::post('/', [BusinessEnrollmentController::class, 'store'])->name('store');
    });

    Route::middleware(['verified', 'role:admin|dispatch'])->prefix('admin/org-enrollment-leads')->name('admin.organization-enrollment-requests.')->group(function () {
        Route::get('/', [OrganizationEnrollmentRequestController::class, 'index'])->name('index');
        Route::get('/{organizationEnrollmentRequest}', [OrganizationEnrollmentRequestController::class, 'show'])->name('show');
        Route::post('/{organizationEnrollmentRequest}/assign-partner', [OrganizationEnrollmentRequestController::class, 'assignPartner'])->name('assign-partner');
        Route::post('/{organizationEnrollmentRequest}/status', [OrganizationEnrollmentRequestController::class, 'updateStatus'])->name('status');
        Route::post('/{organizationEnrollmentRequest}/plans', [OrganizationEnrollmentRequestController::class, 'updatePlans'])->name('plans');
        Route::post('/{organizationEnrollmentRequest}/convert-invoice', [OrganizationEnrollmentRequestController::class, 'convertInvoice'])->name('convert-invoice');
    });

    Route::middleware(['verified', 'role:admin|dispatch'])->prefix('admin/enrollment')->name('admin.enrollment.')->group(function () {
        Route::get('/', [WalkInEnrollmentController::class, 'index'])->name('index');
        Route::post('/', [WalkInEnrollmentController::class, 'store'])->name('store');
        Route::get('/checkout/{token}', [WalkInEnrollmentController::class, 'checkout'])->name('checkout');
        Route::post('/checkout', [WalkInEnrollmentController::class, 'submitCheckout'])->name('checkout.submit');
        Route::post('/{membership}/resend-payment-link', [WalkInEnrollmentController::class, 'resendPaymentLink'])->name('resend-payment-link');
        Route::post('/{membership}/activate-manual', [WalkInEnrollmentController::class, 'activateManual'])->name('activate-manual');
    });

    Route::middleware(['verified', 'role:admin|dispatch'])->prefix('admin/household-enrollment')->name('admin.household-enrollment.')->group(function () {
        Route::get('/', [HouseholdEnrollmentController::class, 'index'])->name('index');
        Route::post('/', [HouseholdEnrollmentController::class, 'store'])->name('store');
        Route::post('/draft', [HouseholdEnrollmentController::class, 'storeDraft'])->name('draft.store');
        Route::get('/drafts/{householdOrder}/edit', [HouseholdEnrollmentController::class, 'edit'])->name('edit');
        Route::delete('/drafts/{householdOrder}', [HouseholdEnrollmentController::class, 'destroyDraft'])->name('draft.destroy');
        Route::get('/checkout/{token}', [HouseholdEnrollmentController::class, 'checkout'])->name('checkout');
        Route::post('/checkout', [HouseholdEnrollmentController::class, 'submitCheckout'])->name('checkout.submit');
        Route::get('/{householdOrder}/invoice.pdf', [HouseholdEnrollmentController::class, 'downloadInvoice'])->name('invoice');
        Route::post('/{householdOrder}/resend-payment-link', [HouseholdEnrollmentController::class, 'resendPaymentLink'])->name('resend-payment-link');
    });

    Route::get('/portal/customers/{user}', [StaffCustomerController::class, 'show'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('portal.customers.show');
    Route::patch('/portal/customers/{user}', [StaffCustomerController::class, 'update'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('portal.customers.update');

    Route::get('/portal/memberships/{membership}', [StaffMembershipController::class, 'show'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('portal.membership.show');

    Route::post('/portal/memberships/{membership}/resend-invite', [PortalInviteController::class, 'resendMembership'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('portal.membership.resend-invite');

    Route::post('/portal/memberships/{membership}/resend-activation', [StaffMembershipController::class, 'resendActivationEmail'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('portal.membership.resend-activation');

    Route::post('/portal/memberships/{membership}/cancel-subscription', [StaffMembershipController::class, 'cancelSubscription'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('portal.membership.cancel-subscription');

    Route::post('/portal/memberships/{membership}/plan', [StaffMembershipController::class, 'updatePlan'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('portal.membership.update-plan');

    Route::post('/portal/memberships/{membership}/cancel', [StaffMembershipController::class, 'cancelMembership'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('portal.membership.cancel');

    Route::post('/portal/memberships/{membership}/activate-manual', [WalkInEnrollmentController::class, 'activateManual'])
        ->middleware(['verified', 'role:admin|dispatch'])
        ->name('portal.membership.activate-manual');

    // Placeholder routes for upcoming modules (template-like navigation without 404s)
    Route::get('/portal/{page}', ComingSoonController::class)
        ->whereIn('page', [
            'customers',
            'memberships',
            'companies',
            'partners',
            'reports',
            'settings',
        ])
        ->name('portal.coming-soon');
});

require __DIR__.'/auth.php';
