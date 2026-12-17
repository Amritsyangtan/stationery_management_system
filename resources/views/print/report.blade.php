<!DOCTYPE html>
<html lang="ne">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: 'freeserif', sans-serif; font-size: 10.5px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #e8e8f5; border: 1px solid #999; padding: 3px; }
        td { border: 1px solid #ccc; padding: 2px 4px; }
        .num { text-align: right; }
        tfoot td { font-weight: bold; background: #f2f2f2; }
    </style>
</head>
<body>
<table style="border:none">
    <tr>
        <td style="border:none"><strong style="font-size:15px">{{ $shop['name'] }}</strong> {{ $shop['name_np'] }}<br>{{ $shop['address'] }}</td>
        <td style="border:none" class="num"><strong style="font-size:14px">{{ $report['title'] }}</strong><br>{{ $report['period'] }}</td>
    </tr>
</table>
<br>
<table>
    <thead><tr>@foreach ($report['columns'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
    <tbody>
    @foreach ($report['rows'] as $row)
        <tr>
            @foreach ($report['columns'] as $k => $label)
                @php($v = $row[$k] ?? '')
                <td class="{{ is_numeric($v) ? 'num' : '' }}">{{ is_numeric($v) && str_contains((string) $v, '.') ? number_format((float) $v, 2) : $v }}</td>
            @endforeach
        </tr>
    @endforeach
    </tbody>
    @if (! empty($report['totals']))
        <tfoot><tr>
            @foreach ($report['columns'] as $k => $label)
                <td class="num">{{ isset($report['totals'][$k]) ? number_format((float) $report['totals'][$k], 2) : ($loop->first ? 'जम्मा' : '') }}</td>
            @endforeach
        </tr></tfoot>
    @endif
</table>
@if (! empty($report['note']))<p>{{ $report['note'] }}</p>@endif
<p style="font-size:9px;color:#777">Printed: {{ now()->format('Y-m-d H:i') }} — {{ auth()->user()?->name }}</p>
</body>
</html>
