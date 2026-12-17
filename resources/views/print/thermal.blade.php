<!DOCTYPE html>
<html lang="ne">
<head>
    <meta charset="utf-8">
    <title>{{ $d['number'] }}</title>
    @php($w = $d['shop']['thermal_width'] === '58' ? 58 : 80)
    <style>
        /* Thermal: पेज उचाइ auto, margin ० — खाली पाना र ठूलो margin नआओस् */
        @page { size: {{ $w }}mm auto; margin: 0; }
        * { box-sizing: border-box; margin: 0; padding: 0; }
        html, body { width: {{ $w }}mm; }
        body { font-family: 'Mukta', 'Noto Sans Devanagari', Arial, sans-serif; font-size: {{ $w === 58 ? 10 : 11.5 }}px; color: #000; line-height: 1.3; }
        .r { padding: 2mm {{ $w === 58 ? 1.5 : 3 }}mm 4mm; }
        .c { text-align: center; }
        .b { font-weight: 700; }
        .big { font-size: 15px; font-weight: 700; }
        .hr { border-top: 1px dashed #000; margin: 3px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; padding: 1px 0; }
        .n { text-align: right; white-space: nowrap; }
        .name { word-break: break-word; }
        .tot td { padding: 1px 0; }
        .grand td { font-size: 14px; font-weight: 700; border-top: 1px solid #000; border-bottom: 1px solid #000; padding: 2px 0; }
        .noprint { text-align: center; padding: 6px; }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body>
<div class="noprint"><button onclick="window.print()">🖨 Print</button> <button onclick="window.close()">बन्द</button></div>
<div class="r">
    @if ($d['shop']['show_logo_thermal'] && $d['shop']['logo_url'])
        <div class="c"><img src="{{ $d['shop']['logo_url'] }}" style="max-width:35mm;max-height:18mm"></div>
    @endif
    <div class="c big">{{ $d['shop']['name_np'] ?: $d['shop']['name'] }}</div>
    @if ($d['shop']['name_np'])<div class="c">{{ $d['shop']['name'] }}</div>@endif
    <div class="c">{{ $d['shop']['address'] }}</div>
    <div class="c">फोन: {{ $d['shop']['phone'] }}</div>
    @if ($d['shop']['pan'] || $d['shop']['vat_no'])<div class="c">{{ $d['shop']['vat_no'] ? 'VAT: ' . $d['shop']['vat_no'] : 'PAN: ' . $d['shop']['pan'] }}</div>@endif
    <div class="hr"></div>
    <div class="c b">{{ $d['title'] }}</div>
    @if ($d['reprint'])<div class="c">*** प्रतिलिपि / REPRINT ***</div>@endif
    @if ($d['cancelled'])<div class="c b">*** CANCELLED ***</div>@endif
    <table>
        <tr><td>नं: <span class="b">{{ $d['number'] }}</span></td><td class="n">{{ $d['date_bs'] }}</td></tr>
        <tr><td>{{ $d['customer']['name'] }}</td><td class="n">{{ $d['time'] }}</td></tr>
        @if ($d['customer']['account'])<tr><td colspan="2">खाता: {{ $d['customer']['account'] }}</td></tr>@endif
        @if (! empty($d['ref']))<tr><td colspan="2">मूल बिल: {{ $d['ref'] }}</td></tr>@endif
    </table>
    <div class="hr"></div>
    <table>
        <tr class="b"><td>सामान</td><td class="n">मात्रा</td><td class="n">दर</td><td class="n">रकम</td></tr>
        @foreach ($d['items'] as $it)
            <tr><td colspan="4" class="name">{{ $it['name'] }}</td></tr>
            <tr>
                <td></td>
                <td class="n">{{ $it['qty'] }} {{ $it['unit'] }}</td>
                <td class="n">{{ $it['rate'] }}</td>
                <td class="n">{{ $it['amount'] }}</td>
            </tr>
            @if ($it['discount'])<tr><td colspan="4" class="n">छुट: -{{ $it['discount'] }}</td></tr>@endif
        @endforeach
    </table>
    <div class="hr"></div>
    <table class="tot">
        @foreach ($d['totals'] as $label => $val)
            <tr><td>{{ $label }}</td><td class="n">{{ $val }}</td></tr>
        @endforeach
        <tr class="grand"><td>जम्मा</td><td class="n">{{ $d['grand'] }}</td></tr>
        @if ($d['paid'] !== null)
            <tr><td>प्राप्त ({{ $d['methods'] }})</td><td class="n">{{ $d['tendered'] }}</td></tr>
            @if ($d['change'])<tr><td>फिर्ता</td><td class="n">{{ $d['change'] }}</td></tr>@endif
            @if ($d['has_due'])<tr class="b"><td>बाँकी (उधारो)</td><td class="n">{{ $d['due'] }}</td></tr>@endif
        @else
            <tr><td colspan="2">{{ $d['methods'] }}</td></tr>
        @endif
        @if ($d['account_balance'] !== null)<tr><td>कुल बाँकी (खाता)</td><td class="n">{{ $d['account_balance'] }}</td></tr>@endif
    </table>
    @if ($d['notes'])<div style="margin-top:2px">{{ $d['notes'] }}</div>@endif
    <div class="hr"></div>
    <div class="c">{{ $d['shop']['footer'] }}</div>
    @if ($d['cashier'])<div class="c" style="font-size:9px">Cashier: {{ $d['cashier'] }}</div>@endif
</div>
<script>window.addEventListener('load', () => setTimeout(() => window.print(), 250));</script>
</body>
</html>
