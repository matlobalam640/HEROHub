<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanyPayment;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Plan;
use App\Models\User;
use App\Services\CompanyBillingService;
use App\Support\MembershipNumberGenerator;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MigrateConnect2MinistriesCommand extends Command
{
    protected $signature = 'hero:migrate-connect2-ministries
                            {--dry-run : Preview changes without writing}';

    protected $description = 'Connect 2 Ministries: rename HR to Erin Beatty, attach/create yearly HR-02C seats, paid legacy invoices';

    /** Legacy Zoho yearly VIP price quoted by HR. */
    private const BASE = 398.98;

    private const TAX = 39.90;

    private const TOTAL = 438.88;

    public function handle(CompanyBillingService $billingService, MembershipNumberGenerator $numbers): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $company = Company::query()->find(8);
        if (! $company || ! str_contains(strtolower((string) $company->name), 'connect 2')) {
            $this->error('Connect 2 Ministries (company id 8) not found.');

            return self::FAILURE;
        }

        $plan = Plan::query()->where('code', 'HR-02C')->first();
        if (! $plan) {
            $this->error('Plan HR-02C not found.');

            return self::FAILURE;
        }

        $owner = User::query()->find($company->owner_user_id);
        if (! $owner) {
            $this->error('Company owner user not found.');

            return self::FAILURE;
        }

        $seats = [
            [
                'key' => 'greg',
                'membership_id' => 38,
                'first_name' => 'Greg',
                'last_name' => 'Barshaw',
                'email' => 'erin@connect2ministries.org',
                'starts' => '2026-05-13',
                'ends' => '2027-05-13',
                'invoice_number' => 'C2M-2026-05-GREG',
            ],
            [
                'key' => 'bill',
                'membership_id' => 66,
                'first_name' => 'Bill',
                'last_name' => 'Price',
                'email' => 'amitchell@connect2ministries.org',
                'starts' => '2026-01-02',
                'ends' => '2027-01-02',
                'invoice_number' => 'C2M-2026-01-BILL',
            ],
            [
                'key' => 'charles',
                'membership_id' => null,
                'first_name' => 'Charles',
                'last_name' => 'Miller',
                'email' => null,
                'starts' => '2026-10-08',
                'ends' => '2027-10-08',
                'invoice_number' => 'C2M-2026-10-CHARLES',
            ],
        ];

        $this->info('Company: #'.$company->id.' '.$company->name);
        $this->info('HR rename: "'.$owner->name.'" → "Erin Beatty" <'.$owner->email.'>');
        $this->table(
            ['Seat', 'Membership', 'Coverage', 'Invoice', 'Amount'],
            collect($seats)->map(fn (array $s) => [
                $s['first_name'].' '.$s['last_name'],
                $s['membership_id'] ? '#'.$s['membership_id'].' (attach)' : '(create)',
                $s['starts'].' → '.$s['ends'],
                $s['invoice_number'],
                '$'.number_format(self::TOTAL, 2).' ('.self::BASE.' + tax '.self::TAX.')',
            ])->all()
        );

        if ($dryRun) {
            $this->warn('Dry run — no changes written.');

            return self::SUCCESS;
        }

        DB::transaction(function () use ($company, $owner, $plan, $seats, $billingService, $numbers) {
            $owner->forceFill(['name' => 'Erin Beatty'])->save();

            foreach ($seats as $seat) {
                $starts = Carbon::parse($seat['starts'])->startOfDay();
                $ends = Carbon::parse($seat['ends'])->startOfDay();
                $paidAt = $starts->copy();

                if ($seat['membership_id']) {
                    $membership = Membership::query()->findOrFail($seat['membership_id']);
                    $membership->forceFill([
                        'company_id' => $company->id,
                        'plan_id' => $plan->id,
                        'coverage_starts_on' => $starts->toDateString(),
                        'coverage_ends_on' => $ends->toDateString(),
                        'status' => Membership::STATUS_ACTIVE,
                        'billing_provider' => 'company',
                        'payment_base_amount' => self::BASE,
                        'payment_tax_amount' => self::TAX,
                        'payment_total_amount' => self::TOTAL,
                        'payment_billing_interval' => 'yearly',
                        'paid_at' => $paidAt,
                    ])->save();
                } else {
                    $existing = Membership::query()
                        ->where('company_id', $company->id)
                        ->whereHas('members', function ($q) use ($seat) {
                            $q->where('first_name', $seat['first_name'])
                                ->where('last_name', $seat['last_name']);
                        })
                        ->first();

                    if ($existing) {
                        $membership = $existing;
                        $membership->forceFill([
                            'plan_id' => $plan->id,
                            'coverage_starts_on' => $starts->toDateString(),
                            'coverage_ends_on' => $ends->toDateString(),
                            'status' => Membership::STATUS_ACTIVE,
                            'billing_provider' => 'company',
                            'account_user_id' => null,
                            'payment_base_amount' => self::BASE,
                            'payment_tax_amount' => self::TAX,
                            'payment_total_amount' => self::TOTAL,
                            'payment_billing_interval' => 'yearly',
                            'paid_at' => $paidAt,
                        ])->save();
                    } else {
                        $membership = Membership::create([
                            'membership_number' => $numbers->nextImportNumber(),
                            'plan_id' => $plan->id,
                            'account_user_id' => null,
                            'company_id' => $company->id,
                            'partner_id' => null,
                            'coverage_starts_on' => $starts->toDateString(),
                            'coverage_ends_on' => $ends->toDateString(),
                            'auto_renew' => true,
                            'status' => Membership::STATUS_ACTIVE,
                            'billing_provider' => 'company',
                            'payment_base_amount' => self::BASE,
                            'payment_tax_amount' => self::TAX,
                            'payment_total_amount' => self::TOTAL,
                            'payment_billing_interval' => 'yearly',
                            'paid_at' => $paidAt,
                        ]);

                        Member::create([
                            'membership_id' => $membership->id,
                            'is_primary' => true,
                            'first_name' => $seat['first_name'],
                            'last_name' => $seat['last_name'],
                            'email' => $seat['email'],
                            'qr_token' => (string) Str::uuid(),
                        ]);
                    }
                }

                $description = sprintf(
                    'Connect 2 Ministries — %s %s — HR-02C VIP Individual yearly (legacy $%s + tax $%s)',
                    $seat['first_name'],
                    $seat['last_name'],
                    number_format(self::BASE, 2, '.', ''),
                    number_format(self::TAX, 2, '.', '')
                );

                $payment = CompanyPayment::query()
                    ->where('company_id', $company->id)
                    ->where('invoice_number', $seat['invoice_number'])
                    ->first();

                $attrs = [
                    'company_id' => $company->id,
                    'invoice_number' => $seat['invoice_number'],
                    'description' => $description,
                    'employee_count' => 1,
                    'billing_interval' => 'yearly',
                    'subtotal' => self::BASE,
                    'tax' => self::TAX,
                    'amount' => self::TOTAL,
                    'currency' => 'USD',
                    'status' => CompanyPayment::STATUS_PAID,
                    'provider' => 'external',
                    'provider_reference' => 'zoho-migration-c2m',
                    'paid_at' => $paidAt,
                    'due_at' => $paidAt,
                ];

                if ($payment) {
                    $payment->forceFill($attrs)->save();
                } else {
                    $payment = new CompanyPayment($attrs);
                    $payment->created_at = $paidAt;
                    $payment->updated_at = $paidAt;
                    $payment->save();
                }

                $this->line('OK '.$seat['first_name'].' '.$seat['last_name'].' → MS#'.$membership->id.' / '.$seat['invoice_number']);
            }

            $billingService->recalculate($company->fresh());
        });

        $this->info('Done. Active company seats: '.Membership::query()->where('company_id', $company->id)->where('status', 'active')->count());
        $this->info('Paid invoices: '.CompanyPayment::query()->where('company_id', $company->id)->where('status', 'paid')->count());

        return self::SUCCESS;
    }
}
