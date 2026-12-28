<?php

namespace App\Services;

use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CompanyEmployeeDraftCsvService
{
    /** @var list<string> */
    public const REQUIRED_COLUMNS = ['first_name', 'last_name', 'plan_code', 'billing_interval'];

    public function __construct(
        private readonly CompanyEmployeeDraftService $draftService = new CompanyEmployeeDraftService(),
    ) {}

    public function sampleCsvContents(): string
    {
        $headers = implode(',', ['first_name', 'last_name', 'email', 'date_of_birth', 'arrival_date', 'phone', 'position', 'duty_station', 'plan_code', 'billing_interval']);

        return $headers."\n"
            ."John,Smith,,1990-05-15,2026-12-01,+1 555 010 1001,Staff,Port-au-Prince,HB-01,yearly\n"
            ."Jane,Doe,,1988-11-02,2026-12-15,+1 555 010 1002,Manager,Tabarre,HB-02,yearly\n";
    }

    /**
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     summary: array{valid:int, warn:int, error:int},
     *     messages: list<string>
     * }
     */
    public function analyzeFile(Company $company, string $csvPath, bool $requirePhone = false): array
    {
        [$headers, $rawRows] = $this->readCsv($csvPath);
        $map = array_flip($headers);

        foreach (self::REQUIRED_COLUMNS as $required) {
            if (! isset($map[$required])) {
                throw ValidationException::withMessages([
                    'file' => 'Missing required column: '.$required,
                ]);
            }
        }

        $plansByCode = Plan::query()
            ->where('active', true)
            ->whereIn('category', BusinessPlanCheckoutService::ALLOWED_CATEGORIES)
            ->get()
            ->keyBy(fn (Plan $plan) => strtoupper((string) $plan->code));

        $existingEmails = $this->draftService->pendingDrafts($company)
            ->pluck('email')
            ->map(fn ($e) => strtolower((string) $e))
            ->all();

        $seenInFile = [];
        $rows = [];
        $summary = ['valid' => 0, 'warn' => 0, 'error' => 0];
        $messages = [];

        foreach ($rawRows as $index => $csvRow) {
            $line = $index + 2;
            $first = trim((string) ($csvRow[$map['first_name']] ?? ''));
            $last = trim((string) ($csvRow[$map['last_name']] ?? ''));
            $email = isset($map['email'])
                ? strtolower(trim((string) ($csvRow[$map['email']] ?? '')))
                : '';
            $planCode = strtoupper(trim((string) ($csvRow[$map['plan_code']] ?? '')));
            $interval = strtolower(trim((string) ($csvRow[$map['billing_interval']] ?? '')));
            $dob = isset($map['date_of_birth'])
                ? trim((string) ($csvRow[$map['date_of_birth']] ?? ''))
                : (isset($map['dob']) ? trim((string) ($csvRow[$map['dob']] ?? '')) : '');
            $arrival = isset($map['arrival_date'])
                ? trim((string) ($csvRow[$map['arrival_date']] ?? ''))
                : (isset($map['plan_start_date']) ? trim((string) ($csvRow[$map['plan_start_date']] ?? '')) : '');
            $phone = isset($map['phone']) ? trim((string) ($csvRow[$map['phone']] ?? '')) : '';
            $position = isset($map['position'])
                ? trim((string) ($csvRow[$map['position']] ?? ''))
                : (isset($map['contract_type']) ? trim((string) ($csvRow[$map['contract_type']] ?? '')) : '');
            $dutyStation = isset($map['duty_station'])
                ? trim((string) ($csvRow[$map['duty_station']] ?? ''))
                : (isset($map['duty station']) ? trim((string) ($csvRow[$map['duty station']] ?? '')) : '');

            // Plan CSV templates prefill plan columns and leave employee cells blank.
            if ($first === '' && $last === '') {
                continue;
            }

            $issues = [];
            $level = 'valid';

            if ($first === '') {
                $issues[] = 'first_name is required.';
                $level = 'error';
            }
            if ($last === '') {
                $issues[] = 'last_name is required.';
                $level = 'error';
            }
            if ($requirePhone && $phone === '') {
                $issues[] = 'phone is required.';
                $level = 'error';
            }
            if ($email !== '') {
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $issues[] = 'email must be a valid address when provided.';
                    $level = 'error';
                } elseif (isset($seenInFile[$email])) {
                    $issues[] = 'Duplicate email in this file (also line '.$seenInFile[$email].').';
                    $level = 'error';
                } elseif (in_array($email, $existingEmails, true)) {
                    $issues[] = 'Email already has a pending draft for this company.';
                    $level = 'error';
                }
            }

            $plan = $plansByCode->get($planCode);
            if ($planCode === '' || ! $plan) {
                $issues[] = 'plan_code must match an active business/retail plan.';
                $level = 'error';
            }

            if ($interval === '') {
                $issues[] = 'billing_interval is required (yearly, monthly, or onetime).';
                $level = 'error';
            } elseif (! in_array($interval, ['yearly', 'monthly', 'onetime'], true)) {
                $issues[] = 'billing_interval must be yearly, monthly, or onetime.';
                $level = 'error';
            }

            if ($dob !== '') {
                $validator = Validator::make(['date_of_birth' => $dob], [
                    'date_of_birth' => ['date', 'before_or_equal:today'],
                ]);
                if ($validator->fails()) {
                    $issues[] = 'date_of_birth must be a valid past date (YYYY-MM-DD).';
                    $level = 'error';
                }
            }

            if ($arrival !== '') {
                $validator = Validator::make(['arrival_date' => $arrival], [
                    'arrival_date' => ['date'],
                ]);
                if ($validator->fails()) {
                    $issues[] = 'arrival_date must be a valid date (YYYY-MM-DD). Used as plan start for short-term coverage.';
                    $level = 'error';
                }
            }

            if ($email !== '') {
                $seenInFile[$email] = $line;
            }

            if ($level === 'error') {
                $summary['error']++;
            } elseif ($level === 'warn') {
                $summary['warn']++;
            } else {
                $summary['valid']++;
            }

            $rows[] = [
                'line' => $line,
                'level' => $level,
                'issues' => $issues,
                'first_name' => $first,
                'last_name' => $last,
                'email' => $email,
                'phone' => $phone !== '' ? $phone : null,
                'position' => $position !== '' ? $position : null,
                'duty_station' => $dutyStation !== '' ? $dutyStation : null,
                'date_of_birth' => $dob !== '' ? $dob : null,
                'arrival_date' => $arrival !== '' ? $arrival : null,
                'plan_code' => $planCode,
                'plan_id' => $plan?->id,
                'billing_interval' => $interval,
            ];

            foreach ($issues as $issue) {
                $messages[] = "Line {$line}: {$issue}";
            }
        }

        return compact('rows', 'summary', 'messages');
    }

    /**
     * @return array{created:int, skipped:int, messages:list<string>}
     */
    public function importFile(Company $company, string $csvPath, ?User $actor = null): array
    {
        $analysis = $this->analyzeFile($company, $csvPath);
        $created = 0;
        $skipped = 0;
        $messages = [];

        foreach ($analysis['rows'] as $row) {
            if ($row['level'] === 'error' || empty($row['plan_id'])) {
                $skipped++;

                continue;
            }

            try {
                $this->draftService->createDraft($company, [
                    'first_name' => $row['first_name'],
                    'last_name' => $row['last_name'],
                    'email' => $row['email'],
                    'phone' => $row['phone'],
                    'date_of_birth' => $row['date_of_birth'],
                    'arrival_date' => $row['arrival_date'],
                    'plan_id' => $row['plan_id'],
                    'billing_interval' => $row['billing_interval'],
                ], $actor);
                $created++;
            } catch (ValidationException $e) {
                $skipped++;
                $firstError = collect($e->errors())->flatten()->first() ?: 'Could not create draft.';
                $messages[] = 'Line '.$row['line'].': '.$firstError;
            }
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'messages' => array_values(array_merge($analysis['messages'], $messages)),
        ];
    }

    /**
     * @return array{0: list<string>, 1: list<list<string|null>>}
     */
    private function readCsv(string $csvPath): array
    {
        $handle = fopen($csvPath, 'r');
        if ($handle === false) {
            throw ValidationException::withMessages(['file' => 'Could not read the CSV file.']);
        }

        $headerRow = fgetcsv($handle);
        if ($headerRow === false) {
            fclose($handle);
            throw ValidationException::withMessages(['file' => 'The CSV file is empty.']);
        }

        $headers = array_map(function ($h) {
            $header = strtolower(trim((string) $h));

            return preg_replace('/^\xEF\xBB\xBF/', '', $header) ?? $header;
        }, $headerRow);
        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            $rows[] = $row;
        }
        fclose($handle);

        return [$headers, $rows];
    }
}
