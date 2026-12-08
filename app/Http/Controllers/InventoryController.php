<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class InventoryController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canViewCost = $user->hasPermission('products.cost_view');
        $expiryDays = (int) app(\App\Services\SettingService::class)->get('inventory.expiry_alert_days', 30);

        $query = Product::query()
            ->with(['category:id,name', 'unit:id,short_name'])
            ->search($request->query('search'))
            ->when($request->query('category'), fn ($q, $category) => $q->where('category_id', $category))
            ->when($request->query('filter') === 'low', fn ($q) => $q->lowStock())
            ->when($request->query('filter') === 'out', fn ($q) => $q->outOfStock())
            ->when($request->query('filter') === 'expiring', fn ($q) => $q->whereNotNull('expiry_date')
                ->whereDate('expiry_date', '>=', now()->toDateString())
                ->whereDate('expiry_date', '<=', now()->addDays($expiryDays)->toDateString()));

        $stats = Product::query()
            ->selectRaw('COUNT(*) as products, COALESCE(SUM(stock_quantity), 0) as units, COALESCE(SUM(stock_quantity * cost_price), 0) as cost_value, COALESCE(SUM(stock_quantity * selling_price), 0) as retail_value')
            ->first();

        return Inertia::render('Inventory/Index', [
            'products' => $query->orderBy('name')->paginate(20)->withQueryString()->through(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'category' => $product->category?->name,
                'unit' => $product->unit?->short_name,
                'stock_quantity' => (float) $product->stock_quantity,
                'min_stock_level' => (float) $product->min_stock_level,
                'cost_price' => $canViewCost ? (float) $product->cost_price : null,
                'selling_price' => (float) $product->selling_price,
                'stock_value' => $canViewCost ? round((float) $product->stock_quantity * (float) $product->cost_price, 2) : null,
                'expiry_date' => $product->expiry_date?->toDateString(),
                'is_active' => $product->is_active,
            ]),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $request->query('search', ''),
                'category' => $request->query('category', ''),
                'filter' => $request->query('filter', ''),
            ],
            'stats' => [
                'products' => (int) $stats->products,
                'units' => round((float) $stats->units, 3),
                'cost_value' => $canViewCost ? round((float) $stats->cost_value, 2) : null,
                'retail_value' => $canViewCost ? round((float) $stats->retail_value, 2) : null,
                'low_stock' => Product::query()->active()->lowStock()->count(),
                'out_of_stock' => Product::query()->active()->outOfStock()->count(),
            ],
            'canAdjust' => $user->hasPermission('inventory.adjust'),
        ]);
    }

    public function movements(Request $request): Response
    {
        $query = InventoryMovement::query()
            ->with(['product:id,name,sku', 'user:id,name'])
            ->when($request->query('product'), fn ($q, $product) => $q->where('product_id', $product))
            ->when($request->query('type'), fn ($q, $type) => $q->where('type', $type))
            ->when($request->query('from'), fn ($q, $from) => $q->whereDate('occurred_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->whereDate('occurred_at', '<=', $to));

        return Inertia::render('Inventory/Movements', [
            'movements' => $query->latest('occurred_at')->paginate(30)->withQueryString()->through(fn (InventoryMovement $movement) => [
                'id' => $movement->id,
                'product' => $movement->product?->name ?? 'Deleted',
                'sku' => $movement->product?->sku,
                'type' => $movement->type,
                'quantity' => (float) $movement->quantity,
                'previous_stock' => (float) $movement->previous_stock,
                'new_stock' => (float) $movement->new_stock,
                'unit_cost' => (float) $movement->unit_cost,
                'user' => $movement->user?->name,
                'reason' => $movement->reason,
                'occurred_at' => $movement->occurred_at?->toIso8601String(),
            ]),
            'products' => Product::query()->orderBy('name')->limit(500)->get(['id', 'name', 'sku']),
            'types' => [
                InventoryMovement::TYPE_OPENING,
                InventoryMovement::TYPE_PURCHASE,
                InventoryMovement::TYPE_PURCHASE_RETURN,
                InventoryMovement::TYPE_SALE,
                InventoryMovement::TYPE_SALE_RETURN,
                InventoryMovement::TYPE_ADJUSTMENT,
                InventoryMovement::TYPE_DAMAGE,
                InventoryMovement::TYPE_WASTAGE,
            ],
            'filters' => [
                'product' => $request->query('product', ''),
                'type' => $request->query('type', ''),
                'from' => $request->query('from', ''),
                'to' => $request->query('to', ''),
            ],
        ]);
    }

    public function adjustForm(Request $request): Response
    {
        return Inertia::render('Inventory/Adjust', [
            'products' => Product::query()
                ->with(['unit:id,short_name'])
                ->active()
                ->orderBy('name')
                ->limit(500)
                ->get(['id', 'name', 'sku', 'barcode', 'stock_quantity', 'unit_id', 'cost_price']),
            'selectedProductId' => $request->integer('product') ?: null,
            'recent' => StockAdjustment::query()
                ->with(['product:id,name', 'user:id,name'])
                ->latest()
                ->limit(15)
                ->get()
                ->map(fn (StockAdjustment $adjustment) => [
                    'id' => $adjustment->id,
                    'product' => $adjustment->product?->name,
                    'type' => $adjustment->type,
                    'quantity' => (float) $adjustment->quantity,
                    'previous_stock' => (float) $adjustment->previous_stock,
                    'new_stock' => (float) $adjustment->new_stock,
                    'reason' => $adjustment->reason,
                    'user' => $adjustment->user?->name,
                    'created_at' => $adjustment->created_at?->toIso8601String(),
                ]),
        ]);
    }

    public function adjust(Request $request, StockService $stock)
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'type' => ['required', Rule::in([
                StockAdjustment::TYPE_INCREASE,
                StockAdjustment::TYPE_DECREASE,
                StockAdjustment::TYPE_DAMAGE,
                StockAdjustment::TYPE_WASTAGE,
            ])],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'reason' => ['required', 'string', 'max:300'],
        ]);

        $product = Product::query()->findOrFail($data['product_id']);
        $stock->adjust($product, $data['type'], (float) $data['quantity'], $data['reason'], $request->user()->id);

        return back()->with('success', 'Stock adjustment recorded.');
    }
}
