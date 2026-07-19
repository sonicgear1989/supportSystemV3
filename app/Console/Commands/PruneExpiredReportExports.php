<?php

namespace App\Console\Commands;

use App\Models\ReportExport;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Throwable;

class PruneExpiredReportExports extends Command
{
    protected $signature = 'reports:prune
        {--dry-run : Count expired files without changing storage or records}';

    protected $description = 'Remove expired private report files while retaining their export history';

    public function handle(): int
    {
        $query = ReportExport::query()
            ->where('status', 'ready')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());

        $count = (clone $query)->count();

        if ((bool) $this->option('dry-run')) {
            $this->info("{$count} expired report file(s) would be pruned.");

            return self::SUCCESS;
        }

        $pruned = 0;
        $failed = 0;

        $query->orderBy('id')->chunkById(100, function (Collection $exports) use (&$pruned, &$failed): void {
            foreach ($exports as $export) {
                try {
                    if (filled($export->disk) && filled($export->path)) {
                        $disk = Storage::disk($export->disk);
                        if ($disk->exists($export->path) && ! $disk->delete($export->path)) {
                            throw new \RuntimeException('Private storage did not confirm deletion.');
                        }
                        if ($disk->exists($export->path)) {
                            throw new \RuntimeException('Private storage still contains the expired file.');
                        }
                    }

                    $export->forceFill([
                        'status' => 'expired',
                        'disk' => null,
                        'path' => null,
                    ])->save();
                    $pruned++;
                } catch (Throwable $exception) {
                    $failed++;
                    $this->warn("Could not prune {$export->public_id}: {$exception->getMessage()}");
                }
            }
        });

        $this->info("Pruned {$pruned} expired report file(s).");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
