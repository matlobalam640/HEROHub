<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanyPayment;
use App\Models\Member;
use App\Models\Membership;
use App\Models\Plan;
use App\Services\CompanyBillingService;
use App\Support\MembershipNumberGenerator;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MigratePahoEmployeesCommand extends Command
{
    protected $signature = 'hero:migrate-paho-employees
                            {--csv= : Path to first_name,last_name CSV (default: database/data/paho-personnel.csv)}
                            {--dry-run : Preview changes without writing}
                            {--force : Re-run even if PAHO already has migrated invoices}';

    protected $description = 'Migrate PAHO roster onto HB-04A (loginless), tax-exempt, $23.95/mo, paid invoices on the 10th Jun–Nov 2026';

    public function handle(CompanyBillingService $billingService, MembershipNumberGenerator $numbers): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $csvPath = (string) ($this->option('csv') ?: database_path('data/paho-personnel.csv'));

        if (! is_file($csvPath)) {
            $this->error('CSV not found: '.$csvPath);

            return self::FAILURE;
        }

        $company = Company::query()
            ->where(function ($query) {
                $query->whereRaw('LOWER(name) = ?', ['paho'])
                    ->orWhere('name', 'like', 'PAHO%');
            })
            ->orderBy('id')
            ->first();

        if (! $company) {
            $this->error('Company PAHO not found.');

            return self::FAILURE;
        }

        $plan = Plan::query()
            ->whereRaw('UPPER(code) = ?', ['HB-04A'])
            ->where('active', true)
            ->first();

        if (! $plan) {
            $this->error('Active plan HB-04A not found.');

            return self::FAILURE;
        }

        $rows = $this->readPersonnelCsv($csvPath);
        if ($rows === []) {
            $this->error('No personnel rows found in CSV.');

            return self::FAILURE;
        }

        $rate = 23.95;
        $start = Carbon::parse('2026-06-10')->startOfDay();
        $invoiceDates = [
            '2026-06-10',
            '2026-07-10',
            '2026-08-10',
            '2026-09-10',
            '2026-10-10',
            '2026-11-10',
        ];

        $existingNames = Membership::query()
            ->where('company_id', $company->id)
            ->with('members')
            ->get()
            ->mapWithKeys(function (Membership $membership) {
                $primary = $membership->members->firstWhere('is_primary', true) ?? $membership->members->first();
                if (! $primary) {
                    return [];
                }
                $key = $this->nameKey($primary->first_name, $primary->last_name);

                return [$key => $membership->id];
            })
            ->all();

        $toCreate = [];
        $skipped = 0;
        foreach ($rows as $row) {
            $key = $this->nameKey($row['first_name'], $row['last_name']);
            if (isset($existingNames[$key])) {
                $skipped++;

                continue;
            }
            $toCreate[] = $row;
            $existingNames[$key] = 0;
        }

        $employeeCountAfter = count($existingNames);
        // Prefer imported active count after create; for preview use current + new.
        $projectedCount = Membership::query()
            ->where('company_id', $company->id)
            ->where('status', 'active')
            ->count() + count($toCreate);

        $subtotal = round($projectedCount * $rate, 2);

        $this->info('Company: '.$company->name.' (#'.$company->id.')');
        $this->info('Plan: '.$plan->code.' — '.$plan->name);
        $this->info('CSV rows: '.count($rows).' · to create: '.count($toCreate).' · skip existing names: '.$skipped);
        $this->info('Tax-exempt: yes · override: $'.$rate.'/employee/month');
        $this->info('Coverage start: '.$start->toDateString());
        $this->info('Invoices (paid, tax $0): '.implode(', ', $invoiceDates).' @ $'.number_format($subtotal, 2).' each ('.$projectedCount.' × '.$rate.')');

        if ($dryRun) {
            $this->warn('Dry run only — no changes written.');

            return self::SUCCESS;
        }

        DB::transaction(function () use (
            $company,
            $plan,
            $toCreate,
            $numbers,
            $start,
            $rate,
            $invoiceDates,
            $billingService,
            &$employeeCountAfter,
        ) {
            $company->forceFill([
                'tax_exempt' => true,
                'tax_exempt_set_at' => now(),
                'tax_exempt_note' => 'PAHO migration — tax exempt organization',
                'billing_per_employee_override' => $rate,
            ])->save();

            $ends = $start->copy()->addYear();

            foreach ($toCreate as $row) {
                $membership = Membership::create([
                    'membership_number' => $numbers->nextImportNumber(2026),
                    'plan_id' => $plan->id,
                    'account_user_id' => null,
                    'company_id' => $company->id,
                    'partner_id' => null,
                    'coverage_starts_on' => $start->toDateString(),
                    'coverage_ends_on' => $ends->toDateString(),
                    'auto_renew' => true,
                    'status' => 'active',
                    'billing_provider' => 'company',
                ]);

                Member::create([
                    'membership_id' => $membership->id,
                    'is_primary' => true,
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'date_of_birth' => null,
                    'phone' => null,
                    'email' => null,
                    'qr_token' => (string) Str::uuid(),
                ]);
            }

            $employeeCountAfter = Membership::query()
                ->where('company_id', $company->id)
                ->where('status', 'active')
                ->count();

            // Legacy Zoho invoices were billed for 130 seats; roster may include later adds.
            $legacyInvoiceCount = 130;
            $invoiceSubtotal = round($legacyInvoiceCount * $rate, 2);

            foreach ($invoiceDates as $date) {
                $invoiceNumber = 'PAHO-'.Carbon::parse($date)->format('Y-m');
                $existing = CompanyPayment::query()
                    ->where('company_id', $company->id)
                    ->where('invoice_number', $invoiceNumber)
                    ->first();

                if ($existing) {
                    $existing->forceFill([
                        'description' => 'PAHO monthly membership — '.$legacyInvoiceCount.' employees × $'.$rate.' (Zoho migration)',
                        'employee_count' => $legacyInvoiceCount,
                        'subtotal' => $invoiceSubtotal,
                        'tax' => 0,
                        'amount' => $invoiceSubtotal,
                    ])->save();

                    continue;
                }

                $paidAt = Carbon::parse($date)->startOfDay();
                $payment = new CompanyPayment([
                    'company_id' => $company->id,
                    'invoice_number' => $invoiceNumber,
                    'description' => 'PAHO monthly membership — '.$legacyInvoiceCount.' employees × $'.$rate.' (Zoho migration)',
                    'employee_count' => $legacyInvoiceCount,
                    'billing_interval' => 'monthly',
                    'subtotal' => $invoiceSubtotal,
                    'tax' => 0,
                    'amount' => $invoiceSubtotal,
                    'currency' => 'USD',
                    'status' => 'paid',
                    'provider' => 'external',
                    'provider_reference' => 'zoho-migration',
                    'paid_at' => $paidAt,
                ]);
                $payment->created_at = $paidAt;
                $payment->updated_at = $paidAt;
                $payment->save();
            }

            $billingService->recalculate($company->fresh());
        });

        $this->info('Created '.count($toCreate).' memberships. Active headcount: '.$employeeCountAfter.'.');
        $this->info('Done.');

        return self::SUCCESS;
    }

    /**
     * @return list<array{first_name: string, last_name: string}>
     */
    private function readPersonnelCsv(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return [];
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);

            return [];
        }

        $map = array_flip(array_map(fn ($h) => strtolower(trim((string) $h)), $header));
        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            $first = trim((string) ($row[$map['first_name'] ?? -1] ?? ''));
            $last = trim((string) ($row[$map['last_name'] ?? -1] ?? ''));
            if ($first === '' && $last === '') {
                continue;
            }
            $rows[] = [
                'first_name' => $first,
                'last_name' => $last,
            ];
        }

        fclose($handle);

        return $rows;
    }

    private function nameKey(string $first, string $last): string
    {
        $normalize = static fn (string $value) => preg_replace('/\s+/', ' ', strtolower(trim($value))) ?? '';

        return $normalize($first).'|'.$normalize($last);
    }
}
