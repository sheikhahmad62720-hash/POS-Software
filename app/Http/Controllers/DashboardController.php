<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Services\ReportService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(ReportService $reports): Response
    {
        $user = request()->user();
        $isCashier = $user->role?->slug === 'cashier' && ! $user->hasPermission('sales.view');

        $today = Carbon::today();
        $activeShift = $user->shifts()->where('status', 'open')->latest('opened_at')->first();

        if ($isCashier) {
            return Inertia::render('Dashboard', [
                'mode' => 'cashier',
                'shift' => $activeShift,
                'today' => $this->cashierTodayStats($user->id, $today),
                'recentSales' => $this->recentSales(true),
                'notifications' => [],
            ]);
        }

        $canProfit = $user->hasPermission('reports.profit');
        $canSales = $user->hasPermission('sales.view');
        $canPurchases = $user->hasPermission('purchases.view');
        $canExpenses = $user->hasPermission('expenses.view');
        $canInventory = $user->hasPermission('inventory.view');
        $canProducts = $user->hasPermission('products.view');
        $canSuppliers = $user->hasPermission('suppliers.view');
        $canCustomers = $user->hasPermission('customers.view');

        $summary = $canSales
            ? $reports->salesSummary($today, $today)
            : null;

        $purchaseToday = $canPurchases
            ? round((float) Purchase::query()->where('status', Purchase::STATUS_RECEIVED)->whereDate('purchase_date', $today)->sum('total_amount'), 2)
            : null;

        $expiringDays = (int) app(\App\Services\SettingService::class)->get('inventory.expiry_alert_days', 30);

        return Inertia::render('Dashboard', [
            'mode' => 'admin',
            'shift' => $activeShift,
            'summary' => $summary ? [
                'sales' => $summary['gross_sales'],
                'net_sales' => $summary['net_sales'],
                'purchases' => $purchaseToday,
                'gross_profit' => $canProfit ? $summary['gross_profit'] : null,
                'expenses' => $canExpenses ? $summary['expenses'] : null,
                'net_profit' => $canProfit && $canExpenses ? $summary['net_profit'] : null,
                'transactions' => $summary['transactions'],
                'returns' => $summary['refunds'],
            ] : null,
            'counts' => [
                'products' => $canProducts ? Product::query()->count() : null,
                'active_products' => $canProducts ? Product::query()->where('is_active', true)->count() : null,
                'categories' => $canProducts ? Category::query()->where('is_active', true)->count() : null,
                'customers' => $canCustomers ? Customer::query()->count() : null,
                'suppliers' => $canSuppliers ? Supplier::query()->count() : null,
                'low_stock' => $canInventory ? Product::query()->active()->lowStock()->count() : null,
                'out_of_stock' => $canInventory ? Product::query()->active()->outOfStock()->count() : null,
                'expiring' => $canInventory ? Product::query()->active()->whereNotNull('expiry_date')->whereDate('expiry_date', '>=', $today)->whereDate('expiry_date', '<=', $today->copy()->addDays($expiringDays))->count() : null,
            ],
            'lowStockProducts' => $canInventory ? $this->lowStockProducts() : [],
            'expiringProducts' => $canInventory ? $this->expiringProducts($expiringDays) : [],
            'recentSales' => $canSales ? $this->recentSales(false) : [],
            'topProducts' => $canSales ? $reports->topProducts($today->copy()->subDays(29), $today, 6) : [],
            'chart' => $canSales ? $reports->dailySales($today->copy()->subDays(13), $today) : [],
            'paymentBreakdown' => $canSales ? $reports->paymentBreakdown($today->copy()->subDays(29), $today) : [],
        ]);
    }

    private function cashierTodayStats(int $userId, Carbon $date): array
    {
        $sales = Sale::query()
            ->where('cashier_id', $userId)
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereDate('sale_date', $date)
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total, COUNT(*) as transactions, COALESCE(SUM(due_amount), 0) as due')
            ->first();

        $refunds = SaleReturn::query()
            ->where('created_by', $userId)
            ->where('status', 'completed')
            ->whereDate('returned_at', $date)
            ->sum('refund_amount');

        return [
            'sales' => round((float) $sales->total, 2),
            'transactions' => (int) $sales->transactions,
            'returns' => round((float) $refunds, 2),
            'due' => round((float) $sales->due, 2),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function recentSales(bool $ownOnly): array
    {
        return Sale::query()
            ->with(['customer:id,name', 'cashier:id,name'])
            ->when($ownOnly, fn ($q) => $q->where('cashier_id', request()->user()->id))
            ->latest('sale_date')
            ->limit(8)
            ->get()
            ->map(fn (Sale $sale) => [
                'id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'customer' => $sale->customer?->name ?? 'Walk-in',
                'cashier' => $sale->cashier?->name,
                'total' => (float) $sale->total_amount,
                'payment_status' => $sale->payment_status,
                'status' => $sale->status,
                'sale_date' => $sale->sale_date->toIso8601String(),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function lowStockProducts(): array
    {
        return Product::query()
            ->with('unit:id,short_name')
            ->active()
            ->lowStock()
            ->orderBy('stock_quantity')
            ->limit(5)
            ->get()
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'sku' => $product->sku,
                'stock' => (float) $product->stock_quantity,
                'min_stock' => (float) $product->min_stock_level,
                'unit' => $product->unit?->short_name,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function expiringProducts(int $days): array
    {
        return Product::query()
            ->active()
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '>=', now()->toDateString())
            ->whereDate('expiry_date', '<=', now()->addDays($days)->toDateString())
            ->orderBy('expiry_date')
            ->limit(5)
            ->get()
            ->map(fn (Product $product) => [
                'id' => $product->id,
                'name' => $product->name,
                'stock' => (float) $product->stock_quantity,
                'expiry_date' => $product->expiry_date?->toDateString(),
            ])
            ->all();
    }
}
