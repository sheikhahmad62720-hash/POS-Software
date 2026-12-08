<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreExpenseRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function index(Request $request): Response
    {
        $from = $request->date('from')?->startOfDay() ?? now()->startOfMonth()->startOfDay();
        $to = $request->date('to')?->endOfDay() ?? now()->endOfDay();

        $query = Expense::query()
            ->with(['category:id,name', 'paymentMethod:id,name', 'creator:id,name'])
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('description', 'like', "%{$search}%")
                        ->orWhere('reference', 'like', "%{$search}%");
                });
            })
            ->when($request->query('category'), fn ($q, $category) => $q->where('expense_category_id', $category))
            ->whereBetween('expense_date', [$from->toDateString(), $to->toDateString()]);

        $summary = (clone $query)->selectRaw('COALESCE(SUM(amount), 0) as total, COUNT(*) as count')->first();

        return Inertia::render('Expenses/Index', [
            'expenses' => $query->latest('expense_date')->latest('id')->paginate(20)->withQueryString()->through(fn (Expense $expense) => [
                'id' => $expense->id,
                'category_id' => $expense->expense_category_id,
                'category' => $expense->category?->name,
                'amount' => (float) $expense->amount,
                'expense_date' => $expense->expense_date?->toDateString(),
                'description' => $expense->description,
                'method' => $expense->paymentMethod?->name,
                'reference' => $expense->reference,
                'creator' => $expense->creator?->name,
                'created_at' => $expense->created_at?->toIso8601String(),
            ]),
            'categories' => ExpenseCategory::query()->orderBy('name')->get(['id', 'name', 'is_active']),
            'paymentMethods' => PaymentMethod::query()->active()->get(['id', 'name']),
            'filters' => [
                'search' => $request->query('search', ''),
                'category' => $request->query('category', ''),
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
            ],
            'summary' => [
                'total' => round((float) $summary->total, 2),
                'count' => (int) $summary->count,
            ],
            'permissions' => [
                'manage' => $request->user()->hasPermission('expenses.manage'),
                'delete' => $request->user()->hasPermission('expenses.delete'),
            ],
        ]);
    }

    public function store(StoreExpenseRequest $request, AuditService $audit)
    {
        $expense = Expense::query()->create([
            ...$request->validated(),
            'created_by' => $request->user()->id,
        ]);

        $audit->log('expense.created', 'expenses', $expense, [], $expense->only(['amount', 'description', 'expense_date']));

        return back()->with('success', 'Expense recorded.');
    }

    public function update(StoreExpenseRequest $request, Expense $expense, AuditService $audit)
    {
        $old = $expense->only(['expense_category_id', 'amount', 'expense_date', 'description', 'payment_method_id', 'reference']);
        $expense->update($request->validated());
        $audit->log('expense.updated', 'expenses', $expense, $old, $request->validated());

        return back()->with('success', 'Expense updated.');
    }

    public function destroy(Expense $expense, AuditService $audit)
    {
        $audit->log('expense.deleted', 'expenses', $expense, $expense->only(['amount', 'description']));
        $expense->delete();

        return back()->with('success', 'Expense deleted.');
    }

    public function storeCategory(Request $request, AuditService $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);

        $category = ExpenseCategory::query()->create($data);
        $audit->log('expense_category.created', 'expenses', $category, [], $data);

        return back()->with('success', 'Expense category created.');
    }

    public function updateCategory(Request $request, ExpenseCategory $expenseCategory, AuditService $audit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('expense_categories', 'name')->ignore($expenseCategory->id)],
            'description' => ['nullable', 'string', 'max:500'],
            'is_active' => ['boolean'],
        ]);

        $old = $expenseCategory->only(['name', 'description', 'is_active']);
        $expenseCategory->update($data);
        $audit->log('expense_category.updated', 'expenses', $expenseCategory, $old, $data);

        return back()->with('success', 'Expense category updated.');
    }
}
