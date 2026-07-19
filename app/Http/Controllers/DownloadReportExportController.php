<?php

namespace App\Http\Controllers;

use App\Domain\Platform\Audit\RecordAudit;
use App\Models\ReportExport;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadReportExportController extends Controller
{
    use AuthorizesRequests;

    public function __invoke(ReportExport $export, RecordAudit $audit): StreamedResponse
    {
        $this->authorize('view', $export);
        abort_unless($export->isReady() && Storage::disk($export->disk)->exists($export->path), 404);

        $audit(
            request()->user(),
            'report.downloaded',
            $export,
            [],
            ['type' => $export->type->value],
            ['original_name' => $export->original_name],
        );

        return Storage::disk($export->disk)->download(
            $export->path,
            $export->original_name,
            ['Content-Type' => $export->mime_type],
        );
    }
}
