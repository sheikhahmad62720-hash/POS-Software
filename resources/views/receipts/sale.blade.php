@php
    $symbol = $business['currency_symbol'] ?? 'Rs';
    $money = fn ($value) => $symbol.' '.number_format((float) $value, 2);
    $isThermal = $format === 'thermal';
    $pageWidth = (int) ($width ?: 80);
    $completedReturns = $sale->returns->where('status', 'completed');
    $paidTotal = (float) $sale->payments->sum('amount');
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Receipt {{ $sale->invoice_no }}</title>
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
        .toolbar .primary { background: #047857; border-color: #047857; }
        .sheet {
            background: #fff;
            margin: 18px auto 48px;
            box-shadow: 0 20px 40px rgba(15, 23, 42, .12);
        }
        .muted { color: #64748b; }
        .right { text-align: right; }
        .center { text-align: center; }
        .row { display: flex; justify-content: space-between; gap: 12px; }
        .stack > * + * { margin-top: 6px; }
        hr { border: 0; border-top: 1px dashed #94a3b8; margin: 10px 0; }
        table { width: 100%; border-collapse: collapse; }

        /* Thermal layout */
        .sheet.thermal {
            width: {{ $pageWidth }}mm;
            max-width: 100%;
            padding: 4mm 3.5mm 6mm;
            font-family: 'Courier New', ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: {{ $pageWidth <= 58 ? '10px' : '11.5px' }};
            line-height: 1.4;
        }
        .thermal .shop-name { font-size: {{ $pageWidth <= 58 ? '15px' : '18px' }}; font-weight: 700; letter-spacing: .02em; }
        .thermal .shop-meta { font-size: {{ $pageWidth <= 58 ? '9.5px' : '10.5px' }}; color: #475569; }
        .thermal table.items th { text-align: left; font-size: 9.5px; text-transform: uppercase; letter-spacing: .04em; border-bottom: 1px solid #0f172a; padding-bottom: 3px; }
        .thermal table.items td { padding: 4px 0; vertical-align: top; }
        .thermal .item-name { font-weight: 700; }
        .thermal .item-meta { font-size: 9.5px; color: #475569; }
        .thermal .totals { width: 100%; }
        .thermal .totals td { padding: 1.5px 0; }
        .thermal .grand { font-size: {{ $pageWidth <= 58 ? '14px' : '16px' }}; font-weight: 700; border-top: 1px solid #0f172a; }
        .thermal .grand td { padding-top: 5px; }
        .thermal .barcode-note { margin-top: 8px; font-size: 10px; letter-spacing: .12em; text-align: center; }

        /* A4 layout */
        .sheet.a4 { width: 210mm; max-width: 100%; padding: 16mm 14mm; }
        .a4 .doc-head { display: flex; justify-content: space-between; gap: 24px; align-items: flex-start; border-bottom: 3px solid #047857; padding-bottom: 16px; }
        .a4 .brand { display: flex; gap: 14px; align-items: flex-start; }
        .a4 .logo { width: 62px; height: 62px; object-fit: contain; border-radius: 10px; border: 1px solid #e2e8f0; padding: 5px; }
        .a4 .logo-fallback { width: 62px; height: 62px; border-radius: 10px; display: grid; place-items: center; background: #ecfdf5; color: #047857; font-size: 24px; font-weight: 700; }
        .a4 .business-name { font-size: 22px; font-weight: 800; letter-spacing: -.01em; margin: 0; }
        .a4 .doc-title { text-align: right; }
        .a4 .doc-title h1 { margin: 0; font-size: 24px; letter-spacing: .04em; color: #047857; text-transform: uppercase; }
        .a4 .doc-meta { margin-top: 10px; font-size: 12px; }
        .a4 .doc-meta div { display: flex; justify-content: space-between; gap: 24px; }
        .a4 .doc-meta dt { color: #64748b; }
        .a4 .doc-meta dd { margin: 0; font-weight: 600; }
        .a4 .parties { display: grid; grid-template-columns: 1fr 1fr; gap: 18px; margin: 20px 0; }
        .a4 .panel { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; }
        .a4 .panel-label { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .08em; color: #64748b; margin-bottom: 6px; }
        .a4 table.items { margin-top: 6px; }
        .a4 table.items th { text-align: left; font-size: 10px; text-transform: uppercase; letter-spacing: .06em; color: #475569; background: #f1f5f9; padding: 8px 9px; border-bottom: 1px solid #cbd5e1; }
        .a4 table.items td { padding: 8px 9px; border-bottom: 1px solid #eef2f7; font-size: 12px; vertical-align: top; }
        .a4 table.items tbody tr:nth-child(even) { background: #fbfcfe; }
        .a4 .totals-wrap { display: flex; justify-content: flex-end; margin-top: 16px; }
        .a4 .totals { width: 320px; }
        .a4 .totals td { padding: 4px 0; }
        .a4 .totals .grand td { border-top: 2px solid #0f172a; padding-top: 8px; font-size: 16px; font-weight: 800; }
        .a4 .footnotes { margin-top: 26px; display: grid; grid-template-columns: 1fr 1fr; gap: 18px; }
        .a4 .note-box { border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; font-size: 12px; color: #475569; }
        .a4 .footer { margin-top: 28px; border-top: 1px solid #e2e8f0; padding-top: 12px; color: #64748b; font-size: 11px; text-align: center; }
        .badge { display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; background: #ecfdf5; color: #047857; }
        .badge.void { background: #fef2f2; color: #b91c1c; }

        @media print {
            body { background: #fff; font-size: 12px; }
            .toolbar { display: none !important; }
            .sheet { margin: 0; box-shadow: none; width: auto !important; max-width: none !important; padding: 0 !important; }
            .sheet.a4 { padding: 0 !important; }
            @page { margin: {{ $isThermal ? '2mm' : '12mm' }}; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" class="primary" onclick="window.print()">Print receipt</button>
        <a href="{{ $isThermal ? '?format=a4' : '?format=thermal' }}">{{ $isThermal ? 'View A4 invoice' : 'View thermal receipt' }}</a>
        <a href="{{ route('sales.show', $sale) }}">Back to sale</a>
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
                @if (! empty($business['phone']) || ! empty($business['email']))
                    <div class="shop-meta">{{ trim(($business['phone'] ?? '').' '.($business['email'] ?? '')) }}</div>
                @endif
            </header>

            <hr>

            <div class="stack">
                <div class="row"><span>Invoice</span><strong>{{ $sale->invoice_no }}</strong></div>
                <div class="row"><span>Date</span><span>{{ optional($sale->sale_date)->format('d M Y, h:i A') }}</span></div>
                <div class="row"><span>Cashier</span><span>{{ $sale->cashier?->name ?? '—' }}</span></div>
                <div class="row"><span>Customer</span><span>{{ $sale->customer?->name ?? 'Walk-in' }}</span></div>
                @if ($sale->customer?->phone)
                    <div class="row"><span>Phone</span><span>{{ $sale->customer->phone }}</span></div>
                @endif
                @if ($sale->status === 'voided')
                    <div class="center" style="margin-top:6px; border:1px solid #b91c1c; color:#b91c1c; padding:3px; font-weight:700; letter-spacing:.08em;">VOIDED SALE</div>
                @endif
            </div>

            <hr>

            <table class="items">
                <thead>
                    <tr>
                        <th>Item</th>
                        <th class="right">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sale->items as $item)
                        <tr>
                            <td>
                                <div class="item-name">{{ $item->product_name }}</div>
                                <div class="item-meta">
                                    {{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }}
                                    {{ $item->unit?->short_name }}
                                    &times; {{ number_format((float) $item->unit_price, 2) }}
                                    @if ((float) $item->discount_amount > 0)
                                        <br>Discount -{{ number_format((float) $item->discount_amount, 2) }}
                                    @endif
                                    @if ((float) $item->returned_quantity > 0)
                                        <br>Returned {{ rtrim(rtrim(number_format((float) $item->returned_quantity, 3, '.', ''), '0'), '.') }}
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
                <tr><td>Subtotal</td><td class="right">{{ number_format((float) $sale->subtotal, 2) }}</td></tr>
                @if ((float) $sale->item_discount > 0)
                    <tr><td>Item discounts</td><td class="right">-{{ number_format((float) $sale->item_discount, 2) }}</td></tr>
                @endif
                @if ((float) $sale->order_discount > 0)
                    <tr><td>Order discount</td><td class="right">-{{ number_format((float) $sale->order_discount, 2) }}</td></tr>
                @endif
                @if ((float) $sale->tax_amount > 0)
                    <tr><td>Tax</td><td class="right">{{ number_format((float) $sale->tax_amount, 2) }}</td></tr>
                @endif
                <tr class="grand"><td>TOTAL</td><td class="right">{{ number_format((float) $sale->total_amount, 2) }}</td></tr>
                <tr><td>Paid</td><td class="right">{{ number_format($paidTotal, 2) }}</td></tr>
                @if ((float) $sale->change_amount > 0)
                    <tr><td>Change</td><td class="right">{{ number_format((float) $sale->change_amount, 2) }}</td></tr>
                @endif
                @if ((float) $sale->due_amount > 0)
                    <tr><td><strong>Due</strong></td><td class="right"><strong>{{ number_format((float) $sale->due_amount, 2) }}</strong></td></tr>
                @endif
            </table>

            @if ($sale->payments->count())
                <hr>
                <div class="stack">
                    @foreach ($sale->payments as $payment)
                        <div class="row">
                            <span>{{ $payment->paymentMethod?->name ?? 'Payment' }}@if ($payment->reference) · {{ $payment->reference }}@endif</span>
                            <span>{{ number_format((float) $payment->amount, 2) }}</span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($completedReturns->count())
                <hr>
                <div class="stack">
                    <div class="center" style="font-weight:700; letter-spacing:.04em;">RETURNS</div>
                    @foreach ($completedReturns as $return)
                        <div class="row">
                            <span>{{ $return->return_no }}</span>
                            <span>{{ number_format((float) $return->refund_amount, 2) }}</span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($sale->notes)
                <hr>
                <div class="shop-meta">{{ $sale->notes }}</div>
            @endif

            <hr>

            <div class="center stack shop-meta">
                @if ($receiptHeader)
                    <div>{{ $receiptHeader }}</div>
                @endif
                @if ($receiptFooter)
                    <div>{{ $receiptFooter }}</div>
                @endif
                <div style="margin-top:6px;">{{ $sale->invoice_no }}</div>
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
                    <h1>Invoice</h1>
                    <dl class="doc-meta">
                        <div><dt>Invoice no</dt><dd>{{ $sale->invoice_no }}</dd></div>
                        <div><dt>Date</dt><dd>{{ optional($sale->sale_date)->format('d M Y, h:i A') }}</dd></div>
                        <div><dt>Cashier</dt><dd>{{ $sale->cashier?->name ?? '—' }}</dd></div>
                        <div>
                            <dt>Status</dt>
                            <dd><span class="badge {{ $sale->status === 'voided' ? 'void' : '' }}">{{ $sale->status }}</span></dd>
                        </div>
                    </dl>
                </div>
            </div>

            <div class="parties">
                <div class="panel">
                    <div class="panel-label">Billed to</div>
                    <div style="font-weight:700;">{{ $sale->customer?->name ?? 'Walk-in customer' }}</div>
                    @if ($sale->customer?->phone)<div class="muted">{{ $sale->customer->phone }}</div>@endif
                    @if ($sale->customer?->email)<div class="muted">{{ $sale->customer->email }}</div>@endif
                    @if ($sale->customer?->address)<div class="muted">{{ $sale->customer->address }}</div>@endif
                </div>
                <div class="panel">
                    <div class="panel-label">Payment summary</div>
                    <div class="row"><span class="muted">Total</span><strong>{{ $money($sale->total_amount) }}</strong></div>
                    <div class="row"><span class="muted">Paid</span><span>{{ $money($paidTotal) }}</span></div>
                    <div class="row"><span class="muted">Due</span><strong>{{ $money($sale->due_amount) }}</strong></div>
                </div>
            </div>

            <table class="items">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Item</th>
                        <th class="right">Qty</th>
                        <th class="right">Unit price</th>
                        <th class="right">Discount</th>
                        <th class="right">Tax</th>
                        <th class="right">Total</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($sale->items as $index => $item)
                        <tr>
                            <td class="muted">{{ $index + 1 }}</td>
                            <td>
                                <div style="font-weight:600;">{{ $item->product_name }}</div>
                                <div class="muted" style="font-size:11px;">{{ $item->sku ?: '—' }}</div>
                            </td>
                            <td class="right">{{ rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.') }} {{ $item->unit?->short_name }}</td>
                            <td class="right">{{ $money($item->unit_price) }}</td>
                            <td class="right">{{ $money($item->discount_amount) }}</td>
                            <td class="right">{{ $money($item->tax_amount) }}</td>
                            <td class="right" style="font-weight:600;">{{ $money($item->line_total) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <div class="totals-wrap">
                <table class="totals">
                    <tr><td class="muted">Subtotal</td><td class="right">{{ $money($sale->subtotal) }}</td></tr>
                    @if ((float) $sale->item_discount > 0)
                        <tr><td class="muted">Item discounts</td><td class="right">-{{ $money($sale->item_discount) }}</td></tr>
                    @endif
                    @if ((float) $sale->order_discount > 0)
                        <tr><td class="muted">Order discount</td><td class="right">-{{ $money($sale->order_discount) }}</td></tr>
                    @endif
                    <tr><td class="muted">Tax</td><td class="right">{{ $money($sale->tax_amount) }}</td></tr>
                    <tr class="grand"><td>Total</td><td class="right">{{ $money($sale->total_amount) }}</td></tr>
                    <tr><td class="muted">Paid</td><td class="right">{{ $money($paidTotal) }}</td></tr>
                    @if ((float) $sale->change_amount > 0)
                        <tr><td class="muted">Change given</td><td class="right">{{ $money($sale->change_amount) }}</td></tr>
                    @endif
                    <tr><td class="muted">Balance due</td><td class="right" style="font-weight:700;">{{ $money($sale->due_amount) }}</td></tr>
                </table>
            </div>

            <div class="footnotes">
                <div class="note-box">
                    <div class="panel-label">Payments</div>
                    @forelse ($sale->payments as $payment)
                        <div class="row">
                            <span>{{ $payment->paymentMethod?->name ?? 'Payment' }}@if ($payment->reference) · {{ $payment->reference }}@endif</span>
                            <span>{{ $money($payment->amount) }}</span>
                        </div>
                    @empty
                        <div class="muted">No payments recorded.</div>
                    @endforelse
                </div>
                <div class="note-box">
                    <div class="panel-label">Notes</div>
                    <div>{{ $sale->notes ?: 'Thank you for shopping with us.' }}</div>
                    @if ($completedReturns->count())
                        <div class="panel-label" style="margin-top:10px;">Returns</div>
                        @foreach ($completedReturns as $return)
                            <div class="row">
                                <span>{{ $return->return_no }}</span>
                                <span>{{ $money($return->refund_amount) }}</span>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>

            <div class="footer">
                @if ($receiptHeader)<div>{{ $receiptHeader }}</div>@endif
                <div>{{ $receiptFooter }}</div>
                <div style="margin-top:6px;">{{ $business['name'] ?? 'Shop 365' }} · {{ $sale->invoice_no }}</div>
            </div>
        </main>
    @endif
</body>
</html>
