<?php

namespace App\Domain\Reporting;

use App\Domain\Cases\Enums\ActivityAudience;
use App\Domain\Platform\Audit\RecordAudit;
use App\Domain\Reporting\Enums\ReportType;
use App\Models\CaseRecord;
use App\Models\Customer;
use App\Models\JobSheet;
use App\Models\ReportExport;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

class GenerateReport
{
    public function __construct(private readonly RecordAudit $audit) {}

    public function handle(ReportExport $export): void
    {
        $export->load('requester');
        $requester = $export->requester;
        if (! $requester instanceof User || ! $requester->isActive()) {
            throw new RuntimeException('The report requester is no longer active.');
        }
        Gate::forUser($requester)->authorize('createType', [ReportExport::class, $export->type]);
        if ($export->type->isMonthly() && blank(data_get($export->filters, 'customer'))) {
            throw new RuntimeException('Monthly reports require a customer filter.');
        }

        $export->forceFill([
            'status' => 'processing',
            'started_at' => now(),
            'failure_message' => null,
        ])->save();

        [$from, $to] = $this->dateRange($export);
        if ($from->diffInDays($to) > 731) {
            throw new RuntimeException('Report ranges cannot exceed two years.');
        }
        $customer = data_get($export->filters, 'customer');
        if (filled($customer) && ! Customer::query()->visibleTo($requester)->where('public_id', $customer)->exists()) {
            throw new RuntimeException('The report customer is not available to the requester.');
        }
        if ($export->type->isMonthly()) {
            $localFrom = $from->timezone(config('app.display_timezone'));
            $localTo = $to->timezone(config('app.display_timezone'));
            if (! $localFrom->isSameMonth($localTo) || ! $localFrom->isStartOfDay() || $localFrom->day !== 1 || $localTo->day !== $localTo->daysInMonth) {
                throw new RuntimeException('Monthly reports require one complete calendar month.');
            }
        }
        $rows = $this->rows($export, $requester, $from, $to);
        $directory = 'reports/'.now()->format('Y/m');
        $diskName = (string) config('reporting.disk', 'local');
        if (! Storage::disk($diskName)->makeDirectory($directory)) {
            throw new RuntimeException('Private report storage could not create the export directory.');
        }
        $filename = sprintf('%s_%s_%s.%s', $export->type->value, $from->format('Ymd'), $to->format('Ymd'), $export->type->format());
        $path = $directory.'/'.$export->public_id.'.'.$export->type->format();

        if ($export->type->format() === 'xlsx') {
            $this->writeSpreadsheet($path, $export->type, $from, $to, $rows);
            $mimeType = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
        } else {
            $this->writePdf($path, $export->type, $from, $to, $rows);
            $mimeType = 'application/pdf';
        }

        $export->forceFill([
            'status' => 'ready',
            'disk' => $diskName,
            'path' => $path,
            'original_name' => $filename,
            'mime_type' => $mimeType,
            'completed_at' => now(),
            'expires_at' => now()->addDays((int) config('reporting.retention_days', 30)),
        ])->save();

        ($this->audit)(
            $requester,
            'report.generated',
            $export,
            [],
            ['type' => $export->type->value, 'status' => 'ready'],
            ['filters' => $export->filters, 'row_count' => count($rows)],
        );
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function dateRange(ReportExport $export): array
    {
        $filters = $export->filters;
        $timezone = (string) config('app.display_timezone', 'Asia/Kuala_Lumpur');
        $from = CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->utc();
        $to = CarbonImmutable::parse($filters['to'], $timezone)->endOfDay()->utc();

        return [$from, $to];
    }

    /** @return list<array<string, int|string|null>> */
    private function rows(ReportExport $export, User $requester, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return match ($export->type) {
            ReportType::CaseSummary => $this->caseRows($export, $requester, $from, $to),
            ReportType::MonthlyByCase => $this->caseRows($export, $requester, $from, $to, true),
            ReportType::CaseResponse => $this->responseRows($export, $requester, $from, $to),
            ReportType::JobSummary, ReportType::MonthlyByJob => $this->jobRows($export, $requester, $from, $to, false, true),
            ReportType::JobSummaryInternal => $this->jobRows($export, $requester, $from, $to, true, false),
        };
    }

    /** @return list<array<string, int|string|null>> */
    private function caseRows(ReportExport $export, User $requester, CarbonImmutable $from, CarbonImmutable $to, bool $customerVisibleOnly = false): array
    {
        $query = CaseRecord::query()
            ->visibleTo($requester)
            ->with('handler:id,name')
            ->when($customerVisibleOnly, fn ($cases) => $cases->with([
                'activities' => fn ($activities) => $activities
                    ->where('audience', ActivityAudience::Customer->value)
                    ->oldest('created_at'),
            ]))
            ->whereBetween('reported_at', [$from, $to])
            ->when($customerVisibleOnly, fn ($query) => $query->where('customer_visible', true))
            ->when(filled(data_get($export->filters, 'customer')), fn ($query) => $query->whereHas('customer', fn ($customers) => $customers->where('public_id', data_get($export->filters, 'customer'))))
            ->when(filled(data_get($export->filters, 'status')), fn ($query) => $query->where('status', data_get($export->filters, 'status')))
            ->when(filled(data_get($export->filters, 'priority')), fn ($query) => $query->where('priority', data_get($export->filters, 'priority')))
            ->when(filled(data_get($export->filters, 'assignee')), fn ($query) => $query->whereHas('handler', fn ($handlers) => $handlers->where('public_id', data_get($export->filters, 'assignee'))))
            ->when(filled(data_get($export->filters, 'search')), function ($query) use ($export): void {
                $term = '%'.addcslashes((string) data_get($export->filters, 'search'), '%_\\').'%';
                $query->where(fn ($records) => $records->where('case_number', 'like', $term)->orWhere('title', 'like', $term)->orWhere('customer_name', 'like', $term));
            })
            ->orderBy('reported_at');

        return $this->bounded($query->limit($this->maxRows() + 1)->get())
            ->toBase()
            ->map(fn (CaseRecord $case): array => $customerVisibleOnly ? $this->monthlyCaseRow($case) : $this->caseRow($case))
            ->values()
            ->all();
    }

    /** @return list<array<string, int|string|null>> */
    private function responseRows(ReportExport $export, User $requester, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $query = CaseRecord::query()
            ->visibleTo($requester)
            ->with('handler:id,name')
            ->whereBetween('reported_at', [$from, $to])
            ->when(filled(data_get($export->filters, 'customer')), fn ($query) => $query->whereHas('customer', fn ($customers) => $customers->where('public_id', data_get($export->filters, 'customer'))))
            ->when(filled(data_get($export->filters, 'status')), fn ($query) => $query->where('status', data_get($export->filters, 'status')))
            ->when(filled(data_get($export->filters, 'assignee')), fn ($query) => $query->whereHas('handler', fn ($handlers) => $handlers->where('public_id', data_get($export->filters, 'assignee'))))
            ->when(filled(data_get($export->filters, 'search')), function ($query) use ($export): void {
                $term = '%'.addcslashes((string) data_get($export->filters, 'search'), '%_\\').'%';
                $query->where(fn ($records) => $records->where('case_number', 'like', $term)->orWhere('title', 'like', $term)->orWhere('customer_name', 'like', $term));
            })
            ->orderBy('reported_at');

        return $this->bounded($query->limit($this->maxRows() + 1)->get())
            ->toBase()
            ->map(fn (CaseRecord $case): array => $this->responseRow($case))
            ->values()
            ->all();
    }

    /** @return list<array<string, int|string|null>> */
    private function jobRows(
        ReportExport $export,
        User $requester,
        CarbonImmutable $from,
        CarbonImmutable $to,
        bool $internal,
        bool $customerVisibleOnly,
    ): array {
        $query = JobSheet::query()
            ->visibleTo($requester)
            ->with([
                'engineer:id,name',
                'timeLogs:id,job_sheet_id,started_at,ended_at,duration_minutes',
                'linkedCases' => fn ($query) => $query
                    ->when($customerVisibleOnly, fn ($cases) => $cases->where('case_records.customer_visible', true))
                    ->select(['case_records.id', 'case_records.case_number']),
            ])
            ->whereBetween('service_at', [$from, $to])
            ->when($customerVisibleOnly, fn ($query) => $query->whereHas(
                'linkedCases',
                fn ($cases) => $cases->where('case_records.customer_visible', true),
            ))
            ->when(filled(data_get($export->filters, 'customer')), fn ($query) => $query->whereHas('customer', fn ($customers) => $customers->where('public_id', data_get($export->filters, 'customer'))))
            ->when(filled(data_get($export->filters, 'status')), fn ($query) => $query->where('status', data_get($export->filters, 'status')))
            ->when(filled(data_get($export->filters, 'assignee')), fn ($query) => $query->whereHas('engineer', fn ($engineers) => $engineers->where('public_id', data_get($export->filters, 'assignee'))))
            ->when(filled(data_get($export->filters, 'search')), function ($query) use ($export): void {
                $term = '%'.addcslashes((string) data_get($export->filters, 'search'), '%_\\').'%';
                $query->where(fn ($records) => $records->where('job_number', 'like', $term)->orWhere('customer_name', 'like', $term));
            })
            ->orderBy('service_at');

        return $this->bounded($query->limit($this->maxRows() + 1)->get())
            ->toBase()
            ->map(fn (JobSheet $job): array => $export->type === ReportType::MonthlyByJob ? $this->monthlyJobRow($job) : $this->jobRow($job, $internal))
            ->values()
            ->all();
    }

    /** @return array<string, int|string|null> */
    private function caseRow(CaseRecord $case): array
    {
        return [
            'Case' => $case->case_number,
            'Reported' => $case->reported_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
            'Customer' => $case->customer_name,
            'Title' => $case->title,
            'Priority' => $case->priority->label(),
            'Status' => $case->status->label(),
            'Handler' => $case->handler?->name,
            'Closed' => $case->closed_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
        ];
    }

    /** @return array<string, int|string|null> */
    private function monthlyCaseRow(CaseRecord $case): array
    {
        return $this->caseRow($case) + [
            'Description' => $case->description,
            'Customer timeline' => $case->activities
                ->map(fn ($activity): string => $activity->created_at
                    ->timezone(config('app.display_timezone'))
                    ->format('Y-m-d H:i').' — '.$activity->body)
                ->join("\n"),
        ];
    }

    /** @return array<string, int|string|null> */
    private function responseRow(CaseRecord $case): array
    {
        return [
            'Case' => $case->case_number,
            'Reported' => $case->reported_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
            'Acknowledged' => $case->acknowledged_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
            'Response minutes' => $case->acknowledged_at
                ? (int) $case->reported_at->diffInMinutes($case->acknowledged_at)
                : null,
            'Customer' => $case->customer_name,
            'Handler' => $case->handler?->name,
            'Status' => $case->status->label(),
        ];
    }

    /** @return array<string, int|string|null> */
    private function jobRow(JobSheet $job, bool $internal): array
    {
        $row = [
            'Job' => $job->job_number,
            'Service date' => $job->service_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i'),
            'Customer' => $job->customer_name,
            'Engineer' => $job->engineer?->name,
            'Service' => $job->service_type->label(),
            'Status' => $job->status->label(),
            'Cases' => $job->linkedCases->pluck('case_number')->join(', '),
            'Actual minutes' => $job->actual_minutes,
            'Billable minutes' => $job->billable_minutes,
        ];

        if ($internal) {
            $workingMinutes = $job->timeLogs->sum(fn ($log): int => $this->workingMinutes($log->started_at, $log->ended_at));
            $row['Discount minutes'] = $job->discount_minutes;
            $row['Discount reason'] = $job->discount_reason;
            $row['Working-hours minutes'] = $workingMinutes;
            $row['Outside-hours minutes'] = max(0, $job->actual_minutes - $workingMinutes);
            $row['Internal remarks'] = $job->remarks;
        }

        return $row;
    }

    /** @return array<string, int|string|null> */
    private function monthlyJobRow(JobSheet $job): array
    {
        return $this->jobRow($job, false) + [
            'Contact' => $job->contact_name,
            'Service address' => $job->address,
            'Work logs' => $job->timeLogs
                ->sortBy('started_at')
                ->map(function ($log): string {
                    $start = $log->started_at->timezone(config('app.display_timezone'))->format('Y-m-d H:i');
                    $end = $log->ended_at?->timezone(config('app.display_timezone'))->format('Y-m-d H:i') ?? 'Running';

                    return $start.' — '.$end.' · '.(int) ($log->duration_minutes ?? 0).' min';
                })
                ->join("\n"),
        ];
    }

    /** @param list<array<string, int|string|null>> $rows */
    private function writeSpreadsheet(string $path, ReportType $type, CarbonImmutable $from, CarbonImmutable $to, array $rows): void
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Report');
        $sheet->setCellValue('A1', $type->label());
        $sheet->setCellValue('A2', sprintf('%s to %s', $from->toDateString(), $to->toDateString()));

        $headers = $rows !== [] ? array_keys($rows[0]) : $this->emptyHeaders($type);
        foreach ($headers as $column => $header) {
            $cell = Coordinate::stringFromColumnIndex($column + 1).'4';
            $sheet->setCellValue($cell, $header);
        }

        foreach ($rows as $rowIndex => $row) {
            foreach (array_values($row) as $column => $value) {
                $coordinate = Coordinate::stringFromColumnIndex($column + 1).($rowIndex + 5);
                if (is_string($value)) {
                    $sheet->setCellValueExplicit($coordinate, $value, DataType::TYPE_STRING);
                } else {
                    $sheet->setCellValue($coordinate, $value);
                }
            }
        }

        $lastColumn = Coordinate::stringFromColumnIndex(max(1, count($headers)));
        $sheet->mergeCells("A1:{$lastColumn}1");
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(18)->getColor()->setRGB('18202A');
        $sheet->getStyle("A4:{$lastColumn}4")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle("A4:{$lastColumn}4")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('2457D6');
        $sheet->getStyle("A4:{$lastColumn}4")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER);
        $sheet->freezePane('A5');
        $sheet->setAutoFilter("A4:{$lastColumn}4");
        foreach (range(1, count($headers)) as $column) {
            $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column))->setAutoSize(true);
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'support-report-');
        if ($temporaryPath === false) {
            $spreadsheet->disconnectWorksheets();
            throw new RuntimeException('A temporary export file could not be created.');
        }

        try {
            (new Xlsx($spreadsheet))->save($temporaryPath);
            $content = file_get_contents($temporaryPath);
            if ($content === false || ! Storage::disk((string) config('reporting.disk', 'local'))->put($path, $content)) {
                throw new RuntimeException('Private report storage rejected the generated file.');
            }
        } finally {
            $spreadsheet->disconnectWorksheets();
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    /** @param list<array<string, int|string|null>> $rows */
    private function writePdf(string $path, ReportType $type, CarbonImmutable $from, CarbonImmutable $to, array $rows): void
    {
        $rows = collect($rows);
        $summary = [
            'records' => $rows->count(),
            'customer' => $rows->first()['Customer'] ?? null,
            'actual_minutes' => $rows->sum('Actual minutes'),
            'billable_minutes' => $rows->sum('Billable minutes'),
            'status_counts' => $rows->countBy('Status')->all(),
            'metric_one_label' => $type === ReportType::MonthlyByCase ? 'Cases' : 'Jobs',
            'metric_one_value' => number_format($rows->count()),
            'metric_two_label' => $type === ReportType::MonthlyByCase ? 'Closed' : 'Actual service',
            'metric_two_value' => $type === ReportType::MonthlyByCase
                ? number_format($rows->where('Status', 'Closed')->count())
                : number_format($rows->sum('Actual minutes')).' min',
            'metric_three_label' => $type === ReportType::MonthlyByCase ? 'Open / active' : 'Billable service',
            'metric_three_value' => $type === ReportType::MonthlyByCase
                ? number_format($rows->where('Status', '!=', 'Closed')->count())
                : number_format($rows->sum('Billable minutes')).' min',
        ];
        $content = Pdf::loadView('reports.monthly', compact('type', 'from', 'to', 'rows', 'summary'))
            ->setPaper('a4', 'landscape')
            ->output();

        if (! Storage::disk((string) config('reporting.disk', 'local'))->put($path, $content)) {
            throw new RuntimeException('Private report storage rejected the generated file.');
        }
    }

    /** @template TModel of \Illuminate\Database\Eloquent\Model
     * @param  Collection<int, TModel>  $rows
     * @return Collection<int, TModel>
     */
    private function bounded(Collection $rows): Collection
    {
        if ($rows->count() > $this->maxRows()) {
            throw new RuntimeException('The selected report is too large. Narrow the date range or filters.');
        }

        return $rows;
    }

    private function maxRows(): int
    {
        return max(1, min(50000, (int) config('reporting.max_rows', 5000)));
    }

    private function workingMinutes(?CarbonImmutable $start, ?CarbonImmutable $end): int
    {
        if ($start === null || $end === null || ! $end->greaterThan($start)) {
            return 0;
        }

        $timezone = (string) config('app.display_timezone', 'Asia/Kuala_Lumpur');
        $cursor = $start->timezone($timezone)->startOfDay();
        $localEnd = $end->timezone($timezone);
        $seconds = 0;

        while ($cursor->lessThanOrEqualTo($localEnd->startOfDay())) {
            $window = match ($cursor->dayOfWeekIso) {
                1, 2, 3, 4, 5 => [$cursor->setTime(9, 0), $cursor->setTime(18, 0)],
                6 => [$cursor->setTime(9, 0), $cursor->setTime(13, 0)],
                default => null,
            };
            if ($window !== null) {
                [$windowStart, $windowEnd] = $window;
                $overlapStart = $start->timezone($timezone)->greaterThan($windowStart) ? $start->timezone($timezone) : $windowStart;
                $overlapEnd = $localEnd->lessThan($windowEnd) ? $localEnd : $windowEnd;
                if ($overlapEnd->greaterThan($overlapStart)) {
                    $seconds += (int) $overlapStart->diffInSeconds($overlapEnd);
                }
            }
            $cursor = $cursor->addDay();
        }

        return (int) floor($seconds / 60);
    }

    /** @return list<string> */
    private function emptyHeaders(ReportType $type): array
    {
        return match ($type) {
            ReportType::CaseSummary, ReportType::MonthlyByCase => ['Case', 'Reported', 'Customer', 'Title', 'Priority', 'Status', 'Handler', 'Closed'],
            ReportType::CaseResponse => ['Case', 'Reported', 'Acknowledged', 'Response minutes', 'Customer', 'Handler', 'Status'],
            ReportType::JobSummaryInternal => ['Job', 'Service date', 'Customer', 'Engineer', 'Service', 'Status', 'Cases', 'Actual minutes', 'Billable minutes', 'Discount minutes', 'Discount reason', 'Working-hours minutes', 'Outside-hours minutes', 'Internal remarks'],
            default => ['Job', 'Service date', 'Customer', 'Engineer', 'Service', 'Status', 'Cases', 'Actual minutes', 'Billable minutes'],
        };
    }
}
