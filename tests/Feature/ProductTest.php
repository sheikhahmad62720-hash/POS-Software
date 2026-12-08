<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\Unit;
use Tests\TestCase;

class ProductTest extends TestCase
{
    public function test_manager_can_create_product_with_opening_stock(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $category = Category::query()->create(['name' => 'Beverages', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);

        $response = $this->actingAs($manager)->post(route('products.store'), [
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'name' => 'Cola 500ml',
            'sku' => 'COLA-500',
            'barcode' => '1234567890123',
            'cost_price' => 80,
            'selling_price' => 100,
            'wholesale_price' => 95,
            'tax_rate' => 0,
            'stock_quantity' => 10,
            'min_stock_level' => 2,
            'track_expiry' => false,
            'is_active' => true,
        ]);

        $response->assertRedirect(route('products.index'));

        $product = Product::query()->where('sku', 'COLA-500')->firstOrFail();
        $this->assertSame('Cola 500ml', $product->name);
        $this->assertEquals(10.0, (float) $product->stock_quantity);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'opening',
            'quantity' => '10.000',
        ]);
    }

    public function test_manager_can_update_product(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $category = Category::query()->create(['name' => 'Snacks', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'name' => 'Chips',
            'sku' => 'CHIPS-1',
            'cost_price' => 30,
            'selling_price' => 50,
            'stock_quantity' => 5,
            'min_stock_level' => 1,
            'is_active' => true,
        ]);

        $response = $this->actingAs($manager)->put(route('products.update', $product), [
            'category_id' => $category->id,
            'unit_id' => $unit->id,
            'name' => 'Chips Large',
            'sku' => 'CHIPS-1',
            'barcode' => null,
            'cost_price' => 35,
            'selling_price' => 60,
            'wholesale_price' => 0,
            'tax_rate' => 0,
            'min_stock_level' => 2,
            'track_expiry' => false,
            'expiry_date' => null,
            'is_active' => true,
        ]);

        $response->assertRedirect(route('products.show', $product));
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'name' => 'Chips Large',
            'selling_price' => '60.00',
        ]);
    }

    public function test_product_with_stock_cannot_be_deleted(): void
    {
        $this->seedBase();
        $admin = $this->makeUser(Role::SUPER_ADMIN);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Soap',
            'sku' => 'SOAP-1',
            'cost_price' => 40,
            'selling_price' => 60,
            'stock_quantity' => 3,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin)->delete(route('products.destroy', $product));

        $response->assertRedirect();
        $response->assertSessionHas('error');
        $this->assertDatabaseHas('products', ['id' => $product->id, 'deleted_at' => null]);
    }
}
