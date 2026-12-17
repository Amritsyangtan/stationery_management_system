<!DOCTYPE html>
<html lang="ne">
<head>
    <meta charset="utf-8">
    @php($p = $d['purchase'])
    <title>खरिद {{ $p->purchase_no ?? 'Draft' }}</title>
    <style>
        @page { size: A4; margin: 12mm 10mm; }
        body { font-family: 'Mukta', 'Noto Sans Devanagari', 'freeserif', sans-serif; font-size: 12px; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #eee; border: 1px solid #999; padding: 4px; }
        td { border: 1px solid #ccc; padding: 3px 5px; }
        .nb td { border: none; }
        .num { text-align: right; white-space: nowrap; }
        .noprint { text-align: center; margin: 8px; }
        @media print { .noprint { display: none; } }
    </style>
</head>
<body>
@if (! $pdf)<div class="noprint"><button onclick="window.print()">🖨 Print</button></div>@endif
<table class="nb">
    <tr><td><h2 style="margin:0">{{ $d['shop']['name'] }}</h2>{{ $d['shop']['address'] }}</td><td class="num"><h3 style="margin:0">खरिद विवरण (Purchase)</h3>{{ $p->purchase_no ?? 'DRAFT' }}<br>मिति: {{ $d['date_bs'] }}</td></tr>
    <tr><td>Supplier: <strong>{{ $p->supplier->name }}</strong> {{ $p->supplier->pan_vat ? '(PAN/VAT ' . $p->supplier->pan_vat . ')' : '' }}</td><td class="num">Supplier Bill: {{ $p->supplier_invoice_no }}</td></tr>
</table>
<table style="margin-top:8px">
    <thead><tr><th>#</th><th>सामान</th><th>मात्रा</th><th>दर</th><th>छुट</th><th>VAT</th><th>रकम</th></tr></thead>
    <tbody>
    @foreach ($p->items as $i => $it)
        <tr>
            <td>{{ $i + 1 }}</td><td>{{ $it->product->name }}</td>
            <td class="num">{{ (float) $it->qty }} {{ $it->unit->short_name }}</td>
            <td class="num">{{ number_format($it->rate, 2) }}</td>
            <td class="num">{{ number_format($it->discount + $it->bill_discount_share, 2) }}</td>
            <td class="num">{{ number_format($it->vat_amount, 2) }}</td>
            <td class="num">{{ number_format($it->line_total, 2) }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<table class="nb" style="margin-top:6px;width:45%;margin-left:55%">
    <tr><td>कुल</td><td class="num">{{ number_format($p->subtotal, 2) }}</td></tr>
    <tr><td>छुट</td><td class="num">{{ number_format($p->item_discount + $p->bill_discount, 2) }}</td></tr>
    <tr><td>VAT</td><td class="num">{{ number_format($p->vat_amount, 2) }}</td></tr>
    <tr><td>अन्य खर्च</td><td class="num">{{ number_format($p->other_charges, 2) }}</td></tr>
    <tr><td><strong>जम्मा</strong></td><td class="num"><strong>{{ number_format($p->grand_total, 2) }}</strong></td></tr>
    <tr><td>तिरेको</td><td class="num">{{ number_format($p->paid_amount, 2) }}</td></tr>
    <tr><td>बाँकी</td><td class="num">{{ number_format($p->balance_due, 2) }}</td></tr>
</table>
@if ($p->notes)<p>कैफियत: {{ $p->notes }}</p>@endif
</body>
</html>
