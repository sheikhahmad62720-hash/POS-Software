<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\PurchaseReturn;
use App\Models\PurchaseReturnItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseReturnService
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly SequenceService $sequences,
        private readonly StockService $stock,
        private readonly AuditService $audit,
    ) {
    }

    /**
     * Return received purchase quantities to a supplier. Stock is always removed
     * from inventory; the "restock" flag records whether the goods were put back
     * on the shelf by the supplier or written off.
     *
     * @param  array{
     *     items: array<int, array{purchase_item_id: int, quantity: float|int|string, restock?: bool}>,
     *     reason?: string|null
     * }  $data
     */
    public function create(Purchase $purchase, array $data, User $user): PurchaseReturn
    {
        if (empty($data['items'])) {
            throw ValidationException::withMessages(['items' => 'Select at least one item to return.']);
        }

        return DB::transaction(function () use ($purchase, $data, $user) {
            /** @var Purchase $locked */
            $locked = Purchase::query()->lockForUpdate()->findOrFail($purchase->id);

            if ($locked->status !== Purchase::STATUS_RECEIVED) {
                throw ValidationException::withMessages([
                    'purchase' => 'Only received purchases can be returned.',
                ]);
            }

            $prepared = [];
            $total = 0.0;

            foreach ($data['items'] as $index => $line) {
                $purchaseItemId = (int) ($line['purchase_item_id'] ?? 0);

                /** @var PurchaseItem|null $item */
                $item = PurchaseItem::query()
                    ->where('purchase_id', $locked->id)
                    ->lockForUpdate()
                    ->find($purchaseItemId);

                if (! $item) {
                    throw ValidationException::withMessages([
                        "items.{$index}.purchase_item_id" => 'Purchase line was not found on this purchase.',
                    ]);
                }

                $quantity = round((float) ($line['quantity'] ?? 0), 3);

                if ($quantity <= 0) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => 'Return quantity must be greater than zero.',
                    ]);
                }

                $alreadyReturned = (float) PurchaseReturnItem::query()
                    ->where('purchase_item_id', $item->id)
                    ->whereHas('purchaseReturn', fn ($q) => $q->where('status', PurchaseReturn::STATUS_COMPLETED))
                    ->sum('quantity');

                $available = round((float) $item->quantity - $alreadyReturned, 3);

                if ($quantity > $available + 0.0005) {
                    throw ValidationException::withMessages([
                        "items.{$index}.quantity" => "Only {$available} unit(s) of this line remain returnable.",
                    ]);
                }

                /** @var Product $product */
                $product = Product::query()->lockForUpdate()->findOrFail($item->product_id);

                $stockQuantity = round($quantity * (float) $item->conversion_factor, 3);

                if ($stockQuantity > (float) $product->stock_quantity + 0.0005) {
                    throw ValidationException::withMessages([
                        'items' => "Insufficient stock of {$product->name} to return {$quantity} unit(s).",
                    ]);
                }

                $discountShare = (float) $item->quantity > 0
                    ? round((float) $item->discount_amount * ($quantity / (float) $item->quantity), 2)
                    : 0.0;

                $lineTotal = round($quantity * (float) $item->unit_cost - $discountShare, 2);

                $prepared[] = [
                    'item' => $item,
                    'product' => $product,
                    'quantity' => $quantity,
                    'stock_quantity' => $stockQuantity,
                    'unit_cost' => round((float) $item->unit_cost, 2),
                    'line_total' => $lineTotal,
                    'restock' => (bool) ($line['restock'] ?? true),
                ];

                $total = round($total + $lineTotal, 2);
            }

            $returnNo = $this->sequences->next(
                'purchase_return',
                $this->settings->get('returns.purchase_prefix', 'PRET-'),
                6
            );

            /** @var PurchaseReturn $return */
            $return = PurchaseReturn::query()->create([
                'return_no' => $returnNo,
                'purchase_id' => $locked->id,
                'supplier_id' => $locked->supplier_id,
                'created_by' => $user->id,
                'total_amount' => $total,
                'reason' => $data['reason'] ?? null,
                'status' => PurchaseReturn::STATUS_COMPLETED,
                'returned_at' => now(),
            ]);

            foreach ($prepared as $line) {
                PurchaseReturnItem::query()->create([
                    'purchase_return_id' => $return->id,
                    'purchase_item_id' => $line['item']->id,
                    'product_id' => $line['product']->id,
                    'quantity' => $line['quantity'],
                    'unit_cost' => $line['unit_cost'],
                    'line_total' => $line['line_total'],
                    'restock' => $line['restock'],
                ]);

                $unitCost = $line['stock_quantity'] > 0
                    ? round($line['line_total'] / $line['stock_quantity'], 4)
                    : (float) $line['item']->unit_cost;

                $this->stock->apply($line['product'], -$line['stock_quantity'], [
                    'type' => InventoryMovement::TYPE_PURCHASE_RETURN,
                    'reference_type' => PurchaseReturn::class,
                    'reference_id' => $return->id,
                    'user_id' => $user->id,
                    'unit_cost' => $unitCost,
                    'reason' => $line['restock']
                        ? "Purchase return {$return->return_no}"
                        : "Purchase return {$return->return_no} (not restocked)",
                ]);
            }

            $this->audit->log('purchase_return.completed', 'purchases', $return, [], [
                'return_no' => $return->return_no,
                'total_amount' => $total,
                'purchase' => $locked->invoice_no,
            ]);

            return $return->fresh(['items.product', 'purchase', 'supplier']);
        });
    }
}
