<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSaleReturnRequest;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\SaleReturnService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SaleReturnController extends Controller
{
    public function index(Request $request): Response
    {
        $query = SaleReturn::query()
            ->with(['sale:id,invoice_no', 'creator:id,name', 'refundMethod:id,name'])
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('return_no', 'like', "%{$search}%")
                        ->orWhereHas('sale', fn ($s) => $s->where('invoice_no', 'like', "%{$search}%"));
                });
            })
            ->when($request->query('from'), fn ($q, $from) => $q->whereDate('returned_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->whereDate('returned_at', '<=', $to));

        $summary = (clone $query)
            ->selectRaw('COALESCE(SUM(refund_amount), 0) as refunded, COUNT(*) as total')
            ->first();

        return Inertia::render('Returns/Index', [
            'returns' => $query->latest('returned_at')->paginate(20)->withQueryString()->through(fn (SaleReturn $return) => [
                'id' => $return->id,
                'return_no' => $return->return_no,
                'sale_id' => $return->sale_id,
                'invoice_no' => $return->sale?->invoice_no,
                'cashier' => $return->creator?->name,
                'refund_method' => $return->refundMethod?->name,
                'refund_amount' => (float) $return->refund_amount,
                'status' => $return->status,
                'returned_at' => $return->returned_at?->toIso8601String(),
            ]),
            'filters' => [
                'search' => $request->query('search', ''),
                'from' => $request->query('from', ''),
                'to' => $request->query('to', ''),
            ],
            'summary' => [
                'refunded' => round((float) $summary->refunded, 2),
                'total' => (int) $summary->total,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        $sale = null;

        if ($request->query('sale')) {
            $sale = Sale::query()
                ->with(['items.unit:id,short_name', 'customer:id,name,phone'])
                ->where('status', Sale::STATUS_COMPLETED)
                ->findOrFail($request->query('sale'));
        }

        $search = $request->query('search');

        $sales = Sale::query()
            ->with('customer:id,name')
            ->where('status', Sale::STATUS_COMPLETED)
            ->when($search, function ($q) use ($search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('invoice_no', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('sale_date')
            ->limit(20)
            ->get(['id', 'invoice_no', 'customer_id', 'total_amount', 'due_amount', 'paid_amount', 'sale_date']);

        return Inertia::render('Returns/Create', [
            'sale' => $sale ? [
                'id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'customer' => $sale->customer?->name ?? 'Walk-in',
                'customer_phone' => $sale->customer?->phone,
                'total_amount' => (float) $sale->total_amount,
                'paid_amount' => (float) $sale->paid_amount,
                'due_amount' => (float) $sale->due_amount,
                'tax_amount' => (float) $sale->tax_amount,
                'sale_date' => $sale->sale_date?->toIso8601String(),
                'items' => $sale->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product' => $item->product_name,
                    'sku' => $item->sku,
                    'unit' => $item->unit?->short_name,
                    'quantity' => (float) $item->quantity,
                    'returned_quantity' => (float) $item->returned_quantity,
                    'returnable_quantity' => $item->returnableQuantity(),
                    'unit_price' => (float) $item->unit_price,
                    'line_total' => (float) $item->line_total,
                    'net_amount' => (float) $item->net_amount,
                    'tax_amount' => (float) $item->tax_amount,
                ]),
            ] : null,
            'sales' => $sales->map(fn (Sale $s) => [
                'id' => $s->id,
                'invoice_no' => $s->invoice_no,
                'customer' => $s->customer?->name ?? 'Walk-in',
                'total_amount' => (float) $s->total_amount,
                'due_amount' => (float) $s->due_amount,
                'sale_date' => $s->sale_date?->toIso8601String(),
            ]),
            'paymentMethods' => PaymentMethod::query()->active()->get(['id', 'name', 'is_cash']),
            'filters' => ['search' => $search ?? ''],
        ]);
    }

    public function store(StoreSaleReturnRequest $request, SaleReturnService $returns)
    {
        $sale = Sale::query()->findOrFail($request->integer('sale_id'));
        $return = $returns->create($sale, $request->validated(), $request->user());

        return redirect()
            ->route('returns.show', $return)
            ->with('success', "Return {$return->return_no} processed.");
    }

    public function show(Request $request, SaleReturn $saleReturn): Response
    {
        $saleReturn->load([
            'items.product:id,name',
            'sale:id,invoice_no,customer_id,total_amount,due_amount,paid_amount',
            'sale.customer:id,name',
            'creator:id,name',
            'refundMethod:id,name',
        ]);

        return Inertia::render('Returns/Show', [
            'return' => [
                'id' => $saleReturn->id,
                'return_no' => $saleReturn->return_no,
                'invoice_no' => $saleReturn->sale?->invoice_no,
                'sale_id' => $saleReturn->sale_id,
                'customer' => $saleReturn->sale?->customer?->name ?? 'Walk-in',
                'cashier' => $saleReturn->creator?->name,
                'refund_method' => $saleReturn->refundMethod?->name,
                'subtotal' => (float) $saleReturn->subtotal,
                'tax_amount' => (float) $saleReturn->tax_amount,
                'refund_amount' => (float) $saleReturn->refund_amount,
                'reason' => $saleReturn->reason,
                'status' => $saleReturn->status,
                'returned_at' => $saleReturn->returned_at?->toIso8601String(),
                'items' => $saleReturn->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product' => $item->product?->name ?? 'Deleted product',
                    'quantity' => (float) $item->quantity,
                    'unit_price' => (float) $item->unit_price,
                    'net_amount' => (float) $item->net_amount,
                    'tax_amount' => (float) $item->tax_amount,
                    'line_total' => (float) $item->line_total,
                    'restock_quantity' => (float) $item->restock_quantity,
                    'damaged_quantity' => (float) $item->damaged_quantity,
                ]),
            ],
        ]);
    }

    public function receipt(Request $request, SaleReturn $saleReturn, \App\Services\SettingService $settings)
    {
        $saleReturn->load(['items.product:id,name', 'sale:id,invoice_no', 'creator:id,name', 'refundMethod:id,name']);

        $format = $request->query('format', 'thermal');
        $width = (int) $settings->get('pos.thermal_width', 80);

        return response()->view('receipts.return', [
            'return' => $saleReturn,
            'format' => in_array($format, ['thermal', 'a4'], true) ? $format : 'thermal',
            'width' => $width,
            'business' => $settings->shared()['business'],
            'receiptFooter' => $settings->get('pos.receipt_footer', ''),
        ]);
    }
}
