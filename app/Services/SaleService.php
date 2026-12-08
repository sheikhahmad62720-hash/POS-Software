<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\CashMovement;
use App\Models\Customer;
use App\Models\InventoryMovement;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly SequenceService $sequences,
        private readonly StockService $stock,
        private readonly ShiftService $shifts,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * Create a completed sale from a POS checkout payload.
     *
     * Client supplied prices are never trusted: selling price, tax rate and cost
     * are read from the database and snapshotted onto the sale lines.
     *
     * @param  array{
     *     items: array<int, array{product_id: int, quantity: float|int|string, discount?: float|int|string}>,
     *     payments?: array<int, array{payment_method_id: int, amount: float|int|string, reference?: string|null}>,
     *     customer_id?: int|null,
     *     order_discount?: float|int|string,
     *     notes?: string|null,
     *     idempotency_key?: string|null
     * }  $data
     */
    public function checkout(array $data, User $cashier): Sale
    {
        $lines = $data['items'] ?? [];

        if (count($lines) === 0) {
            throw ValidationException::withMessages(['items' => 'Add at least one product to the sale.']);
        }

        $idempotencyKey = $data['idempotency_key'] ?? null;

        if ($idempotencyKey) {
            $existing = Sale::query()->where('idempotency_key', $idempotencyKey)->first();

            if ($existing) {
                return $existing->load('items', 'payments');
            }
        }

        try {
            return DB::transaction(function () use ($data, $cashier, $idempotencyKey) {
            $productIds = collect($data['items'])
                ->pluck('product_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort()
                ->values()
                ->all();

            /** @var \Illuminate\Support\Collection<int, Product> $products */
            $products = Product::query()
                ->whereIn('id', $productIds)
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($idempotencyKey) {
                $existing = Sale::query()->where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing->load('items', 'payments');
                }
            }

            if ($products->count() !== count($productIds)) {
                throw ValidationException::withMessages(['items' => 'One or more products no longer exist.']);
            }

            $taxEnabled = $this->settings->bool('tax.enabled', true);
            $taxInclusive = $this->settings->bool('tax.inclusive', false);
            $allowNegative = $this->settings->bool('inventory.allow_negative_stock', false);
            $maxDiscountPercent = $this->settings->decimal('pos.max_discount_percent', 100);

            $prepared = [];
            $requestedQuantity = [];

            foreach ($data['items'] as $index => $line) {
                $productId = (int) $line['product_id'];
                /** @var Product $product */
                $product = $products->get($productId);

                $quantity = round((float) $line['quantity'], 3);

                if ($quantity <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => 'Quantity must be greater than zero.',
                    ]);
                }

                if (! $product->is_active) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => "{$product->name} is not available for sale.",
                    ]);
                }

                if ($product->track_expiry && $product->expiry_date && $product->expiry_date->lt(now()->startOfDay())) {
                    throw ValidationException::withMessages([
                        "items.{$index}.product_id" => "{$product->name} is expired ({$product->expiry_date->toDateString()}) and cannot be sold.",
                    ]);
                }

                $requestedQuantity[$productId] = round(($requestedQuantity[$productId] ?? 0) + $quantity, 3);

                if (! $allowNegative && $requestedQuantity[$productId] > (float) $product->stock_quantity) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock for {$product->name}. Available: "
                            .rtrim(rtrim(number_format((float) $product->stock_quantity, 3, '.', ''), '0'), '.').'.',
                    ]);
                }

                $unitPrice = round((float) $product->selling_price, 2);
                $gross = round($quantity * $unitPrice, 2);
                $lineDiscount = round((float) ($line['discount'] ?? 0), 2);

                if ($lineDiscount < 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.discount" => 'Discount cannot be negative.',
                    ]);
                }

                if ($lineDiscount > $gross) {
                    throw ValidationException::withMessages([
                        "items.{$index}.discount" => 'Line discount cannot exceed the line amount.',
                    ]);
                }

                $rate = $taxEnabled ? round((float) $product->tax_rate, 2) : 0.0;
                $lineTotal = round($gross - $lineDiscount, 2);

                if ($taxInclusive) {
                    $net = $rate > 0 ? round($lineTotal / (1 + $rate / 100), 2) : $lineTotal;
                    $tax = round($lineTotal - $net, 2);
                } else {
                    $net = $lineTotal;
                    $tax = round($net * $rate / 100, 2);
                    $lineTotal = round($net + $tax, 2);
                }

                $prepared[] = [
                    'product' => $product,
                    'quantity' => $quantity,
                    'unit_price' => $unitPrice,
                    'gross_amount' => $gross,
                    'discount_amount' => $lineDiscount,
                    'tax_rate' => $rate,
                    'net_amount' => $net,
                    'tax_amount' => $tax,
                    'line_total' => $lineTotal,
                    'cost_price' => round((float) $product->cost_price, 2),
                ];
            }

            $subtotal = round(array_sum(array_column($prepared, 'gross_amount')), 2);
            $itemDiscount = round(array_sum(array_column($prepared, 'discount_amount')), 2);

            $requestedOrderDiscount = round((float) ($data['order_discount'] ?? 0), 2);

            if ($requestedOrderDiscount < 0) {
                throw ValidationException::withMessages(['order_discount' => 'Order discount cannot be negative.']);
            }

            $discountable = round($subtotal - $itemDiscount, 2);
            $orderDiscount = min($requestedOrderDiscount, $discountable);

            $totalDiscount = round($itemDiscount + $orderDiscount, 2);
            $maxDiscount = round($subtotal * $maxDiscountPercent / 100, 2);

            if ($totalDiscount > $maxDiscount + 0.01) {
                throw ValidationException::withMessages([
                    'order_discount' => "Discount cannot exceed {$maxDiscountPercent}% of the sale subtotal.",
                ]);
            }

            if ($totalDiscount > 0 && ! $cashier->hasPermission('pos.discount')) {
                throw ValidationException::withMessages([
                    'order_discount' => 'You do not have permission to apply discounts.',
                ]);
            }

            // Distribute the order discount proportionally across the tax-inclusive
            // line totals, then re-split net and tax so every line remains consistent.
            $baseTotal = round(array_sum(array_column($prepared, 'line_total')), 2);
            $distributed = 0.0;
            $lastIndex = count($prepared) - 1;

            foreach ($prepared as $index => &$line) {
                if ($baseTotal <= 0) {
                    $share = 0.0;
                } elseif ($index === $lastIndex) {
                    $share = round($orderDiscount - $distributed, 2);
                } else {
                    $share = round($orderDiscount * ($line['line_total'] / $baseTotal), 2);
                    $distributed = round($distributed + $share, 2);
                }

                $line['line_total'] = round($line['line_total'] - $share, 2);
                $factor = 1 + ((float) $line['tax_rate'] / 100);
                $line['net_amount'] = $factor > 0 ? round($line['line_total'] / $factor, 2) : $line['line_total'];
                $line['tax_amount'] = round($line['line_total'] - $line['net_amount'], 2);
            }
            unset($line);

            $total = round(array_sum(array_column($prepared, 'line_total')), 2);
            $taxTotal = round(array_sum(array_column($prepared, 'tax_amount')), 2);

            [$payments, $paidAmount, $changeAmount] = $this->resolvePayments($data['payments'] ?? [], $total);
            $dueAmount = round($total - $paidAmount, 2);

            $customer = null;

            if ($dueAmount > 0) {
                $this->assertCreditAllowed($cashier, $data['customer_id'] ?? null, $dueAmount);
                $customer = Customer::query()->lockForUpdate()->find($data['customer_id']);
            } elseif (! empty($data['customer_id'])) {
                $customer = Customer::query()->find($data['customer_id']);
            }

            $shift = null;

            if ($this->hasCashPayment($payments)) {
                $shift = $this->shifts->activeShiftFor($cashier->id);

                if (! $shift) {
                    throw ValidationException::withMessages([
                        'payments' => 'Open a cash shift before accepting cash payments.',
                    ]);
                }
            }

            $paymentStatus = $dueAmount <= 0 ? 'paid' : ($paidAmount > 0 ? 'partial' : 'unpaid');

            $invoiceNo = $this->sequences->next(
                'sale',
                $this->settings->get('pos.invoice_prefix', 'INV-'),
                6
            );

            /** @var Sale $sale */
            $sale = Sale::query()->create([
                'invoice_no' => $invoiceNo,
                'idempotency_key' => $idempotencyKey,
                'customer_id' => $customer?->id,
                'cashier_id' => $cashier->id,
                'shift_id' => $shift?->id,
                'status' => Sale::STATUS_COMPLETED,
                'sale_date' => now(),
                'subtotal' => $subtotal,
                'item_discount' => $itemDiscount,
                'order_discount' => $orderDiscount,
                'tax_amount' => $taxTotal,
                'total_amount' => $total,
                'paid_amount' => $paidAmount,
                'change_amount' => $changeAmount,
                'due_amount' => $dueAmount,
                'payment_status' => $paymentStatus,
                'notes' => $data['notes'] ?? null,
            ]);

            foreach ($prepared as $line) {
                /** @var Product $product */
                $product = $line['product'];

                SaleItem::query()->create([
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'barcode' => $product->barcode,
                    'unit_id' => $product->unit_id,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'gross_amount' => $line['gross_amount'],
                    'discount_amount' => $line['discount_amount'],
                    'tax_rate' => $line['tax_rate'],
                    'tax_amount' => $line['tax_amount'],
                    'net_amount' => $line['net_amount'],
                    'line_total' => $line['line_total'],
                    'cost_price' => $line['cost_price'],
                    'returned_quantity' => 0,
                ]);

                $this->stock->apply($product, -$line['quantity'], [
                    'type' => InventoryMovement::TYPE_SALE,
                    'reference_type' => Sale::class,
                    'reference_id' => $sale->id,
                    'user_id' => $cashier->id,
                    'unit_cost' => $line['cost_price'],
                ]);
            }

            foreach ($payments as $payment) {
                SalePayment::query()->create([
                    'sale_id' => $sale->id,
                    'payment_method_id' => $payment['payment_method_id'],
                    'amount' => $payment['amount'],
                    'reference' => $payment['reference'] ?? null,
                    'paid_at' => now(),
                ]);
            }

            if ($shift) {
                $cashApplied = $this->cashApplied($payments);

                if ($cashApplied > 0) {
                    $cashMethod = PaymentMethod::query()->find(
                        collect($payments)->firstWhere('is_cash', true)['payment_method_id']
                    );

                    if ($cashMethod) {
                        $this->shifts->recordCashSale($shift, $sale, $cashMethod, $cashApplied, $cashier->id);
                    }
                }
            }

            $this->audit->log('sale.completed', 'sales', $sale, [], [
                'invoice_no' => $sale->invoice_no,
                'total_amount' => (float) $sale->total_amount,
                'due_amount' => (float) $sale->due_amount,
            ]);

            return $sale->load('items', 'payments');
        });
        } catch (\Illuminate\Database\QueryException $e) {
            if ($idempotencyKey && $this->isDuplicateIdempotencyKeyException($e)) {
                $existing = Sale::query()->where('idempotency_key', $idempotencyKey)->first();

                if ($existing) {
                    return $existing->load('items', 'payments');
                }
            }

            throw $e;
        }
    }

    /**
     * Void a completed sale: restock goods and refund cash when possible.
     * Sales with processed returns must be handled through the returns module.
     */
    public function void(Sale $sale, User $user, ?string $reason = null): Sale
    {
        return DB::transaction(function () use ($sale, $user, $reason) {
            /** @var Sale $locked */
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($locked->status !== Sale::STATUS_COMPLETED) {
                throw ValidationException::withMessages(['sale' => 'Only completed sales can be voided.']);
            }

            $hasReturns = $locked->returns()->where('status', 'completed')->exists();

            if ($hasReturns) {
                throw ValidationException::withMessages([
                    'sale' => 'This sale has processed returns and cannot be voided. Use the returns module instead.',
                ]);
            }

            $shift = $locked->shift_id ? CashierShift::query()->find($locked->shift_id) : null;
            $cashPaid = (float) $locked->payments()
                ->whereHas('paymentMethod', fn ($q) => $q->where('is_cash', true))
                ->sum('amount');

            if ($cashPaid > 0 && (! $shift || $shift->status !== CashierShift::STATUS_OPEN)) {
                throw ValidationException::withMessages([
                    'sale' => 'This sale includes cash payments and its original cash shift is closed. A manager cash adjustment is required before voiding.',
                ]);
            }

            foreach ($locked->items()->orderBy('product_id')->get() as $item) {
                if (! $item->product_id) {
                    continue;
                }

                /** @var Product|null $product */
                $product = Product::query()->lockForUpdate()->find($item->product_id);

                if (! $product) {
                    continue;
                }

                $this->stock->apply($product, (float) $item->quantity, [
                    'type' => InventoryMovement::TYPE_SALE_RETURN,
                    'reference_type' => Sale::class,
                    'reference_id' => $locked->id,
                    'user_id' => $user->id,
                    'unit_cost' => (float) $item->cost_price,
                    'reason' => $reason ?: 'Sale voided',
                ]);
            }

            $locked->update([
                'status' => Sale::STATUS_VOIDED,
                'notes' => trim(($locked->notes ? $locked->notes.' | ' : '').'Voided: '.($reason ?: 'No reason provided')),
            ]);

            if ($cashPaid > 0 && $shift) {
                $this->shifts->recordCashAdjustment(
                    $shift,
                    -$cashPaid,
                    CashMovement::TYPE_REFUND,
                    "Void {$locked->invoice_no}",
                    $user->id,
                    Sale::class,
                    $locked->id
                );
            }

            $this->audit->log('sale.voided', 'sales', $locked, [
                'status' => Sale::STATUS_COMPLETED,
            ], [
                'status' => Sale::STATUS_VOIDED,
                'reason' => $reason,
            ]);

            return $locked->fresh(['items', 'payments']);
        });
    }

    /**
     * @param  array<int, array{payment_method_id: int, amount: float|int|string, reference?: string|null}>  $input
     * @return array{0: array<int, array{payment_method_id: int, amount: float, reference?: string|null, is_cash: bool}>, 1: float, 2: float}
     */
    private function resolvePayments(array $input, float $total): array
    {
        $methods = PaymentMethod::query()->active()->get()->keyBy('id');
        $payments = [];

        foreach ($input as $index => $payment) {
            $methodId = (int) ($payment['payment_method_id'] ?? 0);
            /** @var PaymentMethod|null $method */
            $method = $methods->get($methodId);

            if (! $method) {
                throw ValidationException::withMessages([
                    "payments.{$index}.payment_method_id" => 'Select a valid payment method.',
                ]);
            }

            $amount = round((float) ($payment['amount'] ?? 0), 2);

            if ($amount < 0) {
                throw ValidationException::withMessages([
                    "payments.{$index}.amount" => 'Payment amount cannot be negative.',
                ]);
            }

            if ($amount == 0.0) {
                continue;
            }

            if ($method->requires_reference && empty($payment['reference'])) {
                throw ValidationException::withMessages([
                    "payments.{$index}.reference" => "A reference is required for {$method->name}.",
                ]);
            }

            $payments[] = [
                'payment_method_id' => $method->id,
                'amount' => $amount,
                'reference' => $payment['reference'] ?? null,
                'is_cash' => (bool) $method->is_cash,
            ];
        }

        $tendered = round(array_sum(array_column($payments, 'amount')), 2);

        if ($tendered <= 0 && $total > 0) {
            return [[], 0.0, 0.0];
        }

        $change = $tendered > $total ? round($tendered - $total, 2) : 0.0;

        if ($change > 0) {
            $cashIndex = null;

            foreach ($payments as $index => $payment) {
                if ($payment['is_cash']) {
                    $cashIndex = $index;
                }
            }

            if ($cashIndex === null) {
                throw ValidationException::withMessages([
                    'payments' => 'Change can only be returned against a cash payment.',
                ]);
            }

            $payments[$cashIndex]['amount'] = round($payments[$cashIndex]['amount'] - $change, 2);
        }

        $applied = round(array_sum(array_column($payments, 'amount')), 2);

        return [$payments, min($applied, $total), $change];
    }

    private function hasCashPayment(array $payments): bool
    {
        foreach ($payments as $payment) {
            if (! empty($payment['is_cash']) && $payment['amount'] > 0) {
                return true;
            }
        }

        return false;
    }

    private function cashApplied(array $payments): float
    {
        $total = 0.0;

        foreach ($payments as $payment) {
            if (! empty($payment['is_cash'])) {
                $total += (float) $payment['amount'];
            }
        }

        return round($total, 2);
    }

    private function isDuplicateIdempotencyKeyException(\Illuminate\Database\QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
        $driverCode = (int) ($e->errorInfo[1] ?? 0);
        $message = $e->getMessage();

        $isUniqueConstraint = $sqlState === '23000' || $driverCode === 1062;

        return $isUniqueConstraint && str_contains($message, 'idempotency_key');
    }

    private function assertCreditAllowed(User $cashier, ?int $customerId, float $due): void
    {
        if (! $this->settings->bool('pos.credit_enabled', false)) {
            throw ValidationException::withMessages([
                'payments' => 'Customer credit is disabled. Collect the full payment to complete the sale.',
            ]);
        }

        if (! $cashier->hasPermission('pos.credit_sales')) {
            throw ValidationException::withMessages([
                'payments' => 'You do not have permission to sell on credit.',
            ]);
        }

        if (! $customerId) {
            throw ValidationException::withMessages([
                'customer_id' => 'Select a customer for a credit sale.',
            ]);
        }

        /** @var Customer|null $customer */
        $customer = Customer::query()->lockForUpdate()->find($customerId);

        if (! $customer) {
            throw ValidationException::withMessages(['customer_id' => 'Selected customer was not found.']);
        }

        if (! $customer->is_active) {
            throw ValidationException::withMessages(['customer_id' => 'Selected customer is inactive.']);
        }

        if ($customer->availableCredit() + 0.001 < $due) {
            throw ValidationException::withMessages([
                'customer_id' => 'The customer has insufficient available credit for this sale.',
            ]);
        }
    }
}
