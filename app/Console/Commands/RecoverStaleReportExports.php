<?php

namespace App\Console\Commands;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\ReportExport;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

class RecoverStaleReportExports extends Command
{
    protected $signature = 'reports:recover-stale';

    protected $description = 'Release report-export capacity held by abandoned queue or worker attempts';

    public function handle(RecordAudit $audit): int
    {
        $cutoff = now()->subMinutes(max(5, (int) config('reporting.stale_after_minutes', 10)));
        $recovered = 0;

        ReportExport::query()
            ->with('requester')
            ->where(function (Builder $query) use ($cutoff): void {
                $query->where(fn (Builder $queued) => $queued
                    ->where('status', 'queued')
                    ->where('created_at', '<=', $cutoff))
                    ->orWhere(fn (Builder $processing) => $processing
                        ->where('status', 'processing')
                        ->where('started_at', '<=', $cutoff));
            })
            ->orderBy('id')
            ->chunkById(100, function (Collection $exports) use ($audit, &$recovered): void {
                foreach ($exports as $export) {
                    $previous = $export->status;
                    $export->forceFill([
                        'status' => 'failed',
                        'failure_message' => 'The report did not finish in time. Queue it again or ask an administrator to review worker health.',
                        'completed_at' => now(),
                    ])->save();
                    $audit(
                        $export->requester,
                        'report.failed_stale',
                        $export,
                        ['status' => $previous],
                        ['status' => 'failed'],
                    );
                    Log::warning('Recovered stale report export.', [
                        'export' => $export->public_id,
                        'previous_status' => $previous,
                    ]);
                    $recovered++;
                }
            });

        $this->info("Recovered {$recovered} stale report export(s).");

        return self::SUCCESS;
    }
}
