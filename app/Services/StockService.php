<?php

namespace App\Services;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\StockAdjustment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    /**
     * Apply a signed stock movement to an already locked product row.
     * Positive quantity = stock in, negative = stock out.
     *
     * @param  array{type: string, reference_type?: string|null, reference_id?: int|null, user_id?: int|null, reason?: string|null, unit_cost?: float, occurred_at?: mixed}  $meta
     */
    public function apply(Product $product, float $quantity, array $meta): InventoryMovement
    {
        $previous = (float) $product->stock_quantity;
        $new = round($previous + $quantity, 3);

        if ($new < 0 && ! $this->settings->bool('inventory.allow_negative_stock', false)) {
            throw ValidationException::withMessages([
                'items' => "Insufficient stock for {$product->name}. Available: {$previous}, requested: ".abs($quantity).'.',
            ]);
        }

        $product->stock_quantity = $new;
        $product->save();

        return InventoryMovement::query()->create([
            'product_id' => $product->id,
            'type' => $meta['type'],
            'quantity' => round($quantity, 3),
            'previous_stock' => $previous,
            'new_stock' => $new,
            'unit_cost' => round((float) ($meta['unit_cost'] ?? 0), 2),
            'reference_type' => $meta['reference_type'] ?? null,
            'reference_id' => $meta['reference_id'] ?? null,
            'user_id' => $meta['user_id'] ?? auth()->id(),
            'reason' => $meta['reason'] ?? null,
            'occurred_at' => $meta['occurred_at'] ?? now(),
        ]);
    }

    /**
     * Stock adjustment with a mandatory reason and a full ledger entry.
     */
    public function adjust(Product $product, string $type, float $quantity, string $reason, int $userId): StockAdjustment
    {
        $quantity = round(abs($quantity), 3);

        if ($quantity <= 0) {
            throw ValidationException::withMessages(['quantity' => 'Adjustment quantity must be greater than zero.']);
        }

        if (! in_array($type, [StockAdjustment::TYPE_INCREASE, StockAdjustment::TYPE_DECREASE, StockAdjustment::TYPE_DAMAGE, StockAdjustment::TYPE_WASTAGE], true)) {
            throw ValidationException::withMessages(['type' => 'Invalid adjustment type.']);
        }

        return DB::transaction(function () use ($product, $type, $quantity, $reason, $userId) {
            /** @var Product $locked */
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);

            $signed = $type === StockAdjustment::TYPE_INCREASE ? $quantity : -$quantity;

            $movement = $this->apply($locked, $signed, [
                'type' => $type === StockAdjustment::TYPE_INCREASE ? InventoryMovement::TYPE_ADJUSTMENT : $type,
                'user_id' => $userId,
                'reason' => $reason,
                'unit_cost' => (float) $locked->cost_price,
            ]);

            return StockAdjustment::query()->create([
                'product_id' => $locked->id,
                'type' => $type,
                'quantity' => $quantity,
                'previous_stock' => $movement->previous_stock,
                'new_stock' => $movement->new_stock,
                'reason' => $reason,
                'user_id' => $userId,
            ]);
        });
    }

    /**
     * Weighted-average cost update when stock is purchased.
     *
     * Expects $product->stock_quantity to already include the received quantity
     * (i.e. call after StockService::apply()).
     */
    public function updateWeightedAverageCost(Product $product, float $addedQuantity, float $unitCost): void
    {
        $incoming = max(0, $addedQuantity);

        if ($incoming <= 0) {
            return;
        }

        $quantityAfterReceive = max(0, (float) $product->stock_quantity);
        $currentQuantity = max(0, round($quantityAfterReceive - $incoming, 3));
        $currentCost = (float) $product->cost_price;

        $totalQuantity = $currentQuantity + $incoming;
        $newCost = $totalQuantity > 0
            ? (($currentQuantity * $currentCost) + ($incoming * $unitCost)) / $totalQuantity
            : $unitCost;

        $product->cost_price = round($newCost, 2);
        $product->save();
    }
}
