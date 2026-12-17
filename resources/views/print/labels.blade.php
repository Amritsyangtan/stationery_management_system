<!DOCTYPE html>
<html lang="ne">
<head>
    <meta charset="utf-8">
    <title>Barcode Labels</title>
    <style>
        @page { size: A4; margin: 8mm; }
        body { font-family: 'Mukta', Arial, sans-serif; margin: 0; }
        .grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: 3mm; }
        .lbl { border: 1px dashed #bbb; padding: 2mm; text-align: center; height: 32mm; overflow: hidden; page-break-inside: avoid; }
        .lbl .shop { font-size: 9px; }
        .lbl .name { font-size: 10px; font-weight: 700; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .lbl svg { max-width: 100%; height: 12mm; }
        .lbl .code { font-size: 10px; letter-spacing: 1px; }
        .lbl .price { font-size: 12px; font-weight: 700; }
        .noprint { text-align: center; margin: 8px; }
        @media print { .noprint { display: none; } .lbl { border-color: transparent; } }
    </style>
</head>
<body>
<div class="noprint"><button onclick="window.print()">🖨 Print ({{ count($labels) }} label)</button>
    @if (! count($labels)) <p>Barcode भएको unit छैन — पहिले "Barcode बनाउने" गर्नुहोस्।</p> @endif
</div>
<div class="grid">
    @foreach ($labels as $l)
        <div class="lbl">
            <div class="shop">{{ $shop['name_np'] ?: $shop['name'] }}</div>
            <div class="name">{{ $l['name'] }} ({{ $l['unit'] }})</div>
            {!! $l['svg'] !!}
            <div class="code">{{ $l['code'] }}</div>
            <div class="price">रु. {{ number_format($l['price'], 2) }}</div>
        </div>
    @endforeach
</div>
</body>
</html>
