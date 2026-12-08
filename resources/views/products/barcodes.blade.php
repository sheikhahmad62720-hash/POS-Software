@php
    $symbol = $business['currency_symbol'] ?? 'Rs';
    $rawCode = $product->barcode ?: $product->sku ?: (string) $product->id;
    $code39 = [
        '0' => 'nnnwwnwnn', '1' => 'wnnwnnnnw', '2' => 'nnwwnnnnw', '3' => 'wnwwnnnnn',
        '4' => 'nnnwwnnnw', '5' => 'wnnwwnnnn', '6' => 'nnwwwnnnn', '7' => 'nnnwnnwnw',
        '8' => 'wnnwnnwnn', '9' => 'nnwwnnwnn', 'A' => 'wnnnnwnnw', 'B' => 'nnwnnwnnw',
        'C' => 'wnwnnwnnn', 'D' => 'nnnnwwnnw', 'E' => 'wnnnwwnnn', 'F' => 'nnwnwwnnn',
        'G' => 'nnnnnwwnw', 'H' => 'wnnnnwwnn', 'I' => 'nnwnnwwnn', 'J' => 'nnnnwwwnn',
        'K' => 'wnnnnnnww', 'L' => 'nnwnnnnww', 'M' => 'wnwnnnnwn', 'N' => 'nnnnwnnww',
        'O' => 'wnnnwnnwn', 'P' => 'nnwnwnnwn', 'Q' => 'nnnnnnwww', 'R' => 'wnnnnnwwn',
        'S' => 'nnwnnnwwn', 'T' => 'nnnnwnwwn', 'U' => 'wwnnnnnnw', 'V' => 'nwwnnnnnw',
        'W' => 'wwwnnnnnn', 'X' => 'nwnnwnnnw', 'Y' => 'wwnnwnnnn', 'Z' => 'nwwnwnnnn',
        '-' => 'nwnnnnwnw', '.' => 'wwnnnnwnn', ' ' => 'nwwnnnwnn', '$' => 'nwnwnwnnn',
        '/' => 'nwnwnnnwn', '+' => 'nwnnnwnwn', '%' => 'nnnwnwnwn', '*' => 'nwnnwnwnn',
    ];
    $safeCode = preg_replace('/[^0-9A-Z\-. $\/+%]/', '', strtoupper($rawCode));
    $safeCode = $safeCode !== '' ? $safeCode : (string) $product->id;
    $encoded = str_split('*'.$safeCode.'*');
    $count = (int) ($count ?: 12);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Barcode labels · {{ $product->name }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #eef1f4;
            color: #0f172a;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
            font-size: 13px;
        }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 10;
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 12px;
            background: rgba(15, 23, 42, .88);
            backdrop-filter: blur(6px);
        }
        .toolbar button, .toolbar a {
            appearance: none;
            border: 1px solid rgba(255, 255, 255, .35);
            background: rgba(255, 255, 255, .12);
            color: #fff;
            font: inherit;
            font-weight: 600;
            padding: 7px 14px;
            border-radius: 8px;
            cursor: pointer;
            text-decoration: none;
        }
        .toolbar button.primary { background: #047857; border-color: #047857; }
        .toolbar a.active { background: #fff; color: #0f172a; border-color: #fff; }
        .page { max-width: 1100px; margin: 0 auto; padding: 18px 18px 48px; }
        .page-head { margin-bottom: 14px; }
        .page-head h1 { margin: 0; font-size: 18px; }
        .page-head p { margin: 3px 0 0; color: #64748b; font-size: 12px; }
        .labels { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 10px; }
        .label {
            background: #fff;
            border: 1px dashed #cbd5e1;
            border-radius: 6px;
            padding: 10px 12px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 116px;
            overflow: hidden;
        }
        .label .shop { font-size: 10px; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #047857; }
        .label .name { margin-top: 3px; font-size: 12px; font-weight: 700; line-height: 1.25; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .label .meta { margin-top: 2px; font-size: 10px; color: #64748b; }
        .barcode { display: flex; align-items: stretch; height: 40px; margin-top: 7px; overflow: hidden; }
        .barcode .char { display: flex; align-items: stretch; }
        .barcode .bar { background: #000; }
        .barcode .space { background: transparent; }
        .barcode .narrow { width: 1.6px; }
        .barcode .wide { width: 4px; }
        .label .code-text { margin-top: 3px; text-align: center; font-family: 'Courier New', ui-monospace, monospace; font-size: 10px; letter-spacing: .14em; }
        .label .price { margin-top: 4px; display: flex; justify-content: space-between; font-size: 11px; font-weight: 700; }
        .label .sku { color: #64748b; font-weight: 500; font-size: 10px; }
        @media print {
            body { background: #fff; }
            .toolbar, .page-head { display: none !important; }
            .page { max-width: none; padding: 0; }
            .labels { display: grid; grid-template-columns: repeat(3, 1fr); gap: 4mm; }
            .label { border: 1px dashed #94a3b8; border-radius: 2mm; break-inside: avoid; page-break-inside: avoid; }
            @page { size: A4; margin: 8mm; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="primary" onclick="window.print()">Print labels</button>
        @foreach ([12, 24, 48, 60] as $option)
            <a href="?count={{ $option }}" class="{{ $count === $option ? 'active' : '' }}">{{ $option }} labels</a>
        @endforeach
        <a href="{{ route('products.show', $product) }}">Back to product</a>
    </div>

    <main class="page">
        <div class="page-head">
            <h1>Barcode labels · {{ $product->name }}</h1>
            <p>
                {{ $count }} label(s) · Code 39 · {{ $product->barcode ? 'Barcode: '.$product->barcode : 'No barcode set, using SKU: '.$product->sku }}
            </p>
        </div>

        <div class="labels">
            @for ($i = 0; $i < $count; $i++)
                <div class="label">
                    <div>
                        <div class="shop">{{ $business['name'] ?? 'Shop 365' }}</div>
                        <div class="name" title="{{ $product->name }}">{{ $product->name }}</div>
                        <div class="meta">{{ $product->category?->name ?? 'General' }} · {{ $product->unit?->short_name }}</div>
                    </div>

                    <div class="barcode" role="img" aria-label="Barcode {{ $safeCode }}">
                        @foreach ($encoded as $char)
                            @php $pattern = $code39[$char] ?? $code39['*']; @endphp
                            <span class="char">
                                @foreach (str_split($pattern) as $index => $element)
                                    <span class="{{ $element === 'w' ? 'wide' : 'narrow' }} {{ $index % 2 === 0 ? 'bar' : 'space' }}"></span>
                                @endforeach
                            </span>
                        @endforeach
                    </div>

                    <div class="code-text">{{ $safeCode }}</div>
                    <div class="price">
                        <span>{{ $symbol }} {{ number_format((float) $product->selling_price, 2) }}</span>
                        <span class="sku">{{ $product->sku }}</span>
                    </div>
                </div>
            @endfor
        </div>
    </main>
</body>
</html>
