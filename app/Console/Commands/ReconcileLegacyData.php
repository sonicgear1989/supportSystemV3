<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileLegacyData extends Command
{
    protected $signature = 'legacy:reconcile';

    protected $description = 'Compare legacy source row counts with imported target records';

    public function handle(): int
    {
        $datasets = [
            ['Users', 'portal_user', 'user_id', 'users'],
            ['Customer groups', 'portal_customergroup', 'customergroup_id', 'customer_groups'],
            ['Customers', 'portal_customer', 'customer_id', 'customers'],
            ['Contacts', 'portal_pic', 'pic_id', 'contacts'],
            ['Customer notes', 'portal_customernote', 'customernote_id', 'customer_notes'],
            ['Coverage', 'portal_customer_engineer', 'customer_engineer_id', 'customer_engineer_coverage'],
            ['Cases', 'portal_case', 'case_id', 'case_records'],
            ['Case activities', 'portal_casefeedback', 'casefeedback_id', 'case_activities'],
            ['Case followers', 'portal_casefollower', 'casefollower_id', 'case_followers'],
            ['Jobs', 'portal_service', 'service_id', 'job_sheets'],
            ['Job links', 'portal_servicecase', 'servicecase', 'job_case_links'],
            ['Time logs', 'portal_serviceline', 'serviceline_id', 'time_logs'],
        ];
        $failed = false;
        $rows = [];
        foreach ($datasets as [$label, $sourceTable, $sourceKey, $targetTable]) {
            $sourceIds = DB::connection('legacy')->table($sourceTable)->where($sourceKey, '>', 0)->pluck($sourceKey)->map(static fn (mixed $id): int => (int) $id)->sort()->values()->all();
            $targetIds = DB::table($targetTable)->whereNotNull('legacy_id')->pluck('legacy_id')->map(static fn (mixed $id): int => (int) $id)->sort()->values()->all();
            $source = count($sourceIds);
            $target = count($targetIds);
            $missing = array_values(array_diff($sourceIds, $targetIds));
            $extra = array_values(array_diff($targetIds, $sourceIds));
            $match = $missing === [] && $extra === [];
            $failed = $failed || ! $match;
            $detail = $match ? 'OK' : sprintf(
                'MISMATCH (missing: %s; extra: %s)',
                $this->sample($missing),
                $this->sample($extra),
            );
            $rows[] = [$label, $source, $target, $detail];
        }

        $this->table(['Dataset', 'Legacy', 'Imported', 'Result'], $rows);
        if ($failed) {
            $this->error('Reconciliation found mismatches. Review import warnings before cutover.');

            return self::FAILURE;
        }
        $this->info('All tracked datasets reconcile. Validate representative documents and reports next.');

        return self::SUCCESS;
    }

    /** @param list<int> $ids */
    private function sample(array $ids): string
    {
        if ($ids === []) {
            return 'none';
        }

        $sample = implode(', ', array_slice($ids, 0, 10));

        return count($ids) > 10 ? $sample.' … ('.count($ids).' total)' : $sample;
    }
}
