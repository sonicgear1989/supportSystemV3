<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $jobSheet->job_number }} · {{ config('app.name') }}</title>
    <style>
        :root { color: #18202a; font: 14px/1.5 Arial, sans-serif; } body { margin: 0 auto; max-width: 900px; padding: 32px; }
        header { border-bottom: 2px solid #18202a; display: flex; justify-content: space-between; padding-bottom: 18px; } h1 { font-size: 25px; margin: 6px 0 0; } h2 { font-size: 16px; margin: 28px 0 10px; }
        .muted { color: #66717f; } .number { color: #2457d6; font-weight: 700; } dl { border-top: 1px solid #d9dde2; display: grid; grid-template-columns: repeat(2, 1fr); margin: 22px 0; }
        dl div { border-bottom: 1px solid #d9dde2; padding: 10px 0; } dt { color: #66717f; font-size: 11px; text-transform: uppercase; } dd { margin: 3px 0 0; }
        table { border-collapse: collapse; width: 100%; } th { color: #66717f; font-size: 10px; text-align: left; text-transform: uppercase; } th, td { border-bottom: 1px solid #d9dde2; padding: 9px 6px; }
        .controls { display: flex; gap: 8px; margin-bottom: 22px; } button, a { border: 1px solid #d9dde2; border-radius: 6px; color: #18202a; padding: 9px 13px; text-decoration: none; background: white; }
        @media print { body { max-width: none; padding: 0; } .controls { display: none; } @page { margin: 16mm; } }
    </style>
</head>
<body>
    <div class="controls"><button onclick="window.print()">Print</button><a href="{{ route('jobs.show', $jobSheet) }}">Back To Job Sheet</a></div>
    <header><div><span class="number">{{ \App\Support\UiText::recordNumber($jobSheet->job_number) }}</span><h1>{{ \App\Support\UiText::title((string) $jobSheet->customer_name) }}</h1></div><div><strong>{{ $jobSheet->status->label() }}</strong><div class="muted">{{ $jobSheet->service_type->label() }}</div></div></header>
    <dl>
        <div><dt>Service Date</dt><dd>{{ $jobSheet->service_at?->timezone(config('app.display_timezone'))->format('d M Y H:i') ?? 'Not scheduled' }}</dd></div><div><dt>Engineer</dt><dd>{{ $jobSheet->engineer?->name ?? '—' }}</dd></div>
        <div><dt>Contact</dt><dd>{{ $jobSheet->contact_name ?? '—' }}</dd></div><div><dt>Phone</dt><dd>{{ $jobSheet->phone ?? '—' }}</dd></div>
        <div><dt>Actual Time</dt><dd>{{ $jobSheet->actual_minutes }} minutes</dd></div><div><dt>Billable Time</dt><dd>{{ $jobSheet->billable_minutes }} minutes</dd></div>
        <div><dt>Accepted By</dt><dd>{{ $jobSheet->acceptor?->name ?? 'Pending Acceptance' }}</dd></div><div><dt>Accepted At</dt><dd>{{ $jobSheet->accepted_at?->timezone(config('app.display_timezone'))->format('d M Y H:i') ?? '—' }}</dd></div>
    </dl>
    @if($jobSheet->remarks)<h2>Remarks</h2><p style="white-space:pre-wrap">{{ $jobSheet->remarks }}</p>@endif
    <h2>Linked Cases</h2><table><thead><tr><th>Case</th><th>Title</th><th>Status</th></tr></thead><tbody>@forelse($jobSheet->activeCaseLinks as $link)<tr><td>{{ \App\Support\UiText::recordNumber($link->caseRecord->case_number) }}</td><td>{{ $link->caseRecord->title }}</td><td>{{ $link->caseRecord->status->label() }}</td></tr>@empty<tr><td colspan="3" class="muted">No Linked Cases</td></tr>@endforelse</tbody></table>
    <h2>Work Logs</h2><table><thead><tr><th>Engineer</th><th>Started</th><th>Ended</th><th>Minutes</th></tr></thead><tbody>@forelse($jobSheet->timeLogs->sortBy('started_at') as $log)<tr><td>{{ $log->user?->name }}</td><td>{{ $log->started_at->timezone(config('app.display_timezone'))->format('d M Y H:i') }}</td><td>{{ $log->ended_at?->timezone(config('app.display_timezone'))->format('d M Y H:i') ?? 'Running' }}</td><td>{{ $log->duration_minutes ?? '—' }}</td></tr>@empty<tr><td colspan="4" class="muted">No Work Logs</td></tr>@endforelse</tbody></table>
</body>
</html>
