<?php

namespace App\Http\Controllers;

use App\Http\Requests\PosCheckoutRequest;
use App\Models\Category;
use App\Models\Customer;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Services\SaleService;
use App\Services\SettingService;
use App\Services\ShiftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PosController extends Controller
{
    public function __construct(
        private readonly ShiftService $shifts,
        private readonly SettingService $settings,
    ) {
    }

    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('Pos/Index', [
            'shift' => $this->shifts->activeShiftFor($user->id),
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'paymentMethods' => PaymentMethod::query()->active()->get(['id', 'name', 'code', 'type', 'is_cash', 'requires_reference']),
            'customers' => Customer::query()->where('is_active', true)->orderBy('name')->limit(300)->get(['id', 'name', 'phone', 'credit_limit']),
            'products' => $this->productQuery($request)->take(48)->get()->map(fn (Product $p) => $this->productPayload($p, $user)),
            'canDiscount' => $user->hasPermission('pos.discount'),
            'credit' => [
                'enabled' => $this->settings->bool('pos.credit_enabled', false) && $user->hasPermission('pos.credit_sales'),
                'maxDiscountPercent' => $this->settings->decimal('pos.max_discount_percent', 100),
            ],
            'tax' => [
                'enabled' => $this->settings->bool('tax.enabled', true),
                'inclusive' => $this->settings->bool('tax.inclusive', false),
            ],
        ]);
    }

    public function products(Request $request): JsonResponse
    {
        $products = $this->productQuery($request)->paginate(48)->withQueryString();

        return response()->json([
            'data' => $products->getCollection()->map(fn (Product $p) => $this->productPayload($p, $request->user())),
            'current_page' => $products->currentPage(),
            'last_page' => $products->lastPage(),
            'total' => $products->total(),
        ]);
    }

    public function lookup(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('barcode', ''));

        if ($term === '') {
            return response()->json(['product' => null]);
        }

        $product = Product::query()
            ->with(['unit:id,short_name,name', 'category:id,name'])
            ->where('is_active', true)
            ->notExpired()
            ->where(function ($q) use ($term) {
                $q->where('barcode', $term)->orWhere('sku', $term);
            })
            ->first();

        if (! $product) {
            $expired = Product::query()
                ->where('is_active', true)
                ->where(function ($q) use ($term) {
                    $q->where('barcode', $term)->orWhere('sku', $term);
                })
                ->first();

            if ($expired && $expired->isExpired()) {
                return response()->json([
                    'product' => null,
                    'message' => "{$expired->name} is expired ({$expired->expiry_date?->toDateString()}) and cannot be sold.",
                ]);
            }
        }

        return response()->json([
            'product' => $product ? $this->productPayload($product, $request->user()) : null,
        ]);
    }

    public function checkout(PosCheckoutRequest $request, SaleService $sales)
    {
        $sale = $sales->checkout($request->validated(), $request->user());

        return redirect()
            ->route('sales.show', $sale)
            ->with('success', "Sale {$sale->invoice_no} completed.")
            ->with('print_receipt', $sale->id);
    }

    private function productQuery(Request $request)
    {
        return Product::query()
            ->with(['unit:id,short_name,name', 'category:id,name'])
            ->active()
            ->notExpired()
            ->search($request->query('search'))
            ->when($request->query('category'), fn ($q, $category) => $q->where('category_id', $category))
            ->orderBy('name');
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(Product $product, $user): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'category' => $product->category?->name,
            'category_id' => $product->category_id,
            'unit' => $product->unit?->short_name,
            'unit_id' => $product->unit_id,
            'selling_price' => (float) $product->selling_price,
            'wholesale_price' => (float) $product->wholesale_price,
            'tax_rate' => (float) $product->tax_rate,
            'stock_quantity' => (float) $product->stock_quantity,
            'image_path' => $product->image_path ? asset('storage/'.$product->image_path) : null,
            'track_expiry' => $product->track_expiry,
            'expiry_date' => $product->expiry_date?->toDateString(),
            'cost_price' => $user && $user->hasPermission('products.cost_view') ? (float) $product->cost_price : null,
        ];
    }
}
