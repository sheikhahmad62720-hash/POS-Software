<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\InventoryMovement;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleReturnService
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
     * Process a sales return. Refunds are limited to the effective amount paid
     * for the returned lines; outstanding dues are reduced before any cash is
     * handed back. Damaged quantities are not restocked.
     *
     * @param  array{
     *     items: array<int, array{sale_item_id: int, quantity: float|int|string, damaged_quantity?: float|int|string}>,
     *     refund_method_id?: int|null,
     *     reason?: string|null
     * }  $data
     */
    public function create(Sale $sale, array $data, User $user): SaleReturn
    {
        if (empty($data['items'])) {
            throw ValidationException::withMessages(['items' => 'Select at least one item to return.']);
        }

        return DB::transaction(function () use ($sale, $data, $user) {
            /** @var Sale $locked */
            $locked = Sale::query()->lockForUpdate()->findOrFail($sale->id);

            if ($locked->status !== Sale::STATUS_COMPLETED) {
                throw ValidationException::withMessages([
                    'sale' => 'Returns can only be processed against completed sales.',
                ]);
            }

            $prepared = [];
            $subtotal = 0.0;
            $taxTotal = 0.0;
            $valueTotal = 0.0;

            foreach ($data['items'] as $index => $line) {
                $saleItemId = (int) ($line['sale_item_id'] ?? 0);

                /** @var SaleItem|null $item */
                $item = SaleItem::query()
                    ->where('sale_id', $locked->id)
                    ->lockForUpdate()
                    ->find($saleItemId);

                if (! $item) {
                    throw ValidationException::withMessages([
                        "items.{$index}.sale_item_id" => 'Sale line was not found on this invoice.',
                    ]);
                }

                $quantity = round((float) ($line['quantity'] ?? 0), 3);
                $damaged = round((float) ($line['damaged_quantity'] ?? 0), 3);

                if ($quantity <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => 'Return quantity must be greater than zero.',
                    ]);
                }

                $available = $item->returnableQuantity();

                if ($quantity > $available + 0.0005) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "Only {$available} unit(s) of {$item->product_name} remain returnable.",
                    ]);
                }

                if ($damaged < 0 || $damaged > $quantity + 0.0005) {
                    throw ValidationException::withMessages([
                        "items.{$index}.damaged_quantity" => 'Damaged quantity cannot exceed the returned quantity.',
                    ]);
                }

                $ratio = (float) $item->quantity > 0 ? $quantity / (float) $item->quantity : 0;

                $net = round((float) $item->net_amount * $ratio, 2);
                $tax = round((float) $item->tax_amount * $ratio, 2);
                $lineTotal = round($net + $tax, 2);

                $prepared[] = [
                    'item' => $item,
                    'quantity' => $quantity,
                    'damaged' => $damaged,
                    'restock' => round($quantity - $damaged, 3),
                    'unit_price' => round((float) $item->unit_price, 2),
                    'net_amount' => $net,
                    'tax_amount' => $tax,
                    'line_total' => $lineTotal,
                    'cost_price' => round((float) $item->cost_price, 2),
                ];

                $subtotal = round($subtotal + $net, 2);
                $taxTotal = round($taxTotal + $tax, 2);
                $valueTotal = round($valueTotal + $lineTotal, 2);
            }

            $dueReduction = min($valueTotal, round((float) $locked->due_amount, 2));
            $refundAmount = round($valueTotal - $dueReduction, 2);

            $refundMethod = null;
            $shift = null;

            if ($refundAmount > 0) {
                $methodId = (int) ($data['refund_method_id'] ?? 0);
                /** @var PaymentMethod|null $refundMethod */
                $refundMethod = PaymentMethod::query()->active()->find($methodId);

                if (! $refundMethod) {
                    throw ValidationException::withMessages([
                        'refund_method_id' => 'Select a refund method.',
                    ]);
                }

                if ($refundMethod->is_cash) {
                    $shift = $this->shifts->activeShiftFor($user->id);

                    if (! $shift) {
                        throw ValidationException::withMessages([
                            'refund_method_id' => 'Open a cash shift before issuing a cash refund.',
                        ]);
                    }
                }
            }

            $returnNo = $this->sequences->next(
                'sale_return',
                $this->settings->get('returns.sale_prefix', 'RET-'),
                6
            );

            /** @var SaleReturn $return */
            $return = SaleReturn::query()->create([
                'return_no' => $returnNo,
                'sale_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'created_by' => $user->id,
                'shift_id' => $shift?->id,
                'refund_method_id' => $refundMethod?->id,
                'subtotal' => $subtotal,
                'tax_amount' => $taxTotal,
                'refund_amount' => $refundAmount,
                'reason' => $data['reason'] ?? null,
                'status' => 'completed',
                'returned_at' => now(),
            ]);

            foreach ($prepared as $line) {
                /** @var SaleItem $item */
                $item = $line['item'];

                SaleReturnItem::query()->create([
                    'sale_return_id' => $return->id,
                    'sale_item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'quantity' => $line['quantity'],
                    'unit_price' => $line['unit_price'],
                    'net_amount' => $line['net_amount'],
                    'tax_amount' => $line['tax_amount'],
                    'line_total' => $line['line_total'],
                    'cost_price' => $line['cost_price'],
                    'restock_quantity' => $line['restock'],
                    'damaged_quantity' => $line['damaged'],
                ]);

                $item->returned_quantity = round((float) $item->returned_quantity + $line['quantity'], 3);
                $item->save();

                if ($line['restock'] > 0 && $item->product_id) {
                    /** @var Product|null $product */
                    $product = Product::query()->lockForUpdate()->find($item->product_id);

                    if ($product) {
                        $this->stock->apply($product, $line['restock'], [
                            'type' => InventoryMovement::TYPE_SALE_RETURN,
                            'reference_type' => SaleReturn::class,
                            'reference_id' => $return->id,
                            'user_id' => $user->id,
                            'unit_cost' => $line['cost_price'],
                            'reason' => "Sale return {$return->return_no}",
                        ]);
                    }
                }
            }

            if ($dueReduction > 0) {
                $newDue = round(max(0, (float) $locked->due_amount - $dueReduction), 2);
                $locked->due_amount = $newDue;
                $locked->payment_status = $newDue <= 0
                    ? 'paid'
                    : ((float) $locked->paid_amount > 0 ? 'partial' : 'unpaid');
                $locked->save();
            }

            if ($refundAmount > 0 && $shift && $refundAmount > 0) {
                $this->shifts->recordCashRefund($shift, $return, $refundAmount, $user->id);
            }

            $this->audit->log('sale_return.completed', 'sales', $return, [], [
                'return_no' => $return->return_no,
                'invoice_no' => $locked->invoice_no,
                'refund_amount' => $refundAmount,
                'due_reduction' => $dueReduction,
            ]);

            return $return->fresh(['items.product', 'sale', 'refundMethod', 'creator']);
        });
    }
}
