<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Services\SaleService;
use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canViewAll = $user->hasPermission('sales.view');
        $from = $request->date('from')?->startOfDay() ?? now()->startOfWeek()->startOfDay();
        $to = $request->date('to')?->endOfDay() ?? now()->endOfDay();

        $query = Sale::query()
            ->with(['customer:id,name', 'cashier:id,name'])
            ->when(! $canViewAll, fn ($q) => $q->where('cashier_id', $user->id))
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('invoice_no', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('cashier', fn ($c) => $c->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('payment_status'), fn ($q, $status) => $q->where('payment_status', $status))
            ->when($request->query('cashier') && $canViewAll, fn ($q, $cashier) => $q->where('cashier_id', $cashier))
            ->whereBetween('sale_date', [$from, $to]);

        $summary = (clone $query)
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total, COALESCE(SUM(due_amount), 0) as due, COUNT(*) as transactions')
            ->first();

        $sales = $query->latest('sale_date')->paginate(20)->withQueryString();

        return Inertia::render('Sales/Index', [
            'sales' => $sales->through(fn (Sale $sale) => [
                'id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'customer' => $sale->customer?->name ?? 'Walk-in',
                'cashier' => $sale->cashier?->name,
                'total' => (float) $sale->total_amount,
                'paid' => (float) $sale->paid_amount,
                'due' => (float) $sale->due_amount,
                'payment_status' => $sale->payment_status,
                'status' => $sale->status,
                'sale_date' => $sale->sale_date?->toIso8601String(),
            ]),
            'filters' => [
                'search' => $request->query('search', ''),
                'status' => $request->query('status', ''),
                'payment_status' => $request->query('payment_status', ''),
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'summary' => [
                'total' => round((float) $summary->total, 2),
                'due' => round((float) $summary->due, 2),
                'transactions' => (int) $summary->transactions,
            ],
            'canViewAll' => $canViewAll,
            'canVoid' => $user->hasPermission('sales.void'),
            'canReturn' => $user->hasPermission('sales.return'),
        ]);
    }

    public function show(Request $request, Sale $sale): Response
    {
        $this->authorizeView($request, $sale);

        return Inertia::render('Sales/Show', [
            'sale' => $this->salePayload($sale),
            'canVoid' => $request->user()->hasPermission('sales.void'),
            'canReturn' => $request->user()->hasPermission('sales.return'),
            'canReprint' => $request->user()->hasAnyPermission(['sales.reprint', 'sales.view', 'sales.view_own']),
            'printReceipt' => session('print_receipt') === $sale->id,
        ]);
    }

    public function receipt(Request $request, Sale $sale, SettingService $settings)
    {
        $this->authorizeView($request, $sale);

        $sale->load([
            'items.unit:id,short_name,name',
            'payments.paymentMethod',
            'customer',
            'cashier:id,name',
            'returns.items',
        ]);

        $format = $request->query('format', 'thermal');
        $width = (int) $settings->get('pos.thermal_width', 80);

        return response()->view('receipts.sale', [
            'sale' => $sale,
            'format' => in_array($format, ['thermal', 'a4'], true) ? $format : 'thermal',
            'width' => $width,
            'business' => $settings->shared()['business'],
            'receiptHeader' => $settings->get('pos.receipt_header', ''),
            'receiptFooter' => $settings->get('pos.receipt_footer', ''),
        ]);
    }

    public function void(Request $request, Sale $sale, SaleService $sales)
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $sales->void($sale, $request->user(), $request->input('reason'));

        return back()->with('success', "Sale {$sale->invoice_no} voided and stock restored.");
    }

    private function authorizeView(Request $request, Sale $sale): void
    {
        $user = $request->user();

        if ($user->hasPermission('sales.view')) {
            return;
        }

        if ((int) $sale->cashier_id !== (int) $user->id) {
            abort(403, 'You can only view your own sales.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function salePayload(Sale $sale): array
    {
        $sale->load([
            'items.product:id,name',
            'items.unit:id,short_name,name',
            'payments.paymentMethod',
            'customer',
            'cashier:id,name',
            'shift:id,opened_at,status',
            'returns.items',
        ]);

        return [
            'id' => $sale->id,
            'invoice_no' => $sale->invoice_no,
            'status' => $sale->status,
            'payment_status' => $sale->payment_status,
            'sale_date' => $sale->sale_date?->toIso8601String(),
            'customer' => $sale->customer ? [
                'id' => $sale->customer->id,
                'name' => $sale->customer->name,
                'phone' => $sale->customer->phone,
            ] : null,
            'cashier' => $sale->cashier?->name,
            'shift' => $sale->shift ? [
                'id' => $sale->shift->id,
                'opened_at' => $sale->shift->opened_at?->toIso8601String(),
                'status' => $sale->shift->status,
            ] : null,
            'subtotal' => (float) $sale->subtotal,
            'item_discount' => (float) $sale->item_discount,
            'order_discount' => (float) $sale->order_discount,
            'tax_amount' => (float) $sale->tax_amount,
            'total_amount' => (float) $sale->total_amount,
            'paid_amount' => (float) $sale->paid_amount,
            'change_amount' => (float) $sale->change_amount,
            'due_amount' => (float) $sale->due_amount,
            'notes' => $sale->notes,
            'items' => $sale->items->map(fn ($item) => [
                'id' => $item->id,
                'product' => $item->product_name,
                'sku' => $item->sku,
                'unit' => $item->unit?->short_name,
                'quantity' => (float) $item->quantity,
                'returned_quantity' => (float) $item->returned_quantity,
                'unit_price' => (float) $item->unit_price,
                'discount_amount' => (float) $item->discount_amount,
                'tax_rate' => (float) $item->tax_rate,
                'tax_amount' => (float) $item->tax_amount,
                'net_amount' => (float) $item->net_amount,
                'line_total' => (float) $item->line_total,
            ]),
            'payments' => $sale->payments->map(fn ($payment) => [
                'id' => $payment->id,
                'method' => $payment->paymentMethod?->name,
                'is_cash' => (bool) $payment->paymentMethod?->is_cash,
                'amount' => (float) $payment->amount,
                'reference' => $payment->reference,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ]),
            'returns' => $sale->returns->map(fn ($return) => [
                'id' => $return->id,
                'return_no' => $return->return_no,
                'refund_amount' => (float) $return->refund_amount,
                'status' => $return->status,
                'returned_at' => $return->returned_at?->toIso8601String(),
            ]),
        ];
    }
}
