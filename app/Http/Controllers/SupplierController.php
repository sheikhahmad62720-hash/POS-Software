<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreSupplierRequest;
use App\Models\PaymentMethod;
use App\Models\Purchase;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Supplier::query()
            ->withSum(['purchases as received_total' => fn ($q) => $q->where('status', Purchase::STATUS_RECEIVED)], 'total_amount')
            ->withSum('payments as paid_total', 'amount')
            ->withSum(['returns as returned_total' => fn ($q) => $q->where('status', 'completed')], 'total_amount')
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('company_name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false));

        return Inertia::render('Suppliers/Index', [
            'suppliers' => $query->orderBy('name')->paginate(20)->withQueryString()->through(fn (Supplier $supplier) => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'company_name' => $supplier->company_name,
                'phone' => $supplier->phone,
                'email' => $supplier->email,
                'address' => $supplier->address,
                'notes' => $supplier->notes,
                'opening_balance' => (float) $supplier->opening_balance,
                'payable' => round(
                    (float) $supplier->opening_balance
                    + (float) ($supplier->received_total ?? 0)
                    - (float) ($supplier->paid_total ?? 0)
                    - (float) ($supplier->returned_total ?? 0),
                    2
                ),
                'is_active' => $supplier->is_active,
            ]),
            'filters' => [
                'search' => $request->query('search', ''),
                'status' => $request->query('status', ''),
            ],
            'paymentMethods' => PaymentMethod::query()->active()->get(['id', 'name']),
            'permissions' => [
                'manage' => $request->user()->hasPermission('suppliers.manage'),
                'pay' => $request->user()->hasPermission('purchases.pay'),
            ],
        ]);
    }

    public function show(Request $request, Supplier $supplier): Response
    {
        $supplier->load([
            'purchases' => fn ($q) => $q->latest('purchase_date')->limit(20),
            'payments' => fn ($q) => $q->latest('paid_at')->limit(20),
            'returns' => fn ($q) => $q->latest('returned_at')->limit(20),
        ]);

        return Inertia::render('Suppliers/Show', [
            'supplier' => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'company_name' => $supplier->company_name,
                'phone' => $supplier->phone,
                'email' => $supplier->email,
                'address' => $supplier->address,
                'opening_balance' => (float) $supplier->opening_balance,
                'notes' => $supplier->notes,
                'payable' => $supplier->payableBalance(),
                'is_active' => $supplier->is_active,
            ],
            'purchases' => $supplier->purchases->map(fn (Purchase $purchase) => [
                'id' => $purchase->id,
                'invoice_no' => $purchase->invoice_no,
                'purchase_date' => $purchase->purchase_date?->toDateString(),
                'status' => $purchase->status,
                'total_amount' => (float) $purchase->total_amount,
                'due_amount' => (float) $purchase->due_amount,
                'payment_status' => $purchase->payment_status,
            ]),
            'payments' => $supplier->payments->map(fn (PurchasePayment $payment) => [
                'id' => $payment->id,
                'amount' => (float) $payment->amount,
                'reference' => $payment->reference,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ]),
            'returns' => $supplier->returns->map(fn ($return) => [
                'id' => $return->id,
                'return_no' => $return->return_no,
                'total_amount' => (float) $return->total_amount,
                'returned_at' => $return->returned_at?->toIso8601String(),
            ]),
            'paymentMethods' => PaymentMethod::query()->active()->get(['id', 'name']),
            'canManage' => $request->user()->hasPermission('suppliers.manage'),
            'canPay' => $request->user()->hasPermission('purchases.pay'),
        ]);
    }

    public function store(StoreSupplierRequest $request, AuditService $audit)
    {
        $supplier = Supplier::query()->create($request->validated());
        $audit->log('supplier.created', 'suppliers', $supplier, [], $supplier->only(['name', 'phone']));

        return back()->with('success', 'Supplier created.');
    }

    public function update(StoreSupplierRequest $request, Supplier $supplier, AuditService $audit)
    {
        $old = $supplier->only(['name', 'company_name', 'phone', 'email', 'opening_balance', 'is_active']);
        $supplier->update($request->validated());
        $audit->log('supplier.updated', 'suppliers', $supplier, $old, $request->validated());

        return back()->with('success', 'Supplier updated.');
    }

    public function toggle(Supplier $supplier, AuditService $audit)
    {
        $supplier->update(['is_active' => ! $supplier->is_active]);
        $audit->log('supplier.toggled', 'suppliers', $supplier, [], ['is_active' => $supplier->is_active]);

        return back()->with('success', 'Supplier status updated.');
    }

    public function destroy(Supplier $supplier, AuditService $audit)
    {
        if ($supplier->purchases()->exists() || $supplier->payments()->exists()) {
            return back()->with('error', 'This supplier has purchase history and cannot be deleted. Mark it inactive instead.');
        }

        $audit->log('supplier.deleted', 'suppliers', $supplier, $supplier->only(['name']));
        $supplier->delete();

        return back()->with('success', 'Supplier deleted.');
    }

    public function payment(Request $request, Supplier $supplier, AuditService $audit)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method_id' => [
                'nullable',
                'integer',
                \Illuminate\Validation\Rule::exists('payment_methods', 'id')->where('is_active', 1),
            ],
            'reference' => ['nullable', 'string', 'max:120'],
            'purchase_id' => ['nullable', 'integer', 'exists:purchases,id'],
        ]);

        DB::transaction(function () use ($supplier, $data, $request, $audit) {
            $locked = Supplier::query()->lockForUpdate()->findOrFail($supplier->id);
            $balance = $locked->payableBalance();
            $amount = round((float) $data['amount'], 2);

            if ($amount > $balance + 0.01) {
                throw ValidationException::withMessages([
                    'amount' => "Payment cannot exceed the outstanding payable balance of {$balance}.",
                ]);
            }

            $payment = PurchasePayment::query()->create([
                'purchase_id' => $data['purchase_id'] ?? null,
                'supplier_id' => $locked->id,
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'amount' => $amount,
                'reference' => $data['reference'] ?? null,
                'paid_at' => now(),
                'created_by' => $request->user()->id,
            ]);

            $audit->log('supplier.payment', 'suppliers', $locked, [], [
                'amount' => $amount,
                'payment_id' => $payment->id,
            ]);
        });

        return back()->with('success', 'Supplier payment recorded.');
    }
}
