<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use App\Support\PortalInvite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BusinessEnrollmentService
{
    public const STATUS_PENDING_PAYMENT = 'pending_payment';

    public const STATUS_ACTIVE = 'active';

    public function __construct(
        private readonly CompanyEmployeeDraftService $draftService = new CompanyEmployeeDraftService(),
    ) {}

    /**
     * @param  array{
     *     company_name: string,
     *     billing_email?: ?string,
     *     company_phone?: ?string,
     *     company_city?: ?string,
     *     company_country?: ?string,
     *     address_line1?: ?string,
     *     postal_code?: ?string,
     *     hr_first_name: string,
     *     hr_last_name: string,
     *     hr_email: string,
     *     hr_phone?: ?string,
     *     tax_exempt?: bool,
     *     cart_discount_amount?: float|int|string|null,
     *     employees?: list<array<string, mixed>>,
     * }  $data
     * @return array{company: Company, owner: User, owner_created: bool, drafts_created: int}
     */
    public function enrollPendingCompany(array $data, ?User $actor = null): array
    {
        $companyName = trim($data['company_name']);
        $hrEmail = strtolower(trim($data['hr_email']));
        $taxExempt = (bool) ($data['tax_exempt'] ?? false);
        $cartDiscount = \App\Support\EnrollmentTotalDiscount::normalize(
            isset($data['cart_discount_amount']) ? (string) $data['cart_discount_amount'] : null
        );

        if ($companyName === '' || $hrEmail === '') {
            throw ValidationException::withMessages([
                'company_name' => 'Company name and HR email are required.',
            ]);
        }

        $duplicate = Company::query()
            ->whereRaw('LOWER(name) = ?', [strtolower($companyName)])
            ->exists();
        if ($duplicate) {
            throw ValidationException::withMessages([
                'company_name' => 'A company with this name already exists.',
            ]);
        }

        return DB::transaction(function () use ($data, $companyName, $hrEmail, $actor, $taxExempt, $cartDiscount) {
            [$owner, $ownerCreated] = $this->resolveOrCreateHrOwner(
                email: $hrEmail,
                firstName: trim($data['hr_first_name']),
                lastName: trim($data['hr_last_name']),
            );

            $company = Company::create([
                'name' => $companyName,
                'billing_email' => isset($data['billing_email']) && trim((string) $data['billing_email']) !== ''
                    ? strtolower(trim((string) $data['billing_email']))
                    : $hrEmail,
                'phone' => isset($data['company_phone']) ? trim((string) $data['company_phone']) ?: null : null,
                'city' => isset($data['company_city']) ? trim((string) $data['company_city']) ?: null : null,
                'country' => isset($data['company_country']) ? trim((string) $data['company_country']) ?: null : null,
                'address_line1' => isset($data['address_line1']) ? trim((string) $data['address_line1']) ?: null : null,
                'postal_code' => isset($data['postal_code']) ? trim((string) $data['postal_code']) ?: null : null,
                'owner_user_id' => $owner->id,
                // Company is a portal account only — plans/payments belong to employees.
                'enrollment_status' => self::STATUS_ACTIVE,
                'activated_at' => now(),
                'invited_at' => now(),
                'cart_discount_amount' => $cartDiscount > 0 ? $cartDiscount : null,
            ]);

            if ($taxExempt) {
                $company->forceFill([
                    'tax_exempt' => true,
                    'tax_exempt_set_at' => now(),
                    'tax_exempt_set_by' => $actor?->id,
                ])->save();
            }

            $drafts = $this->draftService->createDraftsFromRows(
                $company,
                is_array($data['employees'] ?? null) ? $data['employees'] : [],
                $actor,
            );

            $intervals = collect($drafts)
                ->pluck('billing_interval')
                ->map(fn ($interval) => strtolower(trim((string) $interval)))
                ->filter(fn ($interval) => in_array($interval, ['yearly', 'monthly', 'onetime'], true))
                ->unique()
                ->values();
            if ($intervals->count() === 1) {
                $company->forceFill(['subscribed_interval' => $intervals->first()])->save();
            }

            $provisioned = 0;
            if ($drafts !== []) {
                $provisioned = (new CompanyEmployeeProvisionService())
                    ->provisionPendingDrafts($company->fresh())['provisioned'];
            }

            $this->sendInvites($company, $owner, $ownerCreated);

            return [
                'company' => $company->fresh(['ownerUser']),
                'owner' => $owner,
                'owner_created' => $ownerCreated,
                'drafts_created' => count($drafts),
                'employees_provisioned' => $provisioned,
            ];
        });
    }

    /**
     * @return array{0: User, 1: bool}
     */
    private function resolveOrCreateHrOwner(string $email, string $firstName, string $lastName): array
    {
        $user = User::query()->where('email', $email)->first();

        if ($user) {
            if ($user->hasRole('admin')) {
                throw ValidationException::withMessages([
                    'hr_email' => 'This email cannot be used as an HR portal owner.',
                ]);
            }

            $alreadyOwns = Company::query()->where('owner_user_id', $user->id)->exists();
            if ($alreadyOwns) {
                throw ValidationException::withMessages([
                    'hr_email' => 'This person already owns another company portal account.',
                ]);
            }

            if (! $user->hasRole('business')) {
                $user->assignRole('business');
            }

            if (trim($user->name) === '') {
                $user->forceFill(['name' => trim($firstName.' '.$lastName)])->save();
            }

            return [$user, false];
        }

        $user = User::create([
            'name' => trim($firstName.' '.$lastName),
            'email' => $email,
            'password' => Hash::make(Str::password(32)),
            'email_verified_at' => now(),
        ]);
        $user->assignRole('business');

        return [$user, true];
    }

    /**
     * Resend the HR portal invite (password setup) without creating a new company.
     */
    public function resendOwnerInvite(Company $company): User
    {
        return $this->resetOwnerPassword($company)['owner'];
    }

    /**
     * Reset the HR person's portal password and email the new credentials.
     *
     * @return array{owner: User, password: string}
     */
    public function resetOwnerPassword(Company $company, ?string $plainPassword = null): array
    {
        $owner = $company->ownerUser;
        if (! $owner) {
            throw ValidationException::withMessages([
                'company' => 'This company has no HR person linked.',
            ]);
        }

        if ($plainPassword !== null && $plainPassword !== '') {
            $owner->forceFill([
                'password' => Hash::make($plainPassword),
            ])->save();
            $password = $plainPassword;
            $this->sendOwnerPasswordResetEmail($company, $owner, $password);
        } else {
            $password = PortalInvite::sendCredentialsInvite(
                user: $owner,
                subject: 'Your HERO company portal password was reset',
                headline: 'An administrator reset your company portal password.',
                detailLines: [
                    'Company: '.$company->name,
                    'Your previous password no longer works. Sign in with the temporary password below.',
                ],
                issueNewPassword: true,
                actionLabel: 'Sign in to the portal',
            );
            if ($password === null || $password === '') {
                throw ValidationException::withMessages([
                    'password' => 'Could not issue a temporary password.',
                ]);
            }
        }

        return ['owner' => $owner, 'password' => $password];
    }

    private function sendInvites(Company $company, User $owner, bool $ownerCreated): void
    {
        $this->sendOwnerInviteEmail($company, $owner);

        PortalInvite::notifyAdmins(
            subject: 'Admin alert: new B2B company enrolled',
            headline: 'A business portal account was created for the HR person.',
            detailLines: [
                'Company: '.$company->name,
                'HR person: '.$owner->name.' <'.$owner->email.'>',
                'Billing email: '.($company->billing_email ?: '—'),
                'Phone: '.($company->phone ?: '—'),
                'Status: active (company portal)',
                'Portal user newly created: '.($ownerCreated ? 'yes' : 'no (existing account)'),
            ],
            actionUrl: route('admin.companies.index', [], true),
            actionLabel: 'Open companies list',
        );
    }

    private function sendOwnerInviteEmail(Company $company, User $owner): void
    {
        // Issue a temporary password (no expiring reset token) so HR can sign in anytime.
        PortalInvite::sendCredentialsInvite(
            user: $owner,
            subject: 'Your HERO company portal invitation',
            headline: 'Your company portal is ready — sign in with the credentials below.',
            detailLines: [
                'Company: '.$company->name,
                'Your account is for company management only. Employees are members when enrolled with their own plans.',
                'Next steps after login: add or import employees (each with a plan).',
            ],
            issueNewPassword: true,
            actionLabel: 'Sign in to the portal',
        );
    }

    private function sendOwnerPasswordResetEmail(Company $company, User $owner, string $plainPassword): void
    {
        PortalInvite::sendUserInvite(
            user: $owner,
            subject: 'Your HERO company portal password was reset',
            headline: 'An administrator reset your company portal password.',
            detailLines: [
                'Company: '.$company->name,
                'Sign-in email: '.$owner->email,
                'Temporary password: '.$plainPassword,
                'Your previous password no longer works. Use the button below to sign in. You can change your password after login from your profile.',
            ],
            actionUrl: PortalInvite::loginUrl(),
            actionLabel: 'Sign in to the portal',
            footerNote: 'Keep this email private. If you did not expect this change, contact HERO support.',
        );
    }

    /**
     * Email HR a cart summary so they can pay staged employee invoices from the portal.
     *
     * @param  array{
     *     count:int,
     *     interval:?string,
     *     base:float,
     *     tax:float,
     *     total:float,
     *     lines?: list<array{draft: \App\Models\CompanyEmployeeDraft, base: float, tax: float, total: float}>
     * }  $cart
     */
    public function notifyHrPendingEmployeeInvoice(Company $company, array $cart): User
    {
        $owner = $company->ownerUser;
        if (! $owner) {
            throw ValidationException::withMessages([
                'company' => 'This company has no HR person linked.',
            ]);
        }

        if (($cart['count'] ?? 0) < 1) {
            throw ValidationException::withMessages([
                'cart' => 'Add at least one employee draft before notifying HR.',
            ]);
        }

        $lines = [
            'Company: '.$company->name,
            'HERO admin finished adding employee(s) for your company.',
            'Employees awaiting payment: '.$cart['count'],
            'Billing interval: '.($cart['interval'] ?? '—'),
            'Subtotal: $'.number_format((float) $cart['base'], 2),
            'Tax: $'.number_format((float) $cart['tax'], 2),
            'Total due: $'.number_format((float) $cart['total'], 2),
            'Sign in to the company portal, open Employees & coverage, then pay the cart to activate coverage and send member invites.',
        ];

        foreach (array_slice($cart['lines'] ?? [], 0, 12) as $line) {
            $draft = $line['draft'];
            $lines[] = trim($draft->fullName().' · '.($draft->plan?->code ?? 'plan').' · $'.number_format((float) $line['total'], 2));
        }
        if (($cart['count'] ?? 0) > 12) {
            $lines[] = '…and '.(($cart['count'] - 12)).' more employee(s).';
        }

        PortalInvite::sendUserInvite(
            user: $owner,
            subject: 'Action needed: pay employee coverage invoice for '.$company->name,
            headline: 'Employees were added by HERO admin for '.$company->name.' — please pay the invoice from your portal.',
            detailLines: $lines,
            actionUrl: route('business.employees.create', [], true),
            actionLabel: 'Open Add Employee & pay',
            footerNote: 'If payment was already recorded by HERO admin, you can ignore this email. Contact HERO support with questions.',
        );

        return $owner;
    }

    /**
     * Notify HR that employees were activated from an external / advance payment.
     *
     * @param  array{provisioned?: int, invited?: int, amounts?: array{base?: float, tax?: float, total?: float}}  $result
     */
    public function notifyHrEmployeesActivatedExternally(
        Company $company,
        string $invoiceReference,
        string $paymentSource,
        array $result = [],
    ): User {
        $owner = $company->ownerUser;
        if (! $owner) {
            throw ValidationException::withMessages([
                'company' => 'This company has no HR person linked.',
            ]);
        }

        $amounts = $result['amounts'] ?? [];
        $lines = [
            'Company: '.$company->name,
            'HERO admin finished adding employee(s) and recorded an outside / advance payment.',
            'Invoice reference: '.$invoiceReference,
            'Payment source: '.$paymentSource,
            'Employees activated: '.($result['provisioned'] ?? 0),
            'Portal invites emailed: '.($result['invited'] ?? 0),
            'Subtotal: $'.number_format((float) ($amounts['base'] ?? 0), 2),
            'Tax: $'.number_format((float) ($amounts['tax'] ?? 0), 2),
            'Total recorded: $'.number_format((float) ($amounts['total'] ?? 0), 2),
            'No portal payment is required for this batch.',
        ];

        PortalInvite::sendUserInvite(
            user: $owner,
            subject: 'Employees activated for '.$company->name.' (payment already recorded)',
            headline: 'HERO admin added employees for '.$company->name.' and marked the invoice as already paid.',
            detailLines: $lines,
            actionUrl: route('business.employees.index', [], true),
            actionLabel: 'Open company portal',
            footerNote: 'Employee coverage was activated. Membership cards can be downloaded from the company employee roster.',
        );

        return $owner;
    }
}
