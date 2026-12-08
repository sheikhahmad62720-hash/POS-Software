<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchasePayment;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly SequenceService $sequences,
        private readonly StockService $stock,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * Create a draft or directly received purchase with optional payments.
     *
     * @param  array{
     *     supplier_id: int,
     *     purchase_date?: string|null,
     *     notes?: string|null,
     *     additional_charges?: float|int|string,
     *     discount_amount?: float|int|string,
     *     status?: string,
     *     items: array<int, array{
     *         product_id: int, unit_id: int, quantity: float|int|string,
     *         unit_cost: float|int|string, discount_amount?: float|int|string,
     *         tax_rate?: float|int|string, conversion_factor?: float|int|string,
     *         stock_quantity?: float|int|string, expiry_date?: string|null
     *     }>,
     *     payments?: array<int, array{payment_method_id: int, amount: float|int|string, reference?: string|null}>
     * }  $data
     */
    public function create(array $data, User $user): Purchase
    {
        if (empty($data['items'])) {
            throw ValidationException::withMessages(['items' => 'Add at least one purchase item.']);
        }

        $status = $data['status'] ?? Purchase::STATUS_DRAFT;

        if (! in_array($status, [Purchase::STATUS_DRAFT, Purchase::STATUS_RECEIVED], true)) {
            throw ValidationException::withMessages(['status' => 'Invalid purchase status.']);
        }

        return DB::transaction(function () use ($data, $user, $status) {
            Supplier::query()->lockForUpdate()->findOrFail($data['supplier_id']);

            $prepared = $this->prepareItems($data['items']);
            $totals = $this->calculateTotals($prepared, $data);

            $paymentInput = $data['payments'] ?? [];
            $normalizedPayments = $this->normalizePayments($paymentInput, $totals['total']);
            $payments = [
                'paid' => $normalizedPayments['paid'],
                'due' => round(max(0, $totals['total'] - $normalizedPayments['paid']), 2),
                'status' => $this->paymentStatus($totals['total'], $normalizedPayments['paid']),
            ];

            $invoiceNo = $this->sequences->next(
                'purchase',
                $this->settings->get('purchase.invoice_prefix', 'PUR-'),
                6
            );

            /** @var Purchase $purchase */
            $purchase = Purchase::query()->create([
                'invoice_no' => $invoiceNo,
                'supplier_id' => $data['supplier_id'],
                'created_by' => $user->id,
                'received_by' => null,
                'status' => Purchase::STATUS_DRAFT,
                'purchase_date' => $data['purchase_date'] ?? now()->toDateString(),
                'subtotal' => $totals['subtotal'],
                'discount_amount' => $totals['discount'],
                'tax_amount' => $totals['tax'],
                'additional_charges' => $totals['additional'],
                'total_amount' => $totals['total'],
                'paid_amount' => $payments['paid'],
                'due_amount' => $payments['due'],
                'payment_status' => $payments['status'],
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($prepared as $line) {
                PurchaseItem::query()->create([
                    'purchase_id' => $purchase->id,
                    'product_id' => $line['product']->id,
                    'unit_id' => $line['unit_id'],
                    'quantity' => $line['quantity'],
                    'conversion_factor' => $line['conversion_factor'],
                    'stock_quantity' => $line['stock_quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'tax_rate' => $line['tax_rate'],
                    'discount_amount' => $line['discount_amount'],
                    'tax_amount' => $line['tax_amount'],
                    'line_total' => $line['line_total'],
                    'expiry_date' => $line['expiry_date'],
                ]);
            }

            if ($status === Purchase::STATUS_RECEIVED) {
                $this->receive($purchase, $user, $paymentInput);
            } else {
                $this->recordPayments($purchase, $normalizedPayments['rows'], $user);
            }

            $this->audit->log('purchase.created', 'purchases', $purchase, [], [
                'invoice_no' => $purchase->invoice_no,
                'total_amount' => (float) $purchase->total_amount,
                'status' => $status,
            ]);

            return $purchase->fresh(['items.product', 'payments', 'supplier']);
        });
    }

    /**
     * Replace the items of a draft purchase.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Purchase $purchase, array $data, User $user): Purchase
    {
        return DB::transaction(function () use ($purchase, $data, $user) {
            /** @var Purchase $locked */
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status !== Purchase::STATUS_DRAFT) {
                throw ValidationException::withMessages(['purchase' => 'Only draft purchases can be edited.']);
            }

            if (empty($data['items'])) {
                throw ValidationException::withMessages(['items' => 'Add at least one purchase item.']);
            }

            $prepared = $this->prepareItems($data['items']);
            $totals = $this->calculateTotals($prepared, $data);

            $existingPaid = (float) $locked->payments()->sum('amount');

            if ($existingPaid > $totals['total'] + 0.01) {
                throw ValidationException::withMessages([
                    'items' => 'The new total is lower than payments already recorded against this purchase.',
                ]);
            }

            $locked->items()->delete();

            foreach ($prepared as $line) {
                PurchaseItem::query()->create([
                    'purchase_id' => $locked->id,
                    'product_id' => $line['product']->id,
                    'unit_id' => $line['unit_id'],
                    'quantity' => $line['quantity'],
                    'conversion_factor' => $line['conversion_factor'],
                    'stock_quantity' => $line['stock_quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'tax_rate' => $line['tax_rate'],
                    'discount_amount' => $line['discount_amount'],
                    'tax_amount' => $line['tax_amount'],
                    'line_total' => $line['line_total'],
                    'expiry_date' => $line['expiry_date'],
                ]);
            }

            $locked->fill([
                'supplier_id' => $data['supplier_id'] ?? $locked->supplier_id,
                'purchase_date' => $data['purchase_date'] ?? $locked->purchase_date,
                'subtotal' => $totals['subtotal'],
                'discount_amount' => $totals['discount'],
                'tax_amount' => $totals['tax'],
                'additional_charges' => $totals['additional'],
                'total_amount' => $totals['total'],
                'notes' => $data['notes'] ?? $locked->notes,
            ]);

            $locked->paid_amount = round($existingPaid, 2);
            $locked->due_amount = round(max(0, $totals['total'] - $existingPaid), 2);
            $locked->payment_status = $this->paymentStatus($totals['total'], $existingPaid);
            $locked->save();

            $this->audit->log('purchase.updated', 'purchases', $locked, [], [
                'invoice_no' => $locked->invoice_no,
                'total_amount' => (float) $locked->total_amount,
            ]);

            return $locked->fresh(['items.product', 'payments', 'supplier']);
        });
    }

    /**
     * Receive a draft purchase, moving stock and updating weighted-average cost.
     *
     * @param  array<int, array{payment_method_id: int, amount: float|int|string, reference?: string|null}>  $payments
     */
    public function receive(Purchase $purchase, User $user, array $payments = []): Purchase
    {
        return DB::transaction(function () use ($purchase, $user, $payments) {
            /** @var Purchase $locked */
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status === Purchase::STATUS_RECEIVED) {
                throw ValidationException::withMessages(['purchase' => 'This purchase has already been received.']);
            }

            if ($locked->status !== Purchase::STATUS_DRAFT) {
                throw ValidationException::withMessages(['purchase' => 'Only draft purchases can be received.']);
            }

            if ($locked->items()->count() === 0) {
                throw ValidationException::withMessages(['items' => 'This purchase has no items to receive.']);
            }

            $existingPaid = round((float) $locked->payments()->sum('amount'), 2);
            $remainingDue = round(max(0, (float) $locked->total_amount - $existingPaid), 2);
            $normalizedPayments = $this->normalizePayments($payments, $remainingDue);

            if (! empty($normalizedPayments['rows'])) {
                $this->recordPayments($locked, $normalizedPayments['rows'], $user);
            }

            $paid = round($existingPaid + $normalizedPayments['paid'], 2);
            $locked->paid_amount = $paid;
            $locked->due_amount = round(max(0, (float) $locked->total_amount - $paid), 2);
            $locked->payment_status = $this->paymentStatus((float) $locked->total_amount, $paid);
            $locked->save();

            $supplier = Supplier::query()->lockForUpdate()->findOrFail($locked->supplier_id);

            foreach ($locked->items()->with('product')->orderBy('product_id')->get() as $item) {
                /** @var Product|null $product */
                $product = Product::query()->lockForUpdate()->find($item->product_id);

                if (! $product) {
                    throw ValidationException::withMessages([
                        'items' => "Product for purchase line #{$item->id} no longer exists.",
                    ]);
                }

                /** @var Product $product */
                $stockQuantity = (float) $item->stock_quantity;

                if ($stockQuantity <= 0) {
                    throw ValidationException::withMessages([
                        'items' => "Purchase line for {$product->name} has no stock quantity.",
                    ]);
                }

                // Cost per base stock unit, excluding input tax.
                $net = round((float) $item->quantity * (float) $item->unit_cost - (float) $item->discount_amount, 2);
                $unitCost = round($net / $stockQuantity, 4);

                $this->stock->apply($product, $stockQuantity, [
                    'type' => InventoryMovement::TYPE_PURCHASE,
                    'reference_type' => Purchase::class,
                    'reference_id' => $locked->id,
                    'user_id' => $user->id,
                    'unit_cost' => $unitCost,
                    'reason' => "Purchase {$locked->invoice_no}",
                ]);

                $this->stock->updateWeightedAverageCost($product, $stockQuantity, $unitCost);

                if ($item->expiry_date && $product->track_expiry) {
                    $current = $product->expiry_date;

                    if (! $current || $item->expiry_date->lt($current)) {
                        $product->expiry_date = $item->expiry_date;
                        $product->save();
                    }
                }
            }

            $locked->update([
                'status' => Purchase::STATUS_RECEIVED,
                'received_by' => $user->id,
                'received_at' => now(),
            ]);

            $this->audit->log('purchase.received', 'purchases', $locked, [
                'status' => Purchase::STATUS_DRAFT,
            ], [
                'status' => Purchase::STATUS_RECEIVED,
                'supplier' => $supplier->name,
            ]);

            return $locked->fresh(['items.product', 'payments', 'supplier']);
        });
    }

    /**
     * Cancel a purchase. Received purchases may only be cancelled when fully
     * unpaid and enough stock remains, otherwise a purchase return is required.
     */
    public function cancel(Purchase $purchase, User $user, ?string $reason = null): Purchase
    {
        return DB::transaction(function () use ($purchase, $user, $reason) {
            /** @var Purchase $locked */
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status === Purchase::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['purchase' => 'This purchase is already cancelled.']);
            }

            if ($locked->status === Purchase::STATUS_RECEIVED) {
                if ((float) $locked->paid_amount > 0 || $locked->payments()->exists()) {
                    throw ValidationException::withMessages([
                        'purchase' => 'Received purchases with payments cannot be cancelled. Use a purchase return instead.',
                    ]);
                }

                if ($locked->returns()->where('status', 'completed')->exists()) {
                    throw ValidationException::withMessages([
                        'purchase' => 'This purchase already has returns and cannot be cancelled.',
                    ]);
                }

                foreach ($locked->items()->with('product')->orderBy('product_id')->get() as $item) {
                    /** @var Product|null $product */
                    $product = Product::query()->lockForUpdate()->find($item->product_id);

                    if (! $product) {
                        continue;
                    }

                    if ((float) $product->stock_quantity < (float) $item->stock_quantity) {
                        throw ValidationException::withMessages([
                            'purchase' => "Insufficient stock of {$product->name} to reverse this purchase. Use a purchase return instead.",
                        ]);
                    }
                }

                foreach ($locked->items()->with('product')->orderBy('product_id')->get() as $item) {
                    /** @var Product|null $product */
                    $product = Product::query()->lockForUpdate()->find($item->product_id);

                    if (! $product) {
                        continue;
                    }

                    $this->stock->apply($product, -(float) $item->stock_quantity, [
                        'type' => InventoryMovement::TYPE_PURCHASE_RETURN,
                        'reference_type' => Purchase::class,
                        'reference_id' => $locked->id,
                        'user_id' => $user->id,
                        'unit_cost' => (float) $product->cost_price,
                        'reason' => $reason ?: 'Purchase cancelled',
                    ]);
                }
            }

            $locked->update([
                'status' => Purchase::STATUS_CANCELLED,
                'notes' => trim(($locked->notes ? $locked->notes.' | ' : '').'Cancelled: '.($reason ?: 'No reason provided')),
            ]);

            $this->audit->log('purchase.cancelled', 'purchases', $locked, [], [
                'reason' => $reason,
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Record a supplier payment against a purchase (or as an on-account payment).
     *
     * @param  array{payment_method_id?: int|null, amount: float|int|string, reference?: string|null, paid_at?: string|null}  $data
     */
    public function addPayment(Purchase $purchase, array $data, User $user): PurchasePayment
    {
        return DB::transaction(function () use ($purchase, $data, $user) {
            /** @var Purchase $locked */
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status === Purchase::STATUS_CANCELLED) {
                throw ValidationException::withMessages(['amount' => 'Cannot pay a cancelled purchase.']);
            }

            $amount = round((float) ($data['amount'] ?? 0), 2);

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
            }

            $due = round((float) $locked->total_amount - (float) $locked->paid_amount, 2);

            if ($amount > $due + 0.01) {
                throw ValidationException::withMessages([
                    'amount' => "Payment cannot exceed the outstanding balance of {$due}.",
                ]);
            }

            $methodId = $data['payment_method_id'] ?? null;
            $method = null;

            if (! empty($methodId)) {
                $method = \App\Models\PaymentMethod::query()
                    ->where('id', (int) $methodId)
                    ->where('is_active', true)
                    ->first();

                if (! $method) {
                    throw ValidationException::withMessages([
                        'payment_method_id' => 'Selected payment method is invalid or inactive.',
                    ]);
                }
            }

            $payment = PurchasePayment::query()->create([
                'purchase_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'payment_method_id' => $method?->id,
                'amount' => $amount,
                'reference' => $data['reference'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
                'created_by' => $user->id,
            ]);

            $paid = round((float) $locked->paid_amount + $amount, 2);
            $locked->update([
                'paid_amount' => $paid,
                'due_amount' => round(max(0, (float) $locked->total_amount - $paid), 2),
                'payment_status' => $this->paymentStatus((float) $locked->total_amount, $paid),
            ]);

            $this->audit->log('purchase.payment', 'purchases', $locked, [], [
                'amount' => $amount,
                'paid_amount' => $paid,
            ]);

            return $payment;
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function prepareItems(array $items): array
    {
        $productIds = collect($items)->pluck('product_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');
        $prepared = [];

        foreach ($items as $index => $line) {
            $productId = (int) ($line['product_id'] ?? 0);
            /** @var Product|null $product */
            $product = $products->get($productId);

            if (! $product) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => 'Selected product was not found.',
                ]);
            }

            $quantity = round((float) ($line['quantity'] ?? 0), 3);
            $unitCost = round((float) ($line['unit_cost'] ?? 0), 2);
            $conversion = round((float) ($line['conversion_factor'] ?? 1), 4);
            $rate = round((float) ($line['tax_rate'] ?? 0), 2);
            $discount = round((float) ($line['discount_amount'] ?? 0), 2);

            if ($quantity <= 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => 'Quantity must be greater than zero.',
                ]);
            }

            if ($unitCost < 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.unit_cost" => 'Unit cost cannot be negative.',
                ]);
            }

            if ($conversion <= 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.conversion_factor" => 'Conversion factor must be greater than zero.',
                ]);
            }

            if ($rate < 0 || $rate > 100) {
                throw ValidationException::withMessages([
                    "items.{$index}.tax_rate" => 'Tax rate must be between 0 and 100.',
                ]);
            }

            $gross = round($quantity * $unitCost, 2);

            if ($discount < 0 || $discount > $gross) {
                throw ValidationException::withMessages([
                    "items.{$index}.discount_amount" => 'Line discount must be between zero and the line amount.',
                ]);
            }

            $stockQuantity = isset($line['stock_quantity'])
                ? round((float) $line['stock_quantity'], 3)
                : round($quantity * $conversion, 3);

            if ($stockQuantity <= 0) {
                throw ValidationException::withMessages([
                    "items.{$index}.stock_quantity" => 'Stock quantity must be greater than zero.',
                ]);
            }

            $net = round($gross - $discount, 2);
            $tax = round($net * $rate / 100, 2);

            $prepared[] = [
                'product' => $product,
                'unit_id' => (int) ($line['unit_id'] ?? $product->unit_id),
                'quantity' => $quantity,
                'conversion_factor' => $conversion,
                'stock_quantity' => $stockQuantity,
                'unit_cost' => $unitCost,
                'discount_amount' => $discount,
                'tax_rate' => $rate,
                'tax_amount' => $tax,
                'line_total' => round($net + $tax, 2),
                'expiry_date' => $line['expiry_date'] ?? null,
            ];
        }

        return $prepared;
    }

    /**
     * @param  array<int, array<string, mixed>>  $prepared
     * @param  array<string, mixed>  $data
     * @return array{subtotal: float, discount: float, tax: float, additional: float, total: float}
     */
    private function calculateTotals(array $prepared, array $data): array
    {
        $subtotal = round(array_sum(array_map(
            fn ($line) => round($line['quantity'] * $line['unit_cost'] - $line['discount_amount'], 2),
            $prepared
        )), 2);
        $itemDiscount = round(array_sum(array_column($prepared, 'discount_amount')), 2);
        $tax = round(array_sum(array_column($prepared, 'tax_amount')), 2);
        $orderDiscount = round((float) ($data['discount_amount'] ?? 0), 2);
        $additional = round((float) ($data['additional_charges'] ?? 0), 2);

        if ($orderDiscount < 0) {
            throw ValidationException::withMessages(['discount_amount' => 'Discount cannot be negative.']);
        }

        if ($additional < 0) {
            throw ValidationException::withMessages(['additional_charges' => 'Additional charges cannot be negative.']);
        }

        $goodsTotal = round($subtotal + $tax, 2);

        if ($orderDiscount > $goodsTotal) {
            throw ValidationException::withMessages(['discount_amount' => 'Discount cannot exceed the purchase value.']);
        }

        $total = round($goodsTotal - $orderDiscount + $additional, 2);

        return [
            'subtotal' => $subtotal,
            'discount' => $orderDiscount,
            'tax' => $tax,
            'additional' => $additional,
            'total' => $total,
        ];
    }

    /**
     * @param  array<int, array{payment_method_id?: int|null, amount: float|int|string, reference?: string|null, paid_at?: mixed}>  $input
     * @return array{rows: array<int, array<string, mixed>>, paid: float}
     */
    private function normalizePayments(array $input, float $maxAmount, bool $requireMethod = true): array
    {
        $paid = 0.0;
        $rows = [];

        foreach ($input as $index => $payment) {
            $amount = round((float) ($payment['amount'] ?? 0), 2);

            if ($amount < 0) {
                throw ValidationException::withMessages([
                    "payments.{$index}.amount" => 'Payment amount cannot be negative.',
                ]);
            }

            if ($amount === 0.0) {
                continue;
            }

            $methodId = $payment['payment_method_id'] ?? null;

            if ($requireMethod && empty($methodId)) {
                throw ValidationException::withMessages([
                    "payments.{$index}.payment_method_id" => 'Select a payment method.',
                ]);
            }

            $method = null;

            if (! empty($methodId)) {
                $method = \App\Models\PaymentMethod::query()
                    ->where('id', (int) $methodId)
                    ->where('is_active', true)
                    ->first();

                if (! $method) {
                    throw ValidationException::withMessages([
                        "payments.{$index}.payment_method_id" => 'Selected payment method is invalid or inactive.',
                    ]);
                }
            }

            $paid = round($paid + $amount, 2);

            if ($paid > $maxAmount + 0.01) {
                throw ValidationException::withMessages([
                    'payments' => 'Total payments cannot exceed the outstanding purchase amount.',
                ]);
            }

            $rows[] = [
                'payment_method_id' => $method?->id,
                'amount' => $amount,
                'reference' => $payment['reference'] ?? null,
                'paid_at' => $payment['paid_at'] ?? now(),
            ];
        }

        return ['rows' => $rows, 'paid' => $paid];
    }

    private function paymentStatus(float $total, float $paid): string
    {
        if ($paid <= 0) {
            return 'unpaid';
        }

        return $paid + 0.01 >= $total ? 'paid' : 'partial';
    }

    /**
     * @param  array<int, array<string, mixed>>  $payments
     */
    private function recordPayments(Purchase $purchase, array $payments, User $user): void
    {
        foreach ($payments as $payment) {
            $amount = round((float) ($payment['amount'] ?? 0), 2);

            if ($amount <= 0) {
                continue;
            }

            PurchasePayment::query()->create([
                'purchase_id' => $purchase->id,
                'supplier_id' => $purchase->supplier_id,
                'payment_method_id' => $payment['payment_method_id'] ?? null,
                'amount' => $amount,
                'reference' => $payment['reference'] ?? null,
                'paid_at' => $payment['paid_at'] ?? now(),
                'created_by' => $user->id,
            ]);
        }
    }
}
