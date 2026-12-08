<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ReportService
{
    /**
     * Financial summary for a period. Tax collected on behalf of authorities is
     * excluded from revenue. COGS uses the weighted-average cost snapshot stored
     * on each sale line.
     *
     * @return array<string, float|int>
     */
    public function salesSummary(Carbon $from, Carbon $to, ?int $cashierId = null, ?int $customerId = null): array
    {
        $sales = Sale::query()
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereBetween('sale_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($cashierId, fn ($q) => $q->where('cashier_id', $cashierId))
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total, COALESCE(SUM(tax_amount), 0) as tax, COALESCE(SUM(item_discount + order_discount), 0) as discount, COUNT(*) as transactions')
            ->first();

        $salesCogs = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.sale_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($cashierId, fn ($q) => $q->where('sales.cashier_id', $cashierId))
            ->when($customerId, fn ($q) => $q->where('sales.customer_id', $customerId))
            ->sum(DB::raw('sale_items.cost_price * sale_items.quantity'));

        $returns = SaleReturn::query()
            ->where('status', 'completed')
            ->whereBetween('returned_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($cashierId, fn ($q) => $q->where('created_by', $cashierId))
            ->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->selectRaw('COALESCE(SUM(refund_amount), 0) as total, COALESCE(SUM(tax_amount), 0) as tax, COUNT(*) as transactions')
            ->first();

        $returnCogs = SaleReturnItem::query()
            ->join('sale_returns', 'sale_returns.id', '=', 'sale_return_items.sale_return_id')
            ->where('sale_returns.status', 'completed')
            ->whereBetween('sale_returns.returned_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($cashierId, fn ($q) => $q->where('sale_returns.created_by', $cashierId))
            ->when($customerId, fn ($q) => $q->where('sale_returns.customer_id', $customerId))
            ->sum(DB::raw('sale_return_items.cost_price * sale_return_items.restock_quantity'));

        $grossSales = round((float) $sales->total, 2);
        $tax = round((float) $sales->tax, 2);
        $refunds = round((float) $returns->total, 2);
        $refundTax = round((float) $returns->tax, 2);

        $netRevenue = round(($grossSales - $tax) - ($refunds - $refundTax), 2);
        $cogs = round((float) $salesCogs - (float) $returnCogs, 2);
        $expenses = $this->expenseTotal($from, $to);

        return [
            'gross_sales' => $grossSales,
            'net_sales' => $netRevenue,
            'tax' => round($tax - $refundTax, 2),
            'discounts' => round((float) $sales->discount, 2),
            'refunds' => $refunds,
            'cogs' => $cogs,
            'gross_profit' => round($netRevenue - $cogs, 2),
            'expenses' => $expenses,
            'net_profit' => round($netRevenue - $cogs - $expenses, 2),
            'transactions' => (int) $sales->transactions,
            'return_transactions' => (int) $returns->transactions,
        ];
    }

    public function expenseTotal(Carbon $from, Carbon $to): float
    {
        return round((float) Expense::query()
            ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
            ->sum('amount'), 2);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function paymentBreakdown(Carbon $from, Carbon $to, ?int $cashierId = null): array
    {
        return DB::table('sale_payments')
            ->join('sales', 'sales.id', '=', 'sale_payments.sale_id')
            ->join('payment_methods', 'payment_methods.id', '=', 'sale_payments.payment_method_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.sale_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($cashierId, fn ($q) => $q->where('sales.cashier_id', $cashierId))
            ->groupBy('payment_methods.id', 'payment_methods.name', 'payment_methods.type')
            ->selectRaw('payment_methods.name as name, payment_methods.type as type, SUM(sale_payments.amount) as total, COUNT(DISTINCT sales.id) as transactions')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'name' => $row->name,
                'type' => $row->type,
                'total' => round((float) $row->total, 2),
                'transactions' => (int) $row->transactions,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function dailySales(Carbon $from, Carbon $to, ?int $cashierId = null): array
    {
        $rows = Sale::query()
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereBetween('sale_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($cashierId, fn ($q) => $q->where('cashier_id', $cashierId))
            ->selectRaw('DATE(sale_date) as day, SUM(total_amount) as total, SUM(total_amount - tax_amount) as net, COUNT(*) as transactions')
            ->groupBy('day')
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $series = [];
        $cursor = $from->copy()->startOfDay();

        while ($cursor->lte($to)) {
            $key = $cursor->toDateString();
            $row = $rows->get($key);
            $series[] = [
                'date' => $key,
                'label' => $cursor->format('d M'),
                'total' => round((float) ($row->total ?? 0), 2),
                'net' => round((float) ($row->net ?? 0), 2),
                'transactions' => (int) ($row->transactions ?? 0),
            ];
            $cursor->addDay();
        }

        return $series;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function topProducts(Carbon $from, Carbon $to, int $limit = 8, ?int $cashierId = null): array
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.sale_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($cashierId, fn ($q) => $q->where('sales.cashier_id', $cashierId))
            ->groupBy('sale_items.product_id', 'sale_items.product_name')
            ->selectRaw('sale_items.product_id, sale_items.product_name, SUM(sale_items.quantity) as quantity, SUM(sale_items.net_amount) as revenue')
            ->orderByDesc('quantity')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'product_id' => $row->product_id,
                'name' => $row->product_name,
                'quantity' => round((float) $row->quantity, 3),
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function salesByProduct(Carbon $from, Carbon $to, ?int $categoryId = null): array
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.sale_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($categoryId, fn ($q) => $q->where('products.category_id', $categoryId))
            ->groupBy('sale_items.product_id', 'sale_items.product_name', 'categories.name')
            ->selectRaw('sale_items.product_id, sale_items.product_name, categories.name as category, SUM(sale_items.quantity) as quantity, SUM(sale_items.discount_amount) as discount, SUM(sale_items.net_amount) as revenue, SUM(sale_items.cost_price * sale_items.quantity) as cogs')
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => [
                'product_id' => $row->product_id,
                'product' => $row->product_name,
                'category' => $row->category ?? 'Uncategorised',
                'quantity' => round((float) $row->quantity, 3),
                'discount' => round((float) $row->discount, 2),
                'revenue' => round((float) $row->revenue, 2),
                'cogs' => round((float) $row->cogs, 2),
                'profit' => round((float) $row->revenue - (float) $row->cogs, 2),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function salesByCategory(Carbon $from, Carbon $to): array
    {
        return SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->leftJoin('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('categories', 'categories.id', '=', 'products.category_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.sale_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->groupBy('categories.id', 'categories.name')
            ->selectRaw("categories.name as category, SUM(sale_items.quantity) as quantity, SUM(sale_items.net_amount) as revenue")
            ->orderByDesc('revenue')
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category ?? 'Uncategorised',
                'quantity' => round((float) $row->quantity, 3),
                'revenue' => round((float) $row->revenue, 2),
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function salesByCashier(Carbon $from, Carbon $to): array
    {
        return Sale::query()
            ->join('users', 'users.id', '=', 'sales.cashier_id')
            ->where('sales.status', Sale::STATUS_COMPLETED)
            ->whereBetween('sales.sale_date', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->groupBy('users.id', 'users.name')
            ->selectRaw('users.name as cashier, COUNT(*) as transactions, SUM(sales.total_amount) as total, SUM(sales.total_amount - sales.tax_amount) as net')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'cashier' => $row->cashier,
                'transactions' => (int) $row->transactions,
                'total' => round((float) $row->total, 2),
                'net' => round((float) ($row->net ?? $row->total), 2),
            ])
            ->all();
    }

    /**
     * @return array<string, float|int>
     */
    public function inventoryValuation(): array
    {
        $row = Product::query()
            ->whereNull('deleted_at')
            ->selectRaw('COUNT(*) as products, COALESCE(SUM(stock_quantity), 0) as units, COALESCE(SUM(stock_quantity * cost_price), 0) as cost_value, COALESCE(SUM(stock_quantity * selling_price), 0) as retail_value')
            ->first();

        return [
            'products' => (int) $row->products,
            'units' => round((float) $row->units, 3),
            'cost_value' => round((float) $row->cost_value, 2),
            'retail_value' => round((float) $row->retail_value, 2),
        ];
    }

    /**
     * @return array<string, float|int>
     */
    public function purchaseSummary(Carbon $from, Carbon $to): array
    {
        $purchases = Purchase::query()
            ->where('status', Purchase::STATUS_RECEIVED)
            ->whereBetween('purchase_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total, COALESCE(SUM(paid_amount), 0) as paid, COALESCE(SUM(due_amount), 0) as due, COUNT(*) as orders')
            ->first();

        $returns = PurchaseReturn::query()
            ->where('status', PurchaseReturn::STATUS_COMPLETED)
            ->whereBetween('returned_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total, COUNT(*) as returns')
            ->first();

        return [
            'total' => round((float) $purchases->total, 2),
            'paid' => round((float) $purchases->paid, 2),
            'due' => round((float) $purchases->due, 2),
            'orders' => (int) $purchases->orders,
            'return_total' => round((float) $returns->total, 2),
            'return_count' => (int) $returns->returns,
        ];
    }
}
