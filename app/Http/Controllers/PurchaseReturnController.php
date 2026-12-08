<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePurchaseReturnRequest;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Services\PurchaseReturnService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseReturnController extends Controller
{
    public function index(Request $request): Response
    {
        $query = PurchaseReturn::query()
            ->with(['supplier:id,name', 'purchase:id,invoice_no', 'creator:id,name'])
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('return_no', 'like', "%{$search}%")
                        ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('purchase', fn ($p) => $p->where('invoice_no', 'like', "%{$search}%"));
                });
            })
            ->when($request->query('from'), fn ($q, $from) => $q->whereDate('returned_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->whereDate('returned_at', '<=', $to));

        $summary = (clone $query)
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total, COUNT(*) as count')
            ->first();

        return Inertia::render('Purchases/Returns/Index', [
            'returns' => $query->latest('returned_at')->paginate(20)->withQueryString()->through(fn (PurchaseReturn $return) => [
                'id' => $return->id,
                'return_no' => $return->return_no,
                'supplier' => $return->supplier?->name,
                'purchase_invoice' => $return->purchase?->invoice_no,
                'creator' => $return->creator?->name,
                'total_amount' => (float) $return->total_amount,
                'status' => $return->status,
                'returned_at' => $return->returned_at?->toIso8601String(),
            ]),
            'filters' => [
                'search' => $request->query('search', ''),
                'from' => $request->query('from', ''),
                'to' => $request->query('to', ''),
            ],
            'summary' => [
                'total' => round((float) $summary->total, 2),
                'count' => (int) $summary->count,
            ],
        ]);
    }

    public function create(Request $request, Purchase $purchase): Response
    {
        abort_unless($purchase->status === Purchase::STATUS_RECEIVED, 403, 'Only received purchases can be returned.');

        $purchase->load(['supplier:id,name', 'items.product:id,name,sku', 'items.unit:id,short_name']);

        $itemIds = $purchase->items->pluck('id');
        $returned = PurchaseReturnItem::query()
            ->whereIn('purchase_item_id', $itemIds)
            ->whereHas('purchaseReturn', fn ($q) => $q->where('status', PurchaseReturn::STATUS_COMPLETED))
            ->selectRaw('purchase_item_id, SUM(quantity) as returned')
            ->groupBy('purchase_item_id')
            ->pluck('returned', 'purchase_item_id');

        return Inertia::render('Purchases/Returns/Create', [
            'purchase' => [
                'id' => $purchase->id,
                'invoice_no' => $purchase->invoice_no,
                'supplier' => $purchase->supplier?->name,
                'purchase_date' => $purchase->purchase_date?->toDateString(),
                'items' => $purchase->items->map(fn (PurchaseItem $item) => [
                    'id' => $item->id,
                    'product' => $item->product?->name ?? 'Deleted product',
                    'sku' => $item->product?->sku,
                    'unit' => $item->unit?->short_name,
                    'quantity' => (float) $item->quantity,
                    'returned_quantity' => round((float) ($returned[$item->id] ?? 0), 3),
                    'returnable_quantity' => round((float) $item->quantity - (float) ($returned[$item->id] ?? 0), 3),
                    'unit_cost' => (float) $item->unit_cost,
                    'discount_amount' => (float) $item->discount_amount,
                    'conversion_factor' => (float) $item->conversion_factor,
                ]),
            ],
        ]);
    }

    public function store(StorePurchaseReturnRequest $request, Purchase $purchase, PurchaseReturnService $returns)
    {
        $return = $returns->create($purchase, $request->validated(), $request->user());

        return redirect()
            ->route('purchase-returns.show', $return)
            ->with('success', "Purchase return {$return->return_no} completed.");
    }

    public function show(Request $request, PurchaseReturn $purchaseReturn): Response
    {
        $purchaseReturn->load([
            'items.product:id,name',
            'purchase:id,invoice_no,total_amount',
            'supplier:id,name,phone',
            'creator:id,name',
        ]);

        return Inertia::render('Purchases/Returns/Show', [
            'return' => [
                'id' => $purchaseReturn->id,
                'return_no' => $purchaseReturn->return_no,
                'purchase_invoice' => $purchaseReturn->purchase?->invoice_no,
                'purchase_id' => $purchaseReturn->purchase_id,
                'supplier' => $purchaseReturn->supplier?->name,
                'supplier_phone' => $purchaseReturn->supplier?->phone,
                'creator' => $purchaseReturn->creator?->name,
                'total_amount' => (float) $purchaseReturn->total_amount,
                'reason' => $purchaseReturn->reason,
                'status' => $purchaseReturn->status,
                'returned_at' => $purchaseReturn->returned_at?->toIso8601String(),
                'items' => $purchaseReturn->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product' => $item->product?->name ?? 'Deleted product',
                    'quantity' => (float) $item->quantity,
                    'unit_cost' => (float) $item->unit_cost,
                    'line_total' => (float) $item->line_total,
                    'restock' => (bool) $item->restock,
                ]),
            ],
        ]);
    }
}
