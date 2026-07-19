<?php

namespace App\Console\Commands;

use App\Domain\Legacy\LegacyImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ImportLegacyData extends Command
{
    protected $signature = 'legacy:import
        {--dry-run : Validate the source and show row counts without writing}
        {--force : Allow a write import in production}';

    protected $description = 'Idempotently import the legacy support portal into the new domain schema';

    public function handle(LegacyImporter $importer): int
    {
        $legacyDatabase = config('database.connections.legacy.database');
        $legacyUsername = config('database.connections.legacy.username');
        if (blank($legacyDatabase) || blank($legacyUsername)) {
            $this->error('LEGACY_DB_DATABASE and LEGACY_DB_USERNAME are required. Use a SELECT-only account.');

            return self::FAILURE;
        }

        if (in_array(strtolower((string) $legacyUsername), ['root', 'admin', 'administrator'], true)) {
            $this->error('Refusing a privileged legacy database account. Configure a dedicated SELECT-only user.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        if (app()->isProduction() && ! $dryRun && ! $this->option('force')) {
            $this->error('Use --force to run a write import in production. Start with --dry-run.');

            return self::FAILURE;
        }

        $runId = null;
        if (! $dryRun) {
            $runId = DB::table('legacy_import_runs')->insertGetId([
                'public_id' => (string) Str::ulid(),
                'status' => 'running',
                'dry_run' => false,
                'started_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        try {
            $report = $importer->import($dryRun);
            if ($runId) {
                DB::table('legacy_import_runs')->where('id', $runId)->update([
                    'status' => 'complete',
                    'counts' => json_encode($report['counts'], JSON_THROW_ON_ERROR),
                    'warnings' => json_encode($report['warnings'], JSON_THROW_ON_ERROR),
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        } catch (Throwable $exception) {
            if ($runId) {
                DB::table('legacy_import_runs')->where('id', $runId)->update([
                    'status' => 'failed',
                    'warnings' => json_encode([str($exception->getMessage())->limit(1000)], JSON_THROW_ON_ERROR),
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
            }
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->table(['Dataset', 'Rows'], collect($report['counts'])->map(fn (int $count, string $name) => [$name, $count])->values()->all());
        foreach ($report['warnings'] as $warning) {
            $this->warn($warning);
        }
        $this->newLine();
        $this->info($dryRun ? 'Dry run complete; no target data was changed.' : 'Import complete. Run legacy:reconcile before cutover.');

        return self::SUCCESS;
    }
}
