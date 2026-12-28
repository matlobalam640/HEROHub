<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CompanyEmployeeDraft;
use App\Models\CompanyPlanSeat;
use App\Models\OrganizationEnrollmentRequest;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class CompanyPlanEmployeeCsvService
{
    public function __construct(
        private readonly CompanyPlanSeatService $seatService = new CompanyPlanSeatService(),
        private readonly CompanyEmployeeProvisionService $provisionService = new CompanyEmployeeProvisionService(),
        private readonly CompanyEmployeeDraftService $draftService = new CompanyEmployeeDraftService(),
    ) {}

    /** @var list<string> */
    public const COLUMNS = [
        'plan_code',
        'plan_name',
        'family_size',
        'billing_interval',
        'auto_renew',
        'first_name',
        'last_name',
        'phone',
        'email',
        'date_of_birth',
        'arrival_date',
        'position',
        'duty_station',
    ];

    /**
     * @return list<array{
     *     key: string,
     *     plan_id: int,
     *     plan_code: string,
     *     plan_name: string,
     *     family_size: ?int,
     *     family_label: string,
     *     billing_interval: string,
     *     auto_renew: bool,
     *     purchased_qty: int,
     *     remaining_qty: int,
     *     filename: string
     * }>
     */
    public function filesFor(Company $company): array
    {
        $lines = $this->planLines($company);
        $files = [];
        $usedKeys = [];

        foreach ($lines as $line) {
            $baseKey = $line['plan_id'].'-'.$line['billing_interval'];
            if ($line['family_size']) {
                $baseKey .= '-'.$line['family_size'];
            }

            $key = $baseKey;
            $suffix = 2;
            while (isset($usedKeys[$key])) {
                $key = $baseKey.'-'.$suffix;
                $suffix++;
            }
            $usedKeys[$key] = true;

            $files[] = $line + [
                'key' => $key,
                'filename' => $this->filename($company, $line['plan_code'], $line['billing_interval'], $line['family_size']),
            ];
        }

        return $files;
    }

    public function csvContents(Company $company, string $key): ?array
    {
        foreach ($this->filesFor($company) as $file) {
            if ($file['key'] === $key) {
                return [
                    'filename' => $file['filename'],
                    'contents' => $this->buildCsv($file),
                ];
            }
        }

        return null;
    }

    /**
     * @return array{filename: string, path: string}|null
     */
    public function zipFor(Company $company): ?array
    {
        $files = $this->filesFor($company);
        if ($files === []) {
            return null;
        }

        $path = tempnam(sys_get_temp_dir(), 'plan-csv-');
        if ($path === false) {
            return null;
        }

        $zipPath = $path.'.zip';
        @unlink($path);

        $zip = new ZipArchive();
        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return null;
        }

        foreach ($files as $file) {
            $zip->addFromString($file['filename'], $this->buildCsv($file));
        }
        $zip->close();

        return [
            'filename' => Str::slug($company->name ?: 'company').'-employee-plan-csvs.zip',
            'path' => $zipPath,
        ];
    }

    /**
     * Add filled CSV rows. Prepaid seats are used first; leftover rows become drafts
     * or already-paid activations, matching the company employee flows.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{activated: int, drafted: int, paid: int, skipped: int, messages: list<string>}
     */
    public function importRows(
        Company $company,
        array $rows,
        ?User $actor = null,
        string $overflow = 'draft',
        ?string $invoiceReference = null,
        ?string $paymentSource = null,
    ): array {
        $activated = 0;
        $drafted = 0;
        $paid = 0;
        $skipped = 0;
        $messages = [];
        $paidDrafts = [];

        foreach ($rows as $row) {
            $planId = (int) ($row['plan_id'] ?? 0);
            $interval = strtolower((string) ($row['billing_interval'] ?? 'yearly'));

            try {
                if ($planId > 0 && $this->seatService->remaining($company->fresh(), $planId, $interval) > 0) {
                    $this->provisionService->activateFromPrepaid($company, $row);
                    $activated++;

                    continue;
                }

                if ($overflow === 'already_paid') {
                    $draft = $this->draftService->createDraft($company, [
                        ...$row,
                        'payment_decision' => CompanyEmployeeDraft::PAYMENT_ALREADY_PAID,
                        'invoice_reference' => $invoiceReference,
                        'payment_source' => $paymentSource,
                    ], $actor);
                    $paidDrafts[] = $draft;
                    $paid++;

                    continue;
                }

                $this->draftService->createDraft($company, $row, $actor);
                $drafted++;
            } catch (ValidationException $e) {
                $skipped++;
                $firstError = collect($e->errors())->flatten()->first() ?: 'Could not add employee.';
                $messages[] = 'Line '.($row['line'] ?? '?').': '.$firstError;
            }
        }

        return [
            'activated' => $activated,
            'drafted' => $drafted,
            'paid' => $paid,
            'paid_drafts' => $paidDrafts,
            'skipped' => $skipped,
            'messages' => $messages,
        ];
    }

    /**
     * @param  array{
     *     plan_code: string,
     *     plan_name: string,
     *     family_size: ?int,
     *     family_label: string,
     *     billing_interval: string,
     *     auto_renew: bool,
     *     remaining_qty: int
     * }  $file
     */
    public function buildCsv(array $file): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, self::COLUMNS);

        $blankEmployee = ['', '', '', '', '', '', '', ''];
        $prefilled = [
            $file['plan_code'],
            $file['plan_name'],
            $file['family_label'],
            $file['billing_interval'],
            $file['auto_renew'] ? 'yes' : 'no',
        ];

        for ($i = 0; $i < $file['remaining_qty']; $i++) {
            fputcsv($handle, array_merge($prefilled, $blankEmployee));
        }

        rewind($handle);
        $csv = stream_get_contents($handle) ?: '';
        fclose($handle);

        return $csv;
    }

    /**
     * @return list<array{
     *     plan_id: int,
     *     plan_code: string,
     *     plan_name: string,
     *     family_size: ?int,
     *     family_label: string,
     *     billing_interval: string,
     *     auto_renew: bool,
     *     purchased_qty: int,
     *     remaining_qty: int
     * }>
     */
    private function planLines(Company $company): array
    {
        $enrollment = OrganizationEnrollmentRequest::query()
            ->where('converted_company_id', $company->id)
            ->orderByDesc('updated_at')
            ->first();

        $seats = CompanyPlanSeat::query()
            ->with('plan')
            ->where('company_id', $company->id)
            ->get()
            ->keyBy(fn (CompanyPlanSeat $seat) => $seat->plan_id.'|'.strtolower((string) $seat->billing_interval));

        $rawLines = [];
        if ($enrollment && is_array($enrollment->plan_quantities) && $enrollment->plan_quantities !== []) {
            $defaultInterval = strtolower((string) ($enrollment->billing_cycle ?: 'yearly'));
            foreach ($enrollment->plan_quantities as $row) {
                $planId = (int) ($row['plan_id'] ?? 0);
                $qty = (int) ($row['qty'] ?? 0);
                if ($planId < 1 || $qty < 1) {
                    continue;
                }
                $interval = strtolower((string) ($row['billing_interval'] ?? $defaultInterval));
                if (! in_array($interval, ['yearly', 'monthly', 'onetime'], true)) {
                    $interval = 'yearly';
                }
                $rawLines[] = [
                    'plan_id' => $planId,
                    'qty' => $qty,
                    'billing_interval' => $interval,
                    'family_size' => isset($row['family_size']) && (int) $row['family_size'] > 0 ? (int) $row['family_size'] : null,
                    'auto_renew' => array_key_exists('auto_renew', $row) ? (bool) $row['auto_renew'] : $interval !== 'onetime',
                    'code' => (string) ($row['code'] ?? ''),
                    'name' => (string) ($row['name'] ?? ''),
                ];
            }
        }

        if ($rawLines === []) {
            foreach ($seats as $seat) {
                $rawLines[] = [
                    'plan_id' => (int) $seat->plan_id,
                    'qty' => (int) $seat->purchased_qty,
                    'billing_interval' => strtolower((string) $seat->billing_interval),
                    'family_size' => null,
                    'auto_renew' => strtolower((string) $seat->billing_interval) !== 'onetime',
                    'code' => (string) ($seat->plan?->code ?? ''),
                    'name' => (string) ($seat->plan?->name ?? ''),
                ];
            }
        }

        $planIds = collect($rawLines)->pluck('plan_id')->unique()->all();
        $plans = Plan::query()->whereIn('id', $planIds)->get()->keyBy('id');

        $usedLeft = [];
        foreach ($seats as $key => $seat) {
            $usedLeft[$key] = (int) $seat->used_qty;
        }

        $lines = [];
        foreach ($rawLines as $row) {
            $plan = $plans->get($row['plan_id']);
            $seatKey = $row['plan_id'].'|'.$row['billing_interval'];
            $usedForLine = min($row['qty'], $usedLeft[$seatKey] ?? 0);
            $usedLeft[$seatKey] = max(0, ($usedLeft[$seatKey] ?? 0) - $usedForLine);

            $familySize = $row['family_size'];
            if (! $familySize && $plan?->isOrganizationFamilyPlan()) {
                $familySize = max(4, (int) ($plan->included_members ?: 4));
            }

            $familyLabel = '';
            if ($familySize && $plan) {
                $familyLabel = $plan->familySizeLabel($familySize);
            } elseif ($familySize) {
                $familyLabel = 'Family of '.$familySize;
            }

            $lines[] = [
                'plan_id' => $row['plan_id'],
                'plan_code' => strtoupper((string) ($plan?->code ?: $row['code'] ?: 'PLAN')),
                'plan_name' => (string) ($plan?->name ?: $row['name'] ?: 'Plan'),
                'family_size' => $familySize,
                'family_label' => $familyLabel,
                'billing_interval' => $row['billing_interval'],
                'auto_renew' => (bool) $row['auto_renew'],
                'purchased_qty' => $row['qty'],
                'remaining_qty' => max(0, $row['qty'] - $usedForLine),
            ];
        }

        return $lines;
    }

    private function filename(Company $company, string $planCode, string $interval, ?int $familySize): string
    {
        $parts = [
            Str::slug($company->name ?: 'company'),
            Str::slug($planCode),
            $interval,
        ];
        if ($familySize) {
            $parts[] = 'family-'.$familySize;
        }
        $parts[] = 'employees';

        return implode('-', $parts).'.csv';
    }
}
