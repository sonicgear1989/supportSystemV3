<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $caseRecord->case_number }} · {{ config('app.name') }}</title>
    <style>
        :root { color: #18202a; font: 14px/1.5 Arial, sans-serif; }
        body { margin: 0 auto; max-width: 900px; padding: 32px; }
        header { border-bottom: 2px solid #18202a; display: flex; justify-content: space-between; padding-bottom: 18px; }
        h1 { font-size: 25px; margin: 6px 0 0; } h2 { font-size: 16px; margin: 28px 0 10px; }
        .muted { color: #66717f; } .number { color: #2457d6; font-weight: 700; }
        dl { border-top: 1px solid #d9dde2; display: grid; grid-template-columns: repeat(2, 1fr); margin: 22px 0; }
        dl div { border-bottom: 1px solid #d9dde2; padding: 10px 0; } dt { color: #66717f; font-size: 11px; text-transform: uppercase; } dd { margin: 3px 0 0; }
        article { border-top: 1px solid #d9dde2; padding: 15px 0; } article p { white-space: pre-wrap; }
        .meta { display: flex; font-size: 11px; justify-content: space-between; color: #66717f; text-transform: uppercase; }
        .controls { display: flex; gap: 8px; margin-bottom: 22px; } button, a { border: 1px solid #d9dde2; border-radius: 6px; color: #18202a; padding: 9px 13px; text-decoration: none; background: white; }
        @media print { body { max-width: none; padding: 0; } .controls { display: none; } @page { margin: 16mm; } }
    </style>
</head>
<body>
    <div class="controls"><button onclick="window.print()">Print</button><a href="{{ route('cases.show', $caseRecord) }}">Back To Case</a></div>
    <header><div><span class="number">{{ \App\Support\UiText::recordNumber($caseRecord->case_number) }}</span><h1>{{ \App\Support\UiText::title((string) $caseRecord->title) }}</h1></div><div><strong>{{ $caseRecord->status->label() }}</strong><div class="muted">{{ $caseRecord->priority->label() }} Priority</div></div></header>
    <dl>
        <div><dt>Customer</dt><dd>{{ $caseRecord->customer_name }}</dd></div><div><dt>Contact</dt><dd>{{ $caseRecord->contact_name ?? '—' }}</dd></div>
        <div><dt>Reported</dt><dd>{{ $caseRecord->reported_at->timezone(config('app.display_timezone'))->format('d M Y H:i') }}</dd></div><div><dt>Handler</dt><dd>{{ $caseRecord->handler?->name ?? '—' }}</dd></div>
        <div><dt>Email</dt><dd>{{ $caseRecord->email ?? '—' }}</dd></div><div><dt>Phone</dt><dd>{{ $caseRecord->phone ?? '—' }}</dd></div>
    </dl>
    <h2>Initial Report</h2><p style="white-space:pre-wrap">{{ $caseRecord->description }}</p>
    <h2>Timeline</h2>
    @foreach($caseRecord->activities->sortBy('created_at') as $activity)
        <article><div class="meta"><span>Update{{ $activity->is_important ? ' · Important' : '' }}</span><span>{{ $activity->created_at->timezone(config('app.display_timezone'))->format('d M Y H:i') }}</span></div><p>{{ $activity->body }}</p><small class="muted">{{ $activity->author?->name ?? config('app.name') }}</small></article>
    @endforeach
</body>
</html>
