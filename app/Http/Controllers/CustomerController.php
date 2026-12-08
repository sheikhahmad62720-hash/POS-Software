<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCustomerRequest;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Services\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $query = Customer::query()
            ->withSum(['sales as due_total' => fn ($q) => $q->where('status', Sale::STATUS_COMPLETED)], 'due_amount')
            ->withSum('payments as paid_total', 'amount')
            ->when($request->query('search'), function ($q, $search) {
                $q->where(function ($inner) use ($search) {
                    $inner->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false))
            ->when($request->query('status') === 'due', fn ($q) => $q->whereHas('sales', fn ($s) => $s->where('due_amount', '>', 0)));

        return Inertia::render('Customers/Index', [
            'customers' => $query->orderBy('name')->paginate(20)->withQueryString()->through(function (Customer $customer) {
                $outstanding = round(
                    (float) $customer->opening_balance
                    + (float) ($customer->due_total ?? 0)
                    - (float) ($customer->paid_total ?? 0),
                    2
                );

                return [
                    'id' => $customer->id,
                    'name' => $customer->name,
                    'phone' => $customer->phone,
                    'email' => $customer->email,
                    'opening_balance' => (float) $customer->opening_balance,
                    'credit_limit' => (float) $customer->credit_limit,
                    'outstanding' => $outstanding,
                    'available_credit' => round((float) $customer->credit_limit - $outstanding, 2),
                    'is_active' => $customer->is_active,
                ];
            }),
            'filters' => [
                'search' => $request->query('search', ''),
                'status' => $request->query('status', ''),
            ],
            'paymentMethods' => PaymentMethod::query()->active()->get(['id', 'name']),
            'permissions' => [
                'manage' => $request->user()->hasPermission('customers.manage'),
                'pay' => $request->user()->hasPermission('customers.payments'),
            ],
            'creditEnabled' => app(\App\Services\SettingService::class)->bool('pos.credit_enabled', false),
        ]);
    }

    public function show(Request $request, Customer $customer): Response
    {
        $customer->load([
            'sales' => fn ($q) => $q->latest('sale_date')->limit(25),
            'payments' => fn ($q) => $q->latest('paid_at')->limit(25),
            'returns' => fn ($q) => $q->latest('returned_at')->limit(15),
        ]);

        $stats = [
            'total_spent' => round((float) $customer->sales()->where('status', Sale::STATUS_COMPLETED)->sum('total_amount'), 2),
            'transactions' => $customer->sales()->where('status', Sale::STATUS_COMPLETED)->count(),
            'outstanding' => $customer->outstandingBalance(),
            'available_credit' => $customer->availableCredit(),
        ];

        return Inertia::render('Customers/Show', [
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'phone' => $customer->phone,
                'email' => $customer->email,
                'address' => $customer->address,
                'opening_balance' => (float) $customer->opening_balance,
                'credit_limit' => (float) $customer->credit_limit,
                'notes' => $customer->notes,
                'is_active' => $customer->is_active,
            ],
            'stats' => $stats,
            'sales' => $customer->sales->map(fn (Sale $sale) => [
                'id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'sale_date' => $sale->sale_date?->toIso8601String(),
                'total_amount' => (float) $sale->total_amount,
                'due_amount' => (float) $sale->due_amount,
                'payment_status' => $sale->payment_status,
                'status' => $sale->status,
            ]),
            'payments' => $customer->payments->map(fn (CustomerPayment $payment) => [
                'id' => $payment->id,
                'amount' => (float) $payment->amount,
                'reference' => $payment->reference,
                'notes' => $payment->notes,
                'paid_at' => $payment->paid_at?->toIso8601String(),
            ]),
            'returns' => $customer->returns->map(fn ($return) => [
                'id' => $return->id,
                'return_no' => $return->return_no,
                'refund_amount' => (float) $return->refund_amount,
                'returned_at' => $return->returned_at?->toIso8601String(),
            ]),
            'paymentMethods' => PaymentMethod::query()->active()->get(['id', 'name']),
            'canManage' => $request->user()->hasPermission('customers.manage'),
            'canPay' => $request->user()->hasPermission('customers.payments'),
        ]);
    }

    public function store(StoreCustomerRequest $request, AuditService $audit)
    {
        $customer = Customer::query()->create($request->validated());
        $audit->log('customer.created', 'customers', $customer, [], $customer->only(['name', 'phone']));

        return back()->with('success', 'Customer created.');
    }

    public function update(StoreCustomerRequest $request, Customer $customer, AuditService $audit)
    {
        $old = $customer->only(['name', 'phone', 'email', 'credit_limit', 'opening_balance', 'is_active']);
        $customer->update($request->validated());
        $audit->log('customer.updated', 'customers', $customer, $old, $request->validated());

        return back()->with('success', 'Customer updated.');
    }

    public function toggle(Customer $customer, AuditService $audit)
    {
        $customer->update(['is_active' => ! $customer->is_active]);
        $audit->log('customer.toggled', 'customers', $customer, [], ['is_active' => $customer->is_active]);

        return back()->with('success', 'Customer status updated.');
    }

    public function destroy(Customer $customer, AuditService $audit)
    {
        if ($customer->sales()->exists() || $customer->payments()->exists()) {
            return back()->with('error', 'This customer has transaction history and cannot be deleted. Mark them inactive instead.');
        }

        $audit->log('customer.deleted', 'customers', $customer, $customer->only(['name']));
        $customer->delete();

        return back()->with('success', 'Customer deleted.');
    }

    public function payment(Request $request, Customer $customer, AuditService $audit)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method_id' => ['nullable', 'integer', 'exists:payment_methods,id'],
            'sale_id' => ['nullable', 'integer', 'exists:sales,id'],
            'reference' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($customer, $data, $request, $audit) {
            $locked = Customer::query()->lockForUpdate()->findOrFail($customer->id);
            $outstanding = $locked->outstandingBalance();
            $amount = round((float) $data['amount'], 2);

            if ($amount > $outstanding + 0.01) {
                throw ValidationException::withMessages([
                    'amount' => "Payment cannot exceed the outstanding balance of {$outstanding}.",
                ]);
            }

            $payment = CustomerPayment::query()->create([
                'customer_id' => $locked->id,
                'sale_id' => $data['sale_id'] ?? null,
                'payment_method_id' => $data['payment_method_id'] ?? null,
                'amount' => $amount,
                'reference' => $data['reference'] ?? null,
                'notes' => $data['notes'] ?? null,
                'paid_at' => now(),
                'created_by' => $request->user()->id,
            ]);

            $audit->log('customer.payment', 'customers', $locked, [], [
                'amount' => $amount,
                'payment_id' => $payment->id,
            ]);
        });

        return back()->with('success', 'Customer payment recorded.');
    }
}
