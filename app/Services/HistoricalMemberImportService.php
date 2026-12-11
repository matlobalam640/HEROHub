<?php

namespace App\Services;

use App\Models\HistoricalMember;
use App\Models\HistoricalMemberPurchase;
use App\Models\Membership;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class HistoricalMemberImportService
{
    /**
     * @return array{
     *     imported: int,
     *     updated: int,
     *     purchases: int,
     *     linked_existing: int,
     *     skipped_rows: int,
     *     batch: string,
     *     errors: list<string>
     * }
     */
    public function importFromQuickBooksCsv(string $path, ?string $batch = null, bool $dryRun = false): array
    {
        $batch = $batch ?: ('qb-'.now()->format('Ymd-His'));
        $result = [
            'imported' => 0,
            'updated' => 0,
            'purchases' => 0,
            'linked_existing' => 0,
            'skipped_rows' => 0,
            'skipped_no_email' => 0,
            'removed_no_email' => 0,
            'batch' => $batch,
            'errors' => [],
        ];

        if (! is_readable($path)) {
            $result['errors'][] = 'CSV file is not readable: '.$path;

            return $result;
        }

        $handle = fopen($path, 'r');
        if ($handle === false) {
            $result['errors'][] = 'Could not open CSV file.';

            return $result;
        }

        $rows = [];
        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = $row;
        }
        fclose($handle);

        $headerIdx = null;
        foreach ($rows as $i => $row) {
            if (in_array('Member email', $row, true) && in_array('Product/Service full name', $row, true)) {
                $headerIdx = $i;
                break;
            }
        }

        if ($headerIdx === null) {
            $result['errors'][] = 'Could not find QuickBooks “Sales by Member Detail” header row.';

            return $result;
        }

        $header = $rows[$headerIdx];
        if (($header[0] ?? '') === '') {
            $header[0] = 'Section';
        }

        /** @var array<string, array<string, mixed>> $members */
        $members = [];

        foreach (array_slice($rows, $headerIdx + 1) as $row) {
            if (! is_array($row) || ! array_filter($row, fn ($v) => trim((string) $v) !== '')) {
                continue;
            }
            if (count($row) < count($header)) {
                $row = array_pad($row, count($header), '');
            }

            $data = array_combine($header, array_slice($row, 0, count($header)));
            if ($data === false) {
                $result['skipped_rows']++;

                continue;
            }

            $section = $this->clean($data['Section'] ?? '');
            if (Str::startsWith(Str::lower($section), 'total')) {
                $result['skipped_rows']++;

                continue;
            }

            $product = $this->clean($data['Product/Service full name'] ?? '');
            $txn = $this->clean($data['Transaction date'] ?? '');
            if ($product === '' && $txn === '') {
                $result['skipped_rows']++;

                continue;
            }
            if ($product === '' && $this->clean($data['Amount'] ?? '') === '') {
                $result['skipped_rows']++;

                continue;
            }

            $rawName = $this->clean($data['Member full name'] ?? ($data['Member'] ?? ''));
            $deleted = Str::contains(Str::lower($rawName), '(deleted)');
            $fullName = trim(preg_replace('/\s*\(deleted\)\s*/i', '', $rawName) ?? $rawName);
            $email = Str::lower($this->clean($data['Member email'] ?? ''));
            $email = ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) ? $email : null;
            // Newsletter / portal outreach needs email — skip QB rows without a usable address.
            if ($email === null) {
                $result['skipped_no_email']++;

                continue;
            }
            $phone = $this->clean($data['Member phone'] ?? '');
            $company = $this->clean($data['Member company'] ?? '');
            $salesRep = $this->clean($data['Sales Rep'] ?? '');
            $planCode = $this->extractPlanCode($product);
            $category = $this->classifyCategory($product, $planCode);
            $transactionOn = $this->parseDate($txn);
            $amount = $this->parseDecimal($data['Amount'] ?? null);
            $quantity = $this->parseDecimal($data['Quantity'] ?? null);
            $salesPrice = $this->parseDecimal($data['Sales price'] ?? null);
            $balance = $this->parseDecimal($data['Balance'] ?? null);
            $description = $this->clean($data['Description'] ?? '');

            $identityKey = $this->identityKey($email, $fullName, $phone, $company);
            if ($identityKey === null) {
                $result['skipped_rows']++;

                continue;
            }

            if (! isset($members[$identityKey])) {
                $members[$identityKey] = [
                    'identity_key' => $identityKey,
                    'full_name' => $fullName !== '' ? $fullName : null,
                    'email' => $email,
                    'phone' => $phone !== '' ? $phone : null,
                    'company_name' => $company !== '' ? $company : null,
                    'sales_rep' => $salesRep !== '' ? $salesRep : null,
                    'deleted_in_quickbooks' => $deleted,
                    'purchases' => [],
                ];
            }

            $member = &$members[$identityKey];
            if ($fullName !== '' && blank($member['full_name'])) {
                $member['full_name'] = $fullName;
            }
            if ($phone !== '' && blank($member['phone'])) {
                $member['phone'] = $phone;
            }
            if ($company !== '' && blank($member['company_name'])) {
                $member['company_name'] = $company;
            }
            if ($salesRep !== '' && blank($member['sales_rep'])) {
                $member['sales_rep'] = $salesRep;
            }
            if ($deleted) {
                $member['deleted_in_quickbooks'] = true;
            }

            $fingerprint = hash('sha256', implode('|', [
                $transactionOn?->toDateString() ?? $txn,
                $product,
                (string) $amount,
                (string) $quantity,
                $description,
            ]));

            $member['purchases'][] = [
                'transaction_on' => $transactionOn,
                'product_full_name' => $product !== '' ? $product : null,
                'plan_code' => $planCode,
                'category' => $category,
                'description' => $description !== '' ? $description : null,
                'quantity' => $quantity,
                'sales_price' => $salesPrice,
                'amount' => $amount,
                'balance' => $balance,
                'sales_rep' => $salesRep !== '' ? $salesRep : null,
                'fingerprint' => $fingerprint,
            ];
            unset($member);
        }

        if ($dryRun) {
            $result['imported'] = count($members);
            $result['purchases'] = array_sum(array_map(fn ($m) => count($m['purchases']), $members));

            return $result;
        }

        DB::transaction(function () use (&$result, $members, $batch) {
            // Remove any previously imported rows that had no email (older import behavior).
            $result['removed_no_email'] = HistoricalMember::query()
                ->where(function ($q) {
                    $q->whereNull('email')->orWhere('email', '');
                })
                ->delete();

            foreach ($members as $payload) {
                $summary = $this->summarizePurchases($payload['purchases']);
                $match = $this->resolvePortalMatch($payload['email'] ?? null);

                $attrs = [
                    'full_name' => $payload['full_name'],
                    'email' => $payload['email'],
                    'phone' => $payload['phone'],
                    'company_name' => $payload['company_name'],
                    'sales_rep' => $payload['sales_rep'],
                    'deleted_in_quickbooks' => (bool) $payload['deleted_in_quickbooks'],
                    'status' => $match['status'],
                    'last_plan_code' => $summary['last_plan_code'],
                    'last_product' => $summary['last_product'],
                    'last_category' => $summary['last_category'],
                    'last_amount' => $summary['last_amount'],
                    'first_purchase_on' => $summary['first_purchase_on'],
                    'last_purchase_on' => $summary['last_purchase_on'],
                    'transaction_count' => $summary['transaction_count'],
                    'membership_transaction_count' => $summary['membership_transaction_count'],
                    'previous_plan_codes' => $summary['previous_plan_codes'],
                    'categories_seen' => $summary['categories_seen'],
                    'matched_user_id' => $match['matched_user_id'],
                    'portal_match' => $match['portal_match'],
                    'import_batch' => $batch,
                    'source' => 'quickbooks',
                ];

                $existing = HistoricalMember::query()->where('identity_key', $payload['identity_key'])->first();
                if ($existing) {
                    // Never override an already-reactivated status downward if they still have active membership.
                    if ($existing->status === HistoricalMember::STATUS_REACTIVATED && $match['status'] === HistoricalMember::STATUS_INACTIVE) {
                        $attrs['status'] = HistoricalMember::STATUS_REACTIVATED;
                    }
                    $existing->fill($attrs)->save();
                    $member = $existing;
                    $result['updated']++;
                } else {
                    $member = HistoricalMember::query()->create([
                        'identity_key' => $payload['identity_key'],
                        ...$attrs,
                    ]);
                    $result['imported']++;
                }

                if ($match['portal_match'] === 'linked_existing') {
                    $result['linked_existing']++;
                }

                foreach ($payload['purchases'] as $purchase) {
                    $created = HistoricalMemberPurchase::query()->updateOrCreate(
                        [
                            'historical_member_id' => $member->id,
                            'fingerprint' => $purchase['fingerprint'],
                        ],
                        [
                            'transaction_on' => $purchase['transaction_on'],
                            'product_full_name' => $purchase['product_full_name'],
                            'plan_code' => $purchase['plan_code'],
                            'category' => $purchase['category'],
                            'description' => $purchase['description'],
                            'quantity' => $purchase['quantity'],
                            'sales_price' => $purchase['sales_price'],
                            'amount' => $purchase['amount'],
                            'balance' => $purchase['balance'],
                            'sales_rep' => $purchase['sales_rep'],
                        ]
                    );
                    if ($created->wasRecentlyCreated) {
                        $result['purchases']++;
                    }
                }
            }
        });

        return $result;
    }

    /**
     * Refresh inactive → reactivated when matched portal user has an active membership.
     */
    public function syncReactivationStatuses(): int
    {
        $updated = 0;
        HistoricalMember::query()
            ->whereNotNull('matched_user_id')
            ->orderBy('id')
            ->chunkById(200, function ($chunk) use (&$updated) {
                foreach ($chunk as $member) {
                    /** @var HistoricalMember $member */
                    $hasActive = Membership::query()
                        ->where('account_user_id', $member->matched_user_id)
                        ->where('status', Membership::STATUS_ACTIVE)
                        ->exists();

                    $desired = $hasActive
                        ? HistoricalMember::STATUS_REACTIVATED
                        : HistoricalMember::STATUS_INACTIVE;

                    if ($member->status !== $desired) {
                        $member->status = $desired;
                        $member->save();
                        $updated++;
                    }
                }
            });

        return $updated;
    }

    /**
     * @param  list<array<string, mixed>>  $purchases
     * @return array<string, mixed>
     */
    private function summarizePurchases(array $purchases): array
    {
        $dates = [];
        $planCodes = [];
        $categories = [];
        $membershipEvents = [];
        $transactionCount = count($purchases);
        $membershipCount = 0;

        foreach ($purchases as $purchase) {
            /** @var \Carbon\Carbon|null $on */
            $on = $purchase['transaction_on'];
            if ($on) {
                $dates[] = $on->toDateString();
            }
            $category = (string) ($purchase['category'] ?? '');
            if ($category === HistoricalMember::CATEGORY_ADJUSTMENT) {
                continue;
            }
            $membershipCount++;
            $code = $purchase['plan_code'] ?? null;
            if (filled($code)) {
                $planCodes[] = (string) $code;
            }
            if ($category !== '' && $category !== HistoricalMember::CATEGORY_OTHER) {
                $categories[] = $category;
            }
            $membershipEvents[] = $purchase;
        }

        usort($membershipEvents, function (array $a, array $b) {
            $ad = $a['transaction_on']?->timestamp ?? 0;
            $bd = $b['transaction_on']?->timestamp ?? 0;

            return $ad <=> $bd;
        });

        $last = $membershipEvents !== [] ? $membershipEvents[array_key_last($membershipEvents)] : null;
        sort($dates);

        return [
            'transaction_count' => $transactionCount,
            'membership_transaction_count' => $membershipCount,
            'first_purchase_on' => $dates[0] ?? null,
            'last_purchase_on' => $last['transaction_on'] ?? ($dates !== [] ? $dates[array_key_last($dates)] : null),
            'last_plan_code' => $last['plan_code'] ?? null,
            'last_product' => $last['product_full_name'] ?? null,
            'last_category' => $last['category'] ?? null,
            'last_amount' => $last['amount'] ?? null,
            'previous_plan_codes' => array_values(array_unique($planCodes)),
            'categories_seen' => array_values(array_unique($categories)),
        ];
    }

    /**
     * @return array{matched_user_id: ?int, portal_match: string, status: string}
     */
    private function resolvePortalMatch(?string $email): array
    {
        if ($email === null || $email === '') {
            return [
                'matched_user_id' => null,
                'portal_match' => 'no_email',
                'status' => HistoricalMember::STATUS_INACTIVE,
            ];
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [Str::lower($email)])->first();
        if (! $user) {
            return [
                'matched_user_id' => null,
                'portal_match' => 'none',
                'status' => HistoricalMember::STATUS_INACTIVE,
            ];
        }

        $hasActive = Membership::query()
            ->where('account_user_id', $user->id)
            ->where('status', Membership::STATUS_ACTIVE)
            ->exists();

        return [
            'matched_user_id' => $user->id,
            'portal_match' => 'linked_existing',
            'status' => $hasActive
                ? HistoricalMember::STATUS_REACTIVATED
                : HistoricalMember::STATUS_INACTIVE,
        ];
    }

    private function identityKey(?string $email, string $fullName, string $phone, string $company): ?string
    {
        if ($email) {
            return hash('sha256', 'email:'.Str::lower($email));
        }

        $name = Str::lower(trim($fullName));
        $phoneKey = Str::lower(trim($phone));
        $companyKey = Str::lower(trim($company));
        if ($name === '' && $phoneKey === '' && $companyKey === '') {
            return null;
        }

        return hash('sha256', 'noemail:'.$name.'|'.$phoneKey.'|'.$companyKey);
    }

    public function extractPlanCode(?string $product): ?string
    {
        $product = (string) $product;
        if (preg_match('/\b((?:HR|HB|HC)-[A-Z0-9]+(?:-[A-Z0-9]+)?)\b/i', $product, $m)) {
            return Str::upper($m[1]);
        }

        return null;
    }

    public function classifyCategory(?string $product, ?string $planCode): string
    {
        $p = Str::upper((string) $product);
        $c = Str::upper((string) $planCode);

        if (str_contains(str_replace([' ', '_'], '', $p), 'PMNTDISCOUNT')) {
            return HistoricalMember::CATEGORY_ADJUSTMENT;
        }
        if (str_contains($p, 'SMALL BUSINESS') || str_starts_with($c, 'HB-')) {
            return HistoricalMember::CATEGORY_SMALL_BUSINESS;
        }
        if (str_contains($p, 'CORPORATE') || str_starts_with($c, 'HC-')) {
            return HistoricalMember::CATEGORY_CORPORATE;
        }
        if (str_contains($p, 'VIP') || $this->isVipCode($c)) {
            return HistoricalMember::CATEGORY_RETAIL_VIP;
        }
        if (str_starts_with($c, 'HR-') || str_contains($p, 'RETAIL') || str_contains($p, 'NEW HERO')) {
            return HistoricalMember::CATEGORY_RETAIL_LOCAL;
        }

        return HistoricalMember::CATEGORY_OTHER;
    }

    private function isVipCode(string $code): bool
    {
        if (! str_starts_with($code, 'HR-')) {
            return false;
        }

        return str_contains(substr($code, 3), 'C');
    }

    private function parseDate(?string $value): ?Carbon
    {
        $value = $this->clean((string) $value);
        if ($value === '') {
            return null;
        }

        foreach (['m/d/Y', 'Y-m-d', 'd/m/Y'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $value)->startOfDay();
            } catch (\Throwable) {
                // try next
            }
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseDecimal(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }
        $raw = trim((string) $value);
        if ($raw === '') {
            return null;
        }
        $raw = str_replace([',', '$'], '', $raw);
        if (! is_numeric($raw)) {
            return null;
        }

        return round((float) $raw, 2);
    }

    private function clean(?string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
    }
}
