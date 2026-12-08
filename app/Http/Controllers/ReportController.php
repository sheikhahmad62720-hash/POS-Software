<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use App\Models\User;
use App\Services\ReportService;
use App\Services\SettingService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request, ReportService $reports): Response
    {
        [$from, $to] = $this->period($request);
        $cashierId = $request->integer('cashier') ?: null;
        $canProfit = $request->user()->hasPermission('reports.profit');
        $canViewExpenses = $request->user()->hasPermission('expenses.view');

        $summary = $reports->salesSummary($from, $to, $cashierId);

        if (! $canProfit) {
            $summary['cogs'] = null;
            $summary['gross_profit'] = null;
            $summary['net_profit'] = null;
        }

        if (! $canViewExpenses) {
            $summary['expenses'] = null;
            $summary['net_profit'] = null;
        }

        return Inertia::render('Reports/Index', [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'filters' => [
                'cashier' => $cashierId,
            ],
            'summary' => $summary,
            'chart' => $reports->dailySales($from, $to, $cashierId),
            'topProducts' => $reports->topProducts($from, $to, 10, $cashierId),
            'byProduct' => $reports->salesByProduct($from, $to),
            'byCategory' => $reports->salesByCategory($from, $to),
            'byCashier' => $reports->salesByCashier($from, $to),
            'payments' => $reports->paymentBreakdown($from, $to, $cashierId),
            'purchases' => $reports->purchaseSummary($from, $to),
            'inventory' => $reports->inventoryValuation(),
            'expensesByCategory' => $canViewExpenses ? $this->expensesByCategory($from, $to) : [],
            'cashiers' => User::query()->whereHas('role')->orderBy('name')->get(['id', 'name']),
            'permissions' => [
                'profit' => $canProfit,
                'expenses' => $canViewExpenses,
                'export' => $request->user()->hasPermission('reports.export'),
            ],
        ]);
    }

    public function export(Request $request, ReportService $reports): StreamedResponse
    {
        [$from, $to] = $this->period($request);
        $type = $request->query('type', 'sales');

        if ($type === 'expenses' && ! $request->user()->hasPermission('expenses.view')) {
            abort(403);
        }

        $cashierId = $request->integer('cashier') ?: null;
        $canProfit = $request->user()->hasPermission('reports.profit');
        $filename = "shop365-{$type}-{$from->toDateString()}-{$to->toDateString()}.csv";

        return response()->streamDownload(function () use ($type, $reports, $from, $to, $cashierId, $canProfit) {
            $out = fopen('php://output', 'w');

            switch ($type) {
                case 'products':
                    fputcsv($out, ['Product', 'Category', 'Quantity', 'Discount', 'Revenue', 'COGS', 'Profit']);
                    foreach ($reports->salesByProduct($from, $to) as $row) {
                        fputcsv($out, [
                            $row['product'],
                            $row['category'],
                            $row['quantity'],
                            $row['discount'],
                            $row['revenue'],
                            $canProfit ? $row['cogs'] : '',
                            $canProfit ? $row['profit'] : '',
                        ]);
                    }
                    break;

                case 'payments':
                    fputcsv($out, ['Method', 'Type', 'Total', 'Transactions']);
                    foreach ($reports->paymentBreakdown($from, $to, $cashierId) as $row) {
                        fputcsv($out, [$row['name'], $row['type'], $row['total'], $row['transactions']]);
                    }
                    break;

                case 'purchases':
                    $summary = $reports->purchaseSummary($from, $to);
                    fputcsv($out, ['Metric', 'Value']);
                    foreach ($summary as $key => $value) {
                        fputcsv($out, [str_replace('_', ' ', $key), $value]);
                    }
                    break;

                case 'inventory':
                    fputcsv($out, ['Metric', 'Value']);
                    foreach ($reports->inventoryValuation() as $key => $value) {
                        fputcsv($out, [str_replace('_', ' ', $key), $value]);
                    }
                    break;

                case 'cashiers':
                    fputcsv($out, ['Cashier', 'Transactions', 'Total', 'Net']);
                    foreach ($reports->salesByCashier($from, $to) as $row) {
                        fputcsv($out, [$row['cashier'], $row['transactions'], $row['total'], $row['net']]);
                    }
                    break;

                case 'expenses':
                    fputcsv($out, ['Date', 'Category', 'Description', 'Amount', 'Method', 'Reference']);
                    Expense::query()
                        ->with(['category:id,name', 'paymentMethod:id,name'])
                        ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()])
                        ->orderBy('expense_date')
                        ->chunk(500, function ($expenses) use ($out) {
                            foreach ($expenses as $expense) {
                                fputcsv($out, [
                                    $expense->expense_date?->toDateString(),
                                    $expense->category?->name,
                                    $expense->description,
                                    $expense->amount,
                                    $expense->paymentMethod?->name,
                                    $expense->reference,
                                ]);
                            }
                        });
                    break;

                default:
                    fputcsv($out, ['Date', 'Gross Sales', 'Net Sales', 'Transactions']);
                    foreach ($reports->dailySales($from, $to, $cashierId) as $row) {
                        fputcsv($out, [$row['date'], $row['total'], $row['net'], $row['transactions']]);
                    }
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function period(Request $request): array
    {
        $from = $request->date('from')?->startOfDay() ?? now()->startOfMonth()->startOfDay();
        $to = $request->date('to')?->endOfDay() ?? now()->endOfDay();

        if ($from->gt($to)) {
            [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
        }

        return [$from, $to];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function expensesByCategory(Carbon $from, Carbon $to): array
    {
        return DB::table('expenses')
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->whereNull('expenses.deleted_at')
            ->whereBetween('expenses.expense_date', [$from->toDateString(), $to->toDateString()])
            ->groupBy('expense_categories.id', 'expense_categories.name')
            ->selectRaw('expense_categories.name as category, SUM(expenses.amount) as total, COUNT(*) as count')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($row) => [
                'category' => $row->category,
                'total' => round((float) $row->total, 2),
                'count' => (int) $row->count,
            ])
            ->all();
    }
}
