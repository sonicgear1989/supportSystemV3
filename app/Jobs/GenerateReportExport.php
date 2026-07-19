<?php

namespace App\Jobs;

use App\Domain\Platform\Audit\RecordAudit;
use App\Domain\Reporting\GenerateReport;
use App\Models\ReportExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class GenerateReportExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $exportId)
    {
        $this->afterCommit();
    }

    public function handle(GenerateReport $generator): void
    {
        $generator->handle(ReportExport::query()->findOrFail($this->exportId));
    }

    public function failed(Throwable $exception): void
    {
        $export = ReportExport::query()->with('requester')->find($this->exportId);
        if ($export === null) {
            return;
        }

        $export->forceFill([
            'status' => 'failed',
            'failure_message' => 'The report could not be generated. Review the application logs with the export reference.',
            'completed_at' => now(),
        ])->save();

        app(RecordAudit::class)(
            $export->requester,
            'report.failed',
            $export,
            [],
            ['type' => $export->type->value, 'status' => 'failed'],
        );
    }
}
