<!DOCTYPE html>
<html lang="ne">
<head>
    <meta charset="utf-8">
    <title>{{ $d['number'] }}</title>
    <style>
        @page { size: A4; margin: 12mm 10mm; }
        * { box-sizing: border-box; }
        body { font-family: 'Mukta', 'Noto Sans Devanagari', 'freeserif', sans-serif; font-size: 12.5px; color: #111; margin: 0; }
        .wrap { max-width: 190mm; margin: 0 auto; }
        table { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: top; }
        .shop-name { font-size: 22px; font-weight: 700; margin: 0; }
        .shop-np { font-size: 16px; }
        .muted { color: #555; }
        .title { text-align: center; font-size: 16px; font-weight: 700; letter-spacing: 1px; border-top: 2px solid #222; border-bottom: 2px solid #222; padding: 4px 0; margin: 8px 0; }
        .items th { background: #eee; border: 1px solid #999; padding: 5px; font-size: 12px; }
        .items td { border: 1px solid #bbb; padding: 4px 5px; }
        .num { text-align: right; white-space: nowrap; }
        .center { text-align: center; }
        .totals td { padding: 3px 5px; }
        .grand td { font-size: 15px; font-weight: 700; border-top: 2px solid #222; }
        .box { border: 1px solid #bbb; padding: 6px 8px; }
        .sign { margin-top: 40px; text-align: center; width: 180px; border-top: 1px solid #333; padding-top: 3px; float: right; }
        .stamp { position: fixed; top: 40%; left: 20%; font-size: 70px; color: rgba(220,0,0,.18); transform: rotate(-25deg); font-weight: 900; }
        .noprint { text-align: center; margin: 10px; }
        .noprint button { padding: 8px 18px; font-size: 14px; cursor: pointer; }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body>
@if (! $pdf)
    <div class="noprint"><button onclick="window.print()">🖨 Print (A4)</button> <button onclick="window.close()">बन्द</button></div>
@endif
@if ($d['cancelled'])<div class="stamp">CANCELLED</div>@endif
<div class="wrap">
    <table class="head">
        <tr>
            <td style="width:80px">
                @if ($pdf && $d['shop']['logo_path'] && is_file($d['shop']['logo_path']))
                    <img src="{{ $d['shop']['logo_path'] }}" style="max-width:75px;max-height:75px">
                @elseif (! $pdf && $d['shop']['logo_url'])
                    <img src="{{ $d['shop']['logo_url'] }}" style="max-width:75px;max-height:75px">
                @endif
            </td>
            <td>
                <p class="shop-name">{{ $d['shop']['name'] }}</p>
                @if ($d['shop']['name_np'])<div class="shop-np">{{ $d['shop']['name_np'] }}</div>@endif
                <div class="muted">{{ $d['shop']['address'] }}</div>
                <div class="muted">फोन: {{ $d['shop']['phone'] }} @if($d['shop']['email']) · {{ $d['shop']['email'] }} @endif</div>
            </td>
            <td class="num" style="width:200px">
                @if ($d['shop']['pan'])<div>PAN: <strong>{{ $d['shop']['pan'] }}</strong></div>@endif
                @if ($d['shop']['vat_no'])<div>VAT: <strong>{{ $d['shop']['vat_no'] }}</strong></div>@endif
                @if ($d['shop']['reg_no'])<div class="muted">दर्ता नं: {{ $d['shop']['reg_no'] }}</div>@endif
            </td>
        </tr>
    </table>

    <div class="title">{{ $d['title'] }} @if($d['reprint']) <span style="font-size:12px">(प्रतिलिपि / REPRINT)</span> @endif</div>

    <table style="margin-bottom:8px">
        <tr>
            <td class="box" style="width:60%">
                <div><strong>{{ $d['type'] === 'payment' ? 'भुक्तानीकर्ता' : 'ग्राहक' }}:</strong> {{ $d['customer']['name'] }}</div>
                @if ($d['customer']['address'])<div>ठेगाना: {{ $d['customer']['address'] }}</div>@endif
                @if ($d['customer']['phone'])<div>फोन: {{ $d['customer']['phone'] }}</div>@endif
                @if ($d['customer']['pan'])<div>PAN: {{ $d['customer']['pan'] }}</div>@endif
                @if ($d['customer']['account'])<div>खाता: <strong>{{ $d['customer']['account'] }}</strong></div>@endif
            </td>
            <td class="box">
                <div>नं: <strong>{{ $d['number'] }}</strong></div>
                @if (! empty($d['ref']))<div>मूल बिल: {{ $d['ref'] }}</div>@endif
                <div>मिति: {{ $d['date_bs'] }} <span class="muted">({{ $d['date_ad'] }})</span></div>
                @if ($d['time'])<div>समय: {{ $d['time'] }}</div>@endif
                @if ($d['tier'])<div>मूल्य: {{ $d['tier'] }}</div>@endif
            </td>
        </tr>
    </table>

    <table class="items">
        <thead>
        <tr>
            <th style="width:30px">क्र.सं.</th>
            <th>विवरण</th>
            <th style="width:80px">मात्रा</th>
            <th style="width:80px">दर</th>
            <th style="width:70px">छुट</th>
            <th style="width:95px">रकम</th>
        </tr>
        </thead>
        <tbody>
        @foreach ($d['items'] as $i => $it)
            <tr>
                <td class="center">{{ $d['shop']['nepali_digits'] ? \App\Support\NepaliNumber::digits($i + 1) : $i + 1 }}</td>
                <td>{{ $it['name'] }} @if($it['name_en'] && $it['name_en'] !== $it['name'])<span class="muted">({{ $it['name_en'] }})</span>@endif</td>
                <td class="num">{{ $it['qty'] }} {{ $it['unit'] }}</td>
                <td class="num">{{ $it['rate'] }}</td>
                <td class="num">{{ $it['discount'] }}</td>
                <td class="num">{{ $it['amount'] }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <table style="margin-top:6px">
        <tr>
            <td style="width:55%;vertical-align:top">
                <div><strong>अक्षरमा:</strong> {{ $d['grand_words'] }}</div>
                <div style="margin-top:4px"><strong>भुक्तानी:</strong> {{ $d['methods'] }}</div>
                @if ($d['account_balance'] !== null)<div style="margin-top:4px">हालसम्मको कुल बाँकी: <strong>{{ $d['account_balance'] }}</strong></div>@endif
                @if ($d['notes'])<div style="margin-top:4px" class="muted">कैफियत: {{ $d['notes'] }}</div>@endif
            </td>
            <td>
                <table class="totals">
                    @foreach ($d['totals'] as $label => $val)
                        <tr><td>{{ $label }}</td><td class="num">{{ $val }}</td></tr>
                    @endforeach
                    <tr class="grand"><td>जम्मा (Grand Total)</td><td class="num">{{ $d['grand'] }}</td></tr>
                    @if ($d['paid'] !== null)
                        <tr><td>भुक्तानी प्राप्त</td><td class="num">{{ $d['paid'] }}</td></tr>
                        @if ($d['change'])<tr><td>फिर्ता</td><td class="num">{{ $d['change'] }}</td></tr>@endif
                        @if ($d['has_due'])<tr><td><strong>बाँकी (उधारो)</strong></td><td class="num"><strong>{{ $d['due'] }}</strong></td></tr>@endif
                    @endif
                </table>
            </td>
        </tr>
    </table>

    @if ($d['type'] === 'sale' && $d['shop']['terms'])
        <div style="margin-top:10px;font-size:11px" class="muted"><strong>नियम र सर्त:</strong> {!! nl2br(e($d['shop']['terms'])) !!}</div>
    @endif

    <div class="sign">अधिकृत हस्ताक्षर</div>
    <div style="clear:both"></div>
    <div style="text-align:center;margin-top:12px">{{ $d['shop']['footer'] }}</div>
    @if ($d['cashier'])<div class="muted" style="text-align:center;font-size:10px">Cashier: {{ $d['cashier'] }} · Printed: {{ now()->format('Y-m-d H:i') }}</div>@endif
</div>
@if (! $pdf)
    <script>window.addEventListener('load', () => setTimeout(() => window.print(), 300));</script>
@endif
</body>
</html>
