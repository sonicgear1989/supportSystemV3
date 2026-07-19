<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 24px 28px; }
        body { color: #18202a; font-family: DejaVu Sans, sans-serif; font-size: 8.5px; }
        h1 { margin: 0 0 4px; font-size: 17px; }
        .period { margin: 0 0 18px; color: #66717f; }
        .summary { margin: 0 0 16px; width: 100%; }
        .summary td { background: #f2f5fb; border: 1px solid #d8e1f2; padding: 10px; width: 33.33%; }
        .summary strong { display: block; font-size: 15px; margin-top: 3px; }
        .summary span { color: #66717f; font-size: 7px; letter-spacing: .06em; text-transform: uppercase; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #2457d6; color: #fff; font-size: 7px; letter-spacing: .04em; padding: 7px 6px; text-align: left; text-transform: uppercase; }
        td { border-bottom: 1px solid #d9dde2; padding: 7px 6px; vertical-align: top; }
        tr:nth-child(even) td { background: #f7f6f2; }
        .empty { border: 1px dashed #d9dde2; color: #66717f; padding: 24px; text-align: center; }
        .footer { margin-top: 12px; color: #66717f; font-size: 7px; }
        .customer { color: #2457d6; font-size: 11px; font-weight: bold; margin: -12px 0 14px; }
        .status-line { color: #66717f; font-size: 7.5px; margin: -7px 0 15px; }
        .record { border: 1px solid #d9dde2; margin: 0 0 10px; page-break-inside: avoid; }
        .record-title { background: #f2f5fb; border-bottom: 1px solid #d9dde2; font-size: 10px; font-weight: bold; padding: 7px 9px; }
        .record table td { border-bottom: 1px solid #edf0f4; width: 25%; }
        .record table td strong { color: #66717f; display: block; font-size: 6.5px; letter-spacing: .04em; margin-bottom: 2px; text-transform: uppercase; }
    </style>
</head>
<body>
    <h1>{{ $type->label() }}</h1>
    <p class="period">{{ $from->format('d M Y') }} — {{ $to->format('d M Y') }}</p>
    @if($summary['customer'])<p class="customer">{{ $summary['customer'] }}</p>@endif

    <table class="summary">
        <tr>
            <td><span>{{ $summary['metric_one_label'] }}</span><strong>{{ $summary['metric_one_value'] }}</strong></td>
            <td><span>{{ $summary['metric_two_label'] }}</span><strong>{{ $summary['metric_two_value'] }}</strong></td>
            <td><span>{{ $summary['metric_three_label'] }}</span><strong>{{ $summary['metric_three_value'] }}</strong></td>
        </tr>
    </table>
    @if($summary['status_counts'] !== [])
        <p class="status-line">
            @foreach($summary['status_counts'] as $status => $count){{ $status }}: {{ $count }}@if(! $loop->last) · @endif @endforeach
        </p>
    @endif

    @if($rows->isEmpty())
        <div class="empty">No records matched the selected date range.</div>
    @elseif($type->isMonthly())
        @foreach($rows as $row)
            <section class="record">
                <div class="record-title">{{ $row['Case'] ?? $row['Job'] ?? 'Record' }}@if(isset($row['Title'])) · {{ $row['Title'] }}@endif</div>
                <table>
                    @foreach(collect($row)->except(['Case', 'Job', 'Title'])->chunk(4) as $fields)
                        <tr>
                            @foreach($fields as $label => $value)<td><strong>{{ $label }}</strong>{{ filled($value) ? $value : '—' }}</td>@endforeach
                            @for($i = $fields->count(); $i < 4; $i++)<td></td>@endfor
                        </tr>
                    @endforeach
                </table>
            </section>
        @endforeach
    @else
        <table>
            <thead><tr>@foreach(array_keys($rows->first()) as $header)<th>{{ $header }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach($rows as $row)
                    <tr>@foreach($row as $value)<td>{{ $value }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    @endif
    <p class="footer">Generated {{ now(config('app.display_timezone'))->format('d M Y H:i') }} · Support Operations</p>
</body>
</html>
