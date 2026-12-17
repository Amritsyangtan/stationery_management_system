<!DOCTYPE html>
<html lang="ne">
<head>
    <meta charset="utf-8">
    <title>खाता विवरण — {{ $d['customer']->name }}</title>
    <style>
        @page { size: A4; margin: 12mm 10mm; }
        body { font-family: 'Mukta', 'Noto Sans Devanagari', 'freeserif', sans-serif; font-size: 12px; color: #111; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #eee; border: 1px solid #999; padding: 4px; }
        td { border: 1px solid #ccc; padding: 3px 5px; }
        .num { text-align: right; white-space: nowrap; }
        .nb td { border: none; }
        h1 { font-size: 20px; margin: 0; }
        .noprint { text-align: center; margin: 8px; }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body>
@if (! $pdf)<div class="noprint"><button onclick="window.print()">🖨 Print</button> <a href="{{ request()->fullUrlWithQuery(['pdf' => 1]) }}">PDF</a></div>@endif
<table class="nb">
    <tr>
        <td><h1>{{ $d['shop']['name'] }}</h1>{{ $d['shop']['name_np'] }}<br>{{ $d['shop']['address'] }} · {{ $d['shop']['phone'] }}</td>
        <td class="num">PAN: {{ $d['shop']['pan'] }}</td>
    </tr>
</table>
<h2 style="text-align:center;border-top:2px solid #222;border-bottom:2px solid #222;padding:4px">खाता विवरण (Account Statement)</h2>
<table class="nb" style="margin-bottom:8px">
    <tr>
        <td>
            <strong>{{ $d['customer']->name }}</strong> ({{ $d['customer']->group?->name_np }})<br>
            {{ $d['customer']->address }} {{ $d['customer']->phone }}
            @if ($d['customer']->school)<br>विद्यालय: {{ $d['customer']->school->name }} @endif
            @if ($d['customer']->class)<br>कक्षा: {{ $d['customer']->class }} रोल: {{ $d['customer']->roll_no }} @endif
        </td>
        <td class="num">अवधि: {{ $d['from_bs'] }} देखि {{ $d['to_bs'] }} सम्म<br>हालको बाँकी: <strong>{{ $d['balance'] }}</strong></td>
    </tr>
</table>
<table>
    <thead><tr><th>मिति</th><th>विवरण</th><th>नामे (बिक्री)</th><th>जम्मा (भुक्तानी)</th><th>बाँकी</th></tr></thead>
    <tbody>
    @foreach ($d['rows'] as $r)
        <tr>
            <td>{{ $r['date'] }}</td>
            <td>{{ $r['narration'] }}</td>
            <td class="num">{{ $r['debit'] !== '' && (float) $r['debit'] ? \App\Support\Money::format($r['debit'], false, false) : '' }}</td>
            <td class="num">{{ $r['credit'] !== '' && (float) $r['credit'] ? \App\Support\Money::format($r['credit'], false, false) : '' }}</td>
            <td class="num">{{ \App\Support\Money::format($r['balance'], false, false) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>

@if ($d['students']->isNotEmpty())
    <h3 style="margin-top:14px">यस विद्यालयका विद्यार्थीको छुट्टै बाँकी (जानकारीका लागि)</h3>
    <table>
        <thead><tr><th>विद्यार्थी</th><th>कक्षा</th><th>रोल</th><th>बाँकी</th></tr></thead>
        <tbody>
        @foreach ($d['students'] as $s)
            <tr><td>{{ $s->name }}</td><td>{{ $s->class }}</td><td>{{ $s->roll_no }}</td><td class="num">{{ \App\Support\Money::format($s->current_balance, false, false) }}</td></tr>
        @endforeach
        <tr><td colspan="3"><strong>जम्मा</strong></td><td class="num"><strong>{{ \App\Support\Money::format($d['students']->sum('current_balance'), false, false) }}</strong></td></tr>
        </tbody>
    </table>
@endif
<p style="margin-top:30px;text-align:right">अधिकृत हस्ताक्षर ______________</p>
</body>
</html>
