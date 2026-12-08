<?php

namespace Tests\Feature;

use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockAdjustment;
use App\Models\Unit;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    private function product(float $stock = 10): Product
    {
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        return Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Rice Bag',
            'sku' => 'RICE-1',
            'cost_price' => 100,
            'selling_price' => 130,
            'stock_quantity' => $stock,
            'min_stock_level' => 1,
            'is_active' => true,
        ]);
    }

    public function test_stock_increase_adjustment_updates_stock_and_ledger(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $product = $this->product(10);

        $response = $this->actingAs($manager)->post(route('inventory.adjust.store'), [
            'product_id' => $product->id,
            'type' => StockAdjustment::TYPE_INCREASE,
            'quantity' => 5,
            'reason' => 'Found extra units',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');

        $this->assertEquals(15.0, (float) $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('stock_adjustments', [
            'product_id' => $product->id,
            'type' => StockAdjustment::TYPE_INCREASE,
            'quantity' => '5.000',
            'previous_stock' => '10.000',
            'new_stock' => '15.000',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => InventoryMovement::TYPE_ADJUSTMENT,
            'quantity' => '5.000',
        ]);
    }

    public function test_damage_adjustment_reduces_stock(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $product = $this->product(10);

        $this->actingAs($manager)->post(route('inventory.adjust.store'), [
            'product_id' => $product->id,
            'type' => StockAdjustment::TYPE_DAMAGE,
            'quantity' => 3,
            'reason' => 'Broken packaging',
        ])->assertRedirect();

        $this->assertEquals(7.0, (float) $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => StockAdjustment::TYPE_DAMAGE,
            'quantity' => '-3.000',
        ]);
    }

    public function test_adjustment_cannot_reduce_below_zero_when_negative_stock_disabled(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $product = $this->product(2);

        $response = $this->actingAs($manager)->post(route('inventory.adjust.store'), [
            'product_id' => $product->id,
            'type' => StockAdjustment::TYPE_DECREASE,
            'quantity' => 5,
            'reason' => 'Manual correction',
        ]);

        $response->assertSessionHasErrors();
        $this->assertEquals(2.0, (float) $product->fresh()->stock_quantity);
    }
}
