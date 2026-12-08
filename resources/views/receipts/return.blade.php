@php
    $symbol = $business['currency_symbol'] ?? 'Rs';
    $money = fn ($value) => $symbol.' '.number_format((float) $value, 2);
    $isThermal = $format === 'thermal';
    $pageWidth = (int) ($width ?: 80);
    $creditValue = round((float) $return->subtotal + (float) $return->tax_amount, 2);
    $dueApplied = round(max(0, $creditValue - (float) $return->refund_amount), 2);
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Return {{ $return->return_no }}</title>
    <style>
        :root { color-scheme: light; }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            background: #eef1f4;
            color: #0f172a;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif;
            font-size: 13px;
            line-height: 1.45;
        }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 10;
            display: flex;
            justify-content: center;
            gap: 8px;
            padding: 12px;
            background: rgba(15, 23, 42, .85);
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
        .toolbar button:hover, .toolbar a:hover { background: rgba(255, 255, 255, .22); }
        .toolbar .primary { background: #be123c; border-color: #be123c; }
        .sheet { background: #fff; margin: 18px auto 48px; box-shadow: 0 20px 40px rgba(15, 23, 42, .12); }
        .muted { color: #64748b; }
        .right { text-align: right; }
        .center { text-align: center; }
        .row { display: flex; justify-content: space-between; gap: 12px; }
        .stack > * + * { margin-top: 6px; }
        hr { border: 0; border-top: 1px dashed #94a3b8; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; }

        .sheet.thermal {
            width: {{ $pageWidth }}mm;
            max-width: 100%;
            padding: 4mm 3.5mm 6mm;
            font-family: 'Courier New', ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: {{ $pageWidth <= 58 ? '10px' : '11.5px' }};
            line-height: 1.4;
        }
        .thermal .shop-name { font-size: {{ $pageWidth <= 58 ? '15px' : '18px' }}; font-weight: 700; }
        .thermal .shop-meta { font-size: {{ $pageWidth <= 58 ? '9.5px' : '10.5px' }}; color: #475569; }
        .thermal table.items th { text-align: left; font-size: 9.5px; text-transform: uppercase; border-bottom: 1px solid #0f172a; padding-bottom: 3px; }
        .thermal table.items td { padding: 4px 0; vertical-align: top; }
        .thermal .totals td { padding: 1.5px 0; }
        .thermal .grand { font-size: {{ $pageWidth <= 58 ? '14px' : '16px' }}; font-weight: 700; border-top: 1px solid #0f172a; }
        .thermal .grand td { padding-top: 5px; }

        .sheet.a4 { width: 210mm; max-width: 100%; padding: 16mm 14mm; }
        .a4 .doc-head { display: flex; justify-content: space-between; gap: 24px; align-items: flex-start; border-bottom: 3px solid #be123c; padding-bottom: 16px; }
        .a4 .brand { display: flex; gap: 14px; align-items: flex-start; }
        .a4 .logo { width: 62px; height: 62px; object-fit: contain; border-radius: 10px; border: 1px solid #e2e8f0; padding: 5px; }
        .a4 .logo-fallback { width: 62px; height: 62px; border-radius: 10px; display: grid; place-items: center; background: #fff1f2; color: #be123c; font-size: 24px; font-weight: 700; }
        .a4 .business-name { font-size: 22px; font-weight: 800; margin: 0; }
        .a4 .doc-title h1 { margin: 0; font-size: 22px; letter-spacing: .04em; color: #be123c; text-transform: uppercase; }
        .a4 .doc-meta { margin-top: 10px; font-size: 12px; }
        .a4 .doc-meta div { display: flex; justify-content: space-between; gap: 24px; }
        .a4 .doc-meta dt { color: #64748b; }
        .a4 .doc-meta dd { margin: 0; font-weight: 600; }
        .a4 .panels { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin: 20px 0; }
        .a4 .panel { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; }
        .a4 .panel-label { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: #64748b; margin-bottom: 6px; }
        .a4 table.items th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: #475569; background: #f1f5f9; padding: 8px 9px; border-bottom: 1px solid #cbd5e1; }
        .a4 table.items td { padding: 8px 9px; border-bottom: 1px solid #eef2f7; font-size: 12px; }
        .a4 .totals-wrap { display: flex; justify-content: flex-end; margin-top: 16px; }
        .a4 .totals { width: 320px; }
        .a4 .totals td { padding: 4px 0; }
        .a4 .totals .grand td { border-top: 2px solid #0f172a; padding-top: 8px; font-size: 16px; font-weight: 800; }
        .a4 .footer { margin-top: 28px; border-top: 1px solid #e2e8f0; padding-top: 12px; color: #64748b; font-size: 11px; text-align: center; }

        @media print {
            body { background: #fff; font-size: 12px; }
            .toolbar { display: none !important; }
            .sheet { margin: 0; box-shadow: none; width: auto !important; max-width: none !important; padding: 0 !important; }
            @page { margin: {{ $isThermal ? '2mm' : '12mm' }}; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="primary" onclick="window.print()">Print receipt</button>
        <a href="{{ $isThermal ? '?format=a4' : '?format=thermal' }}">{{ $isThermal ? 'View A4 return slip' : 'View thermal receipt' }}</a>
        <a href="{{ route('returns.show', $return) }}">Back to return</a>
    </div>

    @if ($isThermal)
        <main class="sheet thermal">
            <header class="center stack">
                <div class="shop-name">{{ $business['name'] ?? 'Shop 365' }}</div>
                @if (! empty($business['tagline']))
                    <div class="shop-meta">{{ $business['tagline'] }}</div>
                @endif
                @if (! empty($business['address']))
                    <div class="shop-meta">{{ $business['address'] }}</div>
                @endif
                @if (! empty($business['phone']))
                    <div class="shop-meta">{{ $business['phone'] }}</div>
                @endif
                <div style="margin-top:6px; font-weight:700; letter-spacing:.06em;">SALES RETURN</div>
            </header>

            <hr>

            <div class="stack">
                <div class="row"><span>Return no</span><strong>{{ $return->return_no }}</strong></div>
                <div class="row"><span>Invoice</span><span>{{ $return->sale?->invoice_no ?? '—' }}</span></div>
                <div class="row"><span>Date</span><span>{{ optional($return->returned_at)->format('d M Y, h:i A') }}</span></div>
                <div class="row"><span>Processed by</span><span>{{ $return->creator?->name ?? '—' }}</span></div>
                <div class="row"><span>Refund</span><span>{{ $return->refundMethod?->name ?? 'Due adjustment' }}</span></div>
            </div>

            <hr>

            <table class="items">
                <thead>
                    <tr><th>Item</th><th class="right">Amount</th></tr>
                </thead>
                <tbody>
                    @foreach ($return->items as $item)
                        <tr>
                            <td>
                                <div style="font-weight:700;">{{ $item->product?->name ?? 'Deleted product' }}</div>
                                <div class="shop-meta">
                                    {{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }}
                                    &times; {{ number_format((float) $item->unit_price, 2) }}
                                    @if ((float) $item->damaged_quantity > 0)
                                        <br>Damaged {{ rtrim(rtrim(number_format((float) $item->damaged_quantity, 3, '.', ''), '0'), '.') }}
                                    @endif
                                </div>
                            </td>
                            <td class="right">{{ number_format((float) $item->line_total, 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <hr>

            <table class="totals">
                <tr><td>Net</td><td class="right">{{ number_format((float) $return->subtotal, 2) }}</td></tr>
                @if ((float) $return->tax_amount > 0)
                    <tr><td>Tax</td><td class="right">{{ number_format((float) $return->tax_amount, 2) }}</td></tr>
                @endif
                <tr class="grand"><td>RETURN VALUE</td><td class="right">{{ number_format($creditValue, 2) }}</td></tr>
                <tr><td>Applied to due</td><td class="right">{{ number_format($dueApplied, 2) }}</td></tr>
                <tr><td><strong>Refunded</strong></td><td class="right"><strong>{{ number_format((float) $return->refund_amount, 2) }}</strong></td></tr>
            </table>

            @if ($return->reason)
                <hr>
                <div class="shop-meta">Reason: {{ $return->reason }}</div>
            @endif

            <hr>

            <div class="center stack shop-meta">
                @if ($receiptFooter)
                    <div>{{ $receiptFooter }}</div>
                @endif
                <div style="margin-top:6px;">{{ $return->return_no }}</div>
            </div>
        </main>
    @else
        <main class="sheet a4">
            <div class="doc-head">
                <div class="brand">
                    @if (! empty($business['logo_url']))
                        <img src="{{ $business['logo_url'] }}" alt="{{ $business['name'] ?? 'Shop 365' }}" class="logo">
                    @else
                        <div class="logo-fallback">{{ strtoupper(substr($business['name'] ?? 'S', 0, 1)) }}</div>
                    @endif
                    <div>
                        <h2 class="business-name">{{ $business['name'] ?? 'Shop 365' }}</h2>
                        @if (! empty($business['tagline']))
                            <div class="muted" style="font-size:12px;">{{ $business['tagline'] }}</div>
                        @endif
                        <div class="muted" style="font-size:12px; margin-top:6px;">
                            @if (! empty($business['address']))<div>{{ $business['address'] }}</div>@endif
                            <div>{{ trim(($business['phone'] ?? '').' '.($business['email'] ?? '')) }}</div>
                        </div>
                    </div>
                </div>
                <div class="doc-title">
                    <h1>Sales Return</h1>
                    <dl class="doc-meta">
                        <div><dt>Return no</dt><dd>{{ $return->return_no }}</dd></div>
                        <div><dt>Invoice</dt><dd>{{ $return->sale?->invoice_no ?? '—' }}</dd></div>
                        <div><dt>Date</dt><dd>{{ optional($return->returned_at)->format('d M Y, h:i A') }}</dd></div>
                        <div><dt>Processed by</dt><dd>{{ $return->creator?->name ?? '—' }}</dd></div>
                    </dl>
                </div>
            </div>

            <div class="panels">
                <div class="panel">
                    <div class="panel-label">Refund method</div>
                    <div style="font-weight:700;">{{ $return->refundMethod?->name ?? 'Applied to outstanding due' }}</div>
                    <div class="muted" style="margin-top:4px;">Refunded {{ $money($return->refund_amount) }}</div>
                </div>
                <div class="panel">
                    <div class="panel-label">Summary</div>
                    <div class="row"><span class="muted">Return value</span><strong>{{ $money($creditValue) }}</strong></div>
                    <div class="row"><span class="muted">Applied to due</span><span>{{ $money($dueApplied) }}</span></div>
                    <div class="row"><span class="muted">Refunded</span><strong>{{ $money($return->refund_amount) }}</strong></div>
                </div>
            </div>

            <table class="items">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Product</th>
                        <th class="right">Qty</th>
                        <th class="right">Restocked</th>
                        <th class="right">Damaged</th>
                        <th class="right">Unit price</th>
                        <th class="right">Net</th>
                        <th class="right">Tax</th>
                        <th class="right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($return->items as $index => $item)
                        <tr>
                            <td class="muted">{{ $index + 1 }}</td>
                            <td style="font-weight:600;">{{ $item->product?->name ?? 'Deleted product' }}</td>
                            <td class="right">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }}</td>
                            <td class="right">{{ rtrim(rtrim(number_format((float) $item->restock_quantity, 3, '.', ''), '0'), '.') }}</td>
                            <td class="right">{{ rtrim(rtrim(number_format((float) $item->damaged_quantity, 3, '.', ''), '0'), '.') }}</td>
                            <td class="right">{{ $money($item->unit_price) }}</td>
                            <td class="right">{{ $money($item->net_amount) }}</td>
                            <td class="right">{{ $money($item->tax_amount) }}</td>
                            <td class="right" style="font-weight:600;">{{ $money($item->line_total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="totals-wrap">
                <table class="totals">
                    <tr><td class="muted">Net</td><td class="right">{{ $money($return->subtotal) }}</td></tr>
                    <tr><td class="muted">Tax</td><td class="right">{{ $money($return->tax_amount) }}</td></tr>
                    <tr class="grand"><td>Return value</td><td class="right">{{ $money($creditValue) }}</td></tr>
                    <tr><td class="muted">Applied to due</td><td class="right">{{ $money($dueApplied) }}</td></tr>
                    <tr><td class="muted">Refunded</td><td class="right" style="font-weight:700;">{{ $money($return->refund_amount) }}</td></tr>
                </table>
            </div>

            @if ($return->reason)
                <div class="panel" style="margin-top:20px;">
                    <div class="panel-label">Reason for return</div>
                    <div style="font-size:12px;">{{ $return->reason }}</div>
                </div>
            @endif

            <div class="footer">
                <div>{{ $receiptFooter }}</div>
                <div style="margin-top:6px;">{{ $business['name'] ?? 'Shop 365' }} · {{ $return->return_no }}</div>
            </div>
        </main>
    @endif
</body>
</html>
