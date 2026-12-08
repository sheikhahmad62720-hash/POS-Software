<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePurchaseRequest;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\Unit;
use App\Services\AuditService;
use App\Services\PurchaseService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseController extends Controller
{
    public function index(Request $request): Response
    {
        $from = $request->date('from')?->startOfDay() ?? now()->startOfMonth()->startOfDay();
        $to = $request->date('to')?->endOfDay() ?? now()->endOfDay();

        $query = Purchase::query()
            ->with(['supplier:id,name', 'creator:id,name'])
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('invoice_no', 'like', "%{$search}%")
                        ->orWhereHas('supplier', fn ($s) => $s->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('payment_status'), fn ($q, $status) => $q->where('payment_status', $status))
            ->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()]);

        $summary = (clone $query)
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total, COALESCE(SUM(paid_amount), 0) as paid, COALESCE(SUM(due_amount), 0) as due, COUNT(*) as orders')
            ->first();

        return Inertia::render('Purchases/Index', [
            'purchases' => $query->latest('purchase_date')->latest('id')->paginate(20)->withQueryString()->through(fn (Purchase $purchase) => [
                'id' => $purchase->id,
                'invoice_no' => $purchase->invoice_no,
                'supplier' => $purchase->supplier?->name,
                'creator' => $purchase->creator?->name,
                'purchase_date' => $purchase->purchase_date?->toDateString(),
                'total_amount' => (float) $purchase->total_amount,
                'paid_amount' => (float) $purchase->paid_amount,
                'due_amount' => (float) $purchase->due_amount,
                'payment_status' => $purchase->payment_status,
                'status' => $purchase->status,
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
                'paid' => round((float) $summary->paid, 2),
                'due' => round((float) $summary->due, 2),
                'orders' => (int) $summary->orders,
            ],
            'permissions' => $this->permissions($request),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Purchases/Form', [
            'purchase' => null,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'company_name']),
            'products' => $this->productOptions(),
            'units' => Unit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'short_name', 'conversion_factor']),
            'paymentMethods' => PaymentMethod::query()->active()->get(['id', 'name', 'is_cash']),
            'defaultTaxRate' => (float) app(\App\Services\SettingService::class)->get('tax.default_rate', 0),
        ]);
    }

    public function store(StorePurchaseRequest $request, PurchaseService $purchases)
    {
        $purchase = $purchases->create($request->validated(), $request->user());

        return redirect()
            ->route('purchases.show', $purchase)
            ->with('success', "Purchase {$purchase->invoice_no} saved.");
    }

    public function show(Request $request, Purchase $purchase): Response
    {
        $purchase->load([
            'items.product:id,name,sku',
            'items.unit:id,short_name,name',
            'payments.paymentMethod:id,name',
            'payments',
            'returns',
            'supplier',
            'creator:id,name',
            'receiver:id,name',
        ]);

        return Inertia::render('Purchases/Show', [
            'purchase' => [
                'id' => $purchase->id,
                'invoice_no' => $purchase->invoice_no,
                'supplier' => $purchase->supplier ? [
                    'id' => $purchase->supplier->id,
                    'name' => $purchase->supplier->name,
                    'phone' => $purchase->supplier->phone,
                ] : null,
                'creator' => $purchase->creator?->name,
                'receiver' => $purchase->receiver?->name,
                'purchase_date' => $purchase->purchase_date?->toDateString(),
                'received_at' => $purchase->received_at?->toIso8601String(),
                'status' => $purchase->status,
                'payment_status' => $purchase->payment_status,
                'subtotal' => (float) $purchase->subtotal,
                'discount_amount' => (float) $purchase->discount_amount,
                'tax_amount' => (float) $purchase->tax_amount,
                'additional_charges' => (float) $purchase->additional_charges,
                'total_amount' => (float) $purchase->total_amount,
                'paid_amount' => (float) $purchase->paid_amount,
                'due_amount' => (float) $purchase->due_amount,
                'notes' => $purchase->notes,
                'items' => $purchase->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product' => $item->product?->name ?? 'Deleted product',
                    'sku' => $item->product?->sku,
                    'unit' => $item->unit?->short_name,
                    'quantity' => (float) $item->quantity,
                    'conversion_factor' => (float) $item->conversion_factor,
                    'stock_quantity' => (float) $item->stock_quantity,
                    'unit_cost' => (float) $item->unit_cost,
                    'discount_amount' => (float) $item->discount_amount,
                    'tax_amount' => (float) $item->tax_amount,
                    'line_total' => (float) $item->line_total,
                    'expiry_date' => $item->expiry_date?->toDateString(),
                ]),
                'payments' => $purchase->payments->map(fn ($payment) => [
                    'id' => $payment->id,
                    'amount' => (float) $payment->amount,
                    'method' => $payment->paymentMethod?->name,
                    'reference' => $payment->reference,
                    'paid_at' => $payment->paid_at?->toIso8601String(),
                ]),
                'returns' => $purchase->returns->map(fn ($return) => [
                    'id' => $return->id,
                    'return_no' => $return->return_no,
                    'total_amount' => (float) $return->total_amount,
                    'returned_at' => $return->returned_at?->toIso8601String(),
                    'status' => $return->status,
                ]),
            ],
            'paymentMethods' => PaymentMethod::query()->active()->get(['id', 'name', 'is_cash']),
            'permissions' => [
                ...$this->permissions($request),
                'return' => $request->user()->hasPermission('purchases.return'),
            ],
        ]);
    }

    public function edit(Request $request, Purchase $purchase): Response
    {
        abort_unless($purchase->status === Purchase::STATUS_DRAFT, 403, 'Only draft purchases can be edited.');

        $purchase->load(['items.product:id,name,sku', 'items.unit:id,short_name,name']);

        return Inertia::render('Purchases/Form', [
            'purchase' => [
                'id' => $purchase->id,
                'invoice_no' => $purchase->invoice_no,
                'supplier_id' => $purchase->supplier_id,
                'purchase_date' => $purchase->purchase_date?->toDateString(),
                'notes' => $purchase->notes,
                'additional_charges' => (float) $purchase->additional_charges,
                'discount_amount' => (float) $purchase->discount_amount,
                'status' => $purchase->status,
                'items' => $purchase->items->map(fn ($item) => [
                    'id' => $item->id,
                    'product_id' => $item->product_id,
                    'product' => $item->product?->name,
                    'unit_id' => $item->unit_id,
                    'unit' => $item->unit?->short_name,
                    'quantity' => (float) $item->quantity,
                    'unit_cost' => (float) $item->unit_cost,
                    'conversion_factor' => (float) $item->conversion_factor,
                    'stock_quantity' => (float) $item->stock_quantity,
                    'discount_amount' => (float) $item->discount_amount,
                    'tax_rate' => (float) $item->tax_rate,
                    'expiry_date' => $item->expiry_date?->toDateString(),
                ]),
            ],
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'company_name']),
            'products' => $this->productOptions(),
            'units' => Unit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'short_name', 'conversion_factor']),
            'paymentMethods' => PaymentMethod::query()->active()->get(['id', 'name', 'is_cash']),
            'defaultTaxRate' => (float) app(\App\Services\SettingService::class)->get('tax.default_rate', 0),
        ]);
    }

    public function update(StorePurchaseRequest $request, Purchase $purchase, PurchaseService $purchases)
    {
        $purchases->update($purchase, $request->validated(), $request->user());

        return redirect()->route('purchases.show', $purchase)->with('success', 'Purchase updated.');
    }

    public function receive(Request $request, Purchase $purchase, PurchaseService $purchases)
    {
        $data = $request->validate([
            'payments' => ['nullable', 'array'],
            'payments.*.payment_method_id' => [
                'required_with:payments',
                'integer',
                \Illuminate\Validation\Rule::exists('payment_methods', 'id')->where('is_active', 1),
            ],
            'payments.*.amount' => ['required_with:payments', 'numeric', 'min:0'],
            'payments.*.reference' => ['nullable', 'string', 'max:120'],
        ]);

        $purchases->receive($purchase, $request->user(), $data['payments'] ?? []);

        return back()->with('success', 'Purchase received and stock updated.');
    }

    public function cancel(Request $request, Purchase $purchase, PurchaseService $purchases, AuditService $audit)
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $purchases->cancel($purchase, $request->user(), $data['reason'] ?? null);

        return back()->with('success', 'Purchase cancelled.');
    }

    public function payment(Request $request, Purchase $purchase, PurchaseService $purchases)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method_id' => [
                'nullable',
                'integer',
                \Illuminate\Validation\Rule::exists('payment_methods', 'id')->where('is_active', 1),
            ],
            'reference' => ['nullable', 'string', 'max:120'],
        ]);

        $purchases->addPayment($purchase, $data, $request->user());

        return back()->with('success', 'Supplier payment recorded.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function productOptions(): array
    {
        return Product::query()
            ->with('unit:id,short_name')
            ->where('is_active', true)
            ->orderBy('name')
            ->limit(1000)
            ->get(['id', 'name', 'sku', 'barcode', 'unit_id', 'cost_price', 'selling_price', 'tax_rate', 'stock_quantity'])
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'unit_id' => $product->unit_id,
                'unit' => $product->unit?->short_name,
                'cost_price' => (float) $product->cost_price,
                'selling_price' => (float) $product->selling_price,
                'tax_rate' => (float) $product->tax_rate,
                'stock_quantity' => (float) $product->stock_quantity,
            ])
            ->all();
    }

    /**
     * @return array<string, bool>
     */
    private function permissions(Request $request): array
    {
        $user = $request->user();

        return [
            'create' => $user->hasPermission('purchases.create'),
            'edit' => $user->hasPermission('purchases.edit'),
            'receive' => $user->hasPermission('purchases.receive'),
            'cancel' => $user->hasPermission('purchases.cancel'),
            'pay' => $user->hasPermission('purchases.pay'),
        ];
    }
}
