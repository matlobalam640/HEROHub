<?php

namespace App\Console\Commands;

use App\Services\HistoricalMemberImportService;
use Illuminate\Console\Command;

class ImportHistoricalMembersCommand extends Command
{
    protected $signature = 'hero:import-historical-members
        {--path= : Path to QuickBooks Sales by Member Detail CSV}
        {--dry-run : Parse and summarize without writing}
        {--sync-status : Only refresh inactive/reactivated from portal memberships}';

    protected $description = 'Import historical HERO members from a QuickBooks Sales by Member Detail CSV into the Historical Members module.';

    public function handle(HistoricalMemberImportService $service): int
    {
        if ($this->option('sync-status')) {
            $updated = $service->syncReactivationStatuses();
            $this->info("Updated reactivation status on {$updated} historical member(s).");

            return self::SUCCESS;
        }

        $path = (string) ($this->option('path') ?: database_path('data/quickbooks_sales_by_member_detail.csv'));
        if (! is_readable($path)) {
            $this->error('CSV not readable: '.$path);

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $this->info(($dryRun ? '[dry-run] ' : '').'Importing from '.$path);

        $result = $service->importFromQuickBooksCsv($path, dryRun: $dryRun);

        foreach ($result['errors'] as $error) {
            $this->error($error);
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Batch', $result['batch']],
                ['Members created', (string) $result['imported']],
                ['Members updated', (string) $result['updated']],
                ['New purchase rows', (string) $result['purchases']],
                ['Linked to existing portal users', (string) $result['linked_existing']],
                ['Skipped source rows', (string) $result['skipped_rows']],
                ['Skipped rows (no email)', (string) ($result['skipped_no_email'] ?? 0)],
                ['Removed prior no-email members', (string) ($result['removed_no_email'] ?? 0)],
            ]
        );

        if ($result['errors'] !== []) {
            return self::FAILURE;
        }

        if (! $dryRun) {
            $synced = $service->syncReactivationStatuses();
            $this->info("Synced reactivation status on {$synced} member(s).");
        }

        return self::SUCCESS;
    }
}
