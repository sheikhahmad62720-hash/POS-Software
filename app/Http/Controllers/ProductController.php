<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Category;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Unit;
use App\Services\AuditService;
use App\Services\StockService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canViewCost = $user->hasPermission('products.cost_view');

        $query = Product::query()
            ->with(['category:id,name', 'unit:id,name,short_name'])
            ->search($request->query('search'))
            ->when($request->query('category'), fn ($q, $category) => $q->where('category_id', $category))
            ->when($request->query('status') === 'low', fn ($q) => $q->lowStock())
            ->when($request->query('status') === 'out', fn ($q) => $q->outOfStock())
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->boolean('active_only'), fn ($q) => $q->where('is_active', true))
            ->when($request->query('sort'), function ($q, $sort) use ($canViewCost) {
                match ($sort) {
                    'name' => $q->orderBy('name'),
                    'price_low' => $q->orderBy('selling_price'),
                    'price_high' => $q->orderByDesc('selling_price'),
                    'stock_low' => $q->orderBy('stock_quantity'),
                    'stock_high' => $q->orderByDesc('stock_quantity'),
                    'newest' => $q->latest(),
                    default => $q->orderBy('name'),
                };
            }, fn ($q) => $q->orderBy('name'));

        $stats = Product::query()
            ->selectRaw('COUNT(*) as total, COALESCE(SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END), 0) as active')
            ->first();

        return Inertia::render('Catalogue/Products/Index', [
            'products' => $query->paginate(20)->withQueryString()->through(fn (Product $product) => $this->productPayload($product, $canViewCost)),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'filters' => [
                'search' => $request->query('search', ''),
                'category' => $request->query('category', ''),
                'status' => $request->query('status', ''),
                'sort' => $request->query('sort', 'name'),
            ],
            'stats' => [
                'total' => (int) $stats->total,
                'active' => (int) $stats->active,
                'low_stock' => Product::query()->active()->lowStock()->count(),
                'out_of_stock' => Product::query()->active()->outOfStock()->count(),
            ],
            'permissions' => [
                'create' => $user->hasPermission('products.create'),
                'edit' => $user->hasPermission('products.edit'),
                'delete' => $user->hasPermission('products.delete'),
                'import' => $user->hasPermission('products.import'),
                'cost' => $canViewCost,
            ],
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('Catalogue/Products/Form', [
            'product' => null,
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'units' => Unit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'short_name']),
            'canViewCost' => $request->user()->hasPermission('products.cost_view'),
            'defaultTaxRate' => (float) app(\App\Services\SettingService::class)->get('tax.default_rate', 0),
        ]);
    }

    public function store(StoreProductRequest $request, StockService $stock, AuditService $audit)
    {
        $data = $this->prepareData($request);
        $openingStock = round((float) ($data['stock_quantity'] ?? 0), 3);
        $data['stock_quantity'] = 0;
        $data['created_by'] = $request->user()->id;

        if (empty($data['sku'])) {
            $data['sku'] = 'SKU-'.strtoupper(Str::random(8));
        }

        $product = DB::transaction(function () use ($data, $openingStock, $stock, $request) {
            $product = Product::query()->create($data);

            if ($openingStock > 0) {
                $stock->apply($product, $openingStock, [
                    'type' => InventoryMovement::TYPE_OPENING,
                    'reference_type' => Product::class,
                    'reference_id' => $product->id,
                    'user_id' => $request->user()->id,
                    'unit_cost' => (float) $product->cost_price,
                    'reason' => 'Opening stock',
                ]);
            }

            return $product;
        });

        $audit->log('product.created', 'products', $product, [], $product->only(['name', 'sku', 'selling_price']));

        return redirect()->route('products.index')->with('success', 'Product created.');
    }

    public function show(Request $request, Product $product): Response
    {
        $canViewCost = $request->user()->hasPermission('products.cost_view');

        $product->load(['category:id,name', 'unit:id,name,short_name']);

        $movements = $product->movements()
            ->with('user:id,name')
            ->latest('occurred_at')
            ->limit(25)
            ->get()
            ->map(fn (InventoryMovement $movement) => [
                'id' => $movement->id,
                'type' => $movement->type,
                'quantity' => (float) $movement->quantity,
                'previous_stock' => (float) $movement->previous_stock,
                'new_stock' => (float) $movement->new_stock,
                'unit_cost' => (float) $movement->unit_cost,
                'user' => $movement->user?->name,
                'reason' => $movement->reason,
                'occurred_at' => $movement->occurred_at?->toIso8601String(),
            ]);

        return Inertia::render('Catalogue/Products/Show', [
            'product' => $this->productPayload($product, $canViewCost),
            'movements' => $movements,
            'canEdit' => $request->user()->hasPermission('products.edit'),
            'canAdjust' => $request->user()->hasPermission('inventory.adjust'),
        ]);
    }

    public function edit(Request $request, Product $product): Response
    {
        $product->load(['category:id,name', 'unit:id,name,short_name']);

        return Inertia::render('Catalogue/Products/Form', [
            'product' => [
                ...$this->productPayload($product, $request->user()->hasPermission('products.cost_view')),
                'description' => $product->description,
                'image_url' => $product->image_path ? Storage::disk('public')->url($product->image_path) : null,
                'cost_price' => (float) $product->cost_price,
                'track_expiry' => $product->track_expiry,
                'expiry_date' => $product->expiry_date?->toDateString(),
                'is_active' => $product->is_active,
            ],
            'categories' => Category::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'units' => Unit::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'short_name']),
            'canViewCost' => $request->user()->hasPermission('products.cost_view'),
            'defaultTaxRate' => (float) app(\App\Services\SettingService::class)->get('tax.default_rate', 0),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product, AuditService $audit)
    {
        $data = $this->prepareData($request);
        unset($data['stock_quantity']);

        $old = $product->only(['name', 'sku', 'barcode', 'selling_price', 'cost_price', 'category_id', 'unit_id', 'is_active']);

        if (! empty($data['remove_image']) && $product->image_path) {
            Storage::disk('public')->delete($product->image_path);
            $data['image_path'] = null;
        }

        unset($data['remove_image']);

        $product->update($data);
        $audit->log('product.updated', 'products', $product, $old, $data);

        return redirect()->route('products.show', $product)->with('success', 'Product updated.');
    }

    public function toggle(Product $product, AuditService $audit)
    {
        $product->update(['is_active' => ! $product->is_active]);
        $audit->log('product.toggled', 'products', $product, [], ['is_active' => $product->is_active]);

        return back()->with('success', 'Product status updated.');
    }

    public function destroy(Product $product, AuditService $audit)
    {
        if ((float) $product->stock_quantity > 0) {
            return back()->with('error', 'This product still has stock. Adjust the stock to zero before deleting it.');
        }

        $audit->log('product.deleted', 'products', $product, $product->only(['name', 'sku']));
        $product->delete();

        return redirect()->route('products.index')->with('success', 'Product deleted.');
    }

    public function export(): StreamedResponse
    {
        $filename = 'products-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['name', 'sku', 'barcode', 'category', 'unit', 'cost_price', 'selling_price', 'wholesale_price', 'tax_rate', 'stock_quantity', 'min_stock_level', 'is_active']);

            Product::query()->with(['category:id,name', 'unit:id,short_name'])->orderBy('name')->chunk(500, function ($products) use ($out) {
                foreach ($products as $product) {
                    fputcsv($out, [
                        $product->name,
                        $product->sku,
                        $product->barcode,
                        $product->category?->name,
                        $product->unit?->short_name,
                        $product->cost_price,
                        $product->selling_price,
                        $product->wholesale_price,
                        $product->tax_rate,
                        $product->stock_quantity,
                        $product->min_stock_level,
                        $product->is_active ? 1 : 0,
                    ]);
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function import(Request $request, AuditService $audit)
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');

        if ($handle === false) {
            return back()->with('error', 'The uploaded file could not be read.');
        }

        $header = fgetcsv($handle);
        $header = array_map(fn ($value) => Str::lower(trim((string) $value)), $header ?: []);
        $required = ['name', 'selling_price'];

        foreach ($required as $column) {
            if (! in_array($column, $header, true)) {
                fclose($handle);

                return back()->with('error', "The CSV is missing the required column: {$column}.");
            }
        }

        $categories = Category::query()->get()->keyBy(fn ($category) => Str::lower($category->name));
        $units = Unit::query()->get()->keyBy(fn ($unit) => Str::lower($unit->short_name));
        $created = 0;
        $updated = 0;
        $errors = [];
        $row = 1;

        while (($line = fgetcsv($handle)) !== false) {
            $row++;

            if (count(array_filter($line, fn ($value) => trim((string) $value) !== '')) === 0) {
                continue;
            }

            $record = array_combine($header, array_pad($line, count($header), null));

            if (! $record) {
                continue;
            }

            $name = trim((string) ($record['name'] ?? ''));
            $sellingPrice = $record['selling_price'] ?? null;

            if ($name === '' || ! is_numeric($sellingPrice)) {
                $errors[] = "Row {$row}: name and selling_price are required.";
                continue;
            }

            try {
                $category = $categories->get(Str::lower(trim((string) ($record['category'] ?? ''))));
                $unitKey = Str::lower(trim((string) ($record['unit'] ?? '')));
                $unit = $units->get($unitKey) ?? $units->first();
                $sku = trim((string) ($record['sku'] ?? ''));

                $product = $sku !== '' ? Product::query()->where('sku', $sku)->first() : null;

                $data = [
                    'name' => $name,
                    'sku' => $sku !== '' ? $sku : 'SKU-'.strtoupper(Str::random(8)),
                    'barcode' => trim((string) ($record['barcode'] ?? '')) ?: null,
                    'category_id' => $category?->id,
                    'unit_id' => $unit?->id,
                    'cost_price' => is_numeric($record['cost_price'] ?? null) ? (float) $record['cost_price'] : 0,
                    'selling_price' => (float) $sellingPrice,
                    'wholesale_price' => is_numeric($record['wholesale_price'] ?? null) ? (float) $record['wholesale_price'] : 0,
                    'tax_rate' => is_numeric($record['tax_rate'] ?? null) ? (float) $record['tax_rate'] : 0,
                    'min_stock_level' => is_numeric($record['min_stock_level'] ?? null) ? (float) $record['min_stock_level'] : 0,
                    'is_active' => ! isset($record['is_active']) || (int) $record['is_active'] === 1,
                ];

                if (! $unit) {
                    $errors[] = "Row {$row}: no unit found (create a unit first).";
                    continue;
                }

                if ($product) {
                    $product->update($data);
                    $updated++;
                } else {
                    $data['stock_quantity'] = 0;
                    $data['created_by'] = $request->user()->id;
                    Product::query()->create($data);
                    $created++;
                }
            } catch (\Throwable $e) {
                $errors[] = "Row {$row}: ".$e->getMessage();
            }
        }

        fclose($handle);

        $audit->log('products.imported', 'products', null, [], ['created' => $created, 'updated' => $updated]);

        $message = "Import finished: {$created} created, {$updated} updated.";
        $flash = $errors === [] ? 'success' : 'error';

        return back()
            ->with($flash, $errors === [] ? $message : $message.' First issue: '.$errors[0])
            ->with('import_errors', array_slice($errors, 0, 20));
    }

    public function barcodes(Request $request, Product $product)
    {
        $count = min(60, max(1, (int) $request->query('count', 12)));

        return response()->view('products.barcodes', [
            'product' => $product,
            'count' => $count,
            'business' => app(\App\Services\SettingService::class)->shared()['business'],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function prepareData(Request $request): array
    {
        $data = collect($request->validated())
            ->except(['image'])
            ->map(function ($value, $key) {
                if (in_array($key, ['track_expiry', 'is_active'], true)) {
                    return (bool) $value;
                }

                return $value;
            })
            ->all();

        if ($request->boolean('track_expiry') === false) {
            $data['expiry_date'] = null;
        }

        if ($request->hasFile('image')) {
            $data['image_path'] = $request->file('image')->store('products', 'public');
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    private function productPayload(Product $product, bool $canViewCost): array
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
            'cost_price' => $canViewCost ? (float) $product->cost_price : null,
            'selling_price' => (float) $product->selling_price,
            'wholesale_price' => (float) $product->wholesale_price,
            'tax_rate' => (float) $product->tax_rate,
            'stock_quantity' => (float) $product->stock_quantity,
            'min_stock_level' => (float) $product->min_stock_level,
            'is_active' => $product->is_active,
            'image_path' => $product->image_path ? Storage::disk('public')->url($product->image_path) : null,
            'track_expiry' => $product->track_expiry,
            'expiry_date' => $product->expiry_date?->toDateString(),
            'created_at' => $product->created_at?->toIso8601String(),
        ];
    }
}
