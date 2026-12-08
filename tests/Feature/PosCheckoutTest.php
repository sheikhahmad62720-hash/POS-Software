<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Unit;
use App\Services\SaleService;
use Illuminate\Database\QueryException;
use Tests\TestCase;

class PosCheckoutTest extends TestCase
{
    private function makeProduct(array $attributes = []): Product
    {
        $unit = Unit::query()->firstOrCreate(
            ['short_name' => 'pc'],
            ['name' => 'Piece', 'is_active' => true]
        );

        return Product::query()->create(array_merge([
            'unit_id' => $unit->id,
            'name' => 'Test Product',
            'sku' => 'TP-'.fake()->unique()->numerify('###'),
            'barcode' => null,
            'cost_price' => 50,
            'selling_price' => 100,
            'tax_rate' => 0,
            'stock_quantity' => 20,
            'min_stock_level' => 0,
            'is_active' => true,
        ], $attributes));
    }

    public function test_cash_sale_requires_open_shift(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $product = $this->makeProduct();
        $cash = PaymentMethod::query()->where('is_cash', true)->firstOrFail();

        $response = $this->actingAs($cashier)->post(route('pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'discount' => 0],
            ],
            'payments' => [
                ['payment_method_id' => $cash->id, 'amount' => 200],
            ],
        ]);

        $response->assertSessionHasErrors();
        $this->assertDatabaseCount('sales', 0);
        $this->assertEquals(20.0, (float) $product->fresh()->stock_quantity);
    }

    public function test_cash_checkout_creates_sale_updates_stock_and_records_payment(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $product = $this->makeProduct(['stock_quantity' => 10, 'cost_price' => 40, 'selling_price' => 100]);
        $cash = PaymentMethod::query()->where('is_cash', true)->firstOrFail();

        CashierShift::query()->create([
            'user_id' => $cashier->id,
            'opening_cash' => 1000,
            'expected_cash' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $response = $this->actingAs($cashier)->post(route('pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'discount' => 0],
            ],
            'payments' => [
                ['payment_method_id' => $cash->id, 'amount' => 200],
            ],
            'idempotency_key' => 'test-checkout-1',
        ]);

        $sale = Sale::query()->firstOrFail();
        $response->assertRedirect(route('sales.show', $sale));

        $this->assertSame(Sale::STATUS_COMPLETED, $sale->status);
        $this->assertEquals(200.00, (float) $sale->total_amount);
        $this->assertEquals(200.00, (float) $sale->paid_amount);
        $this->assertEquals(0.00, (float) $sale->due_amount);
        $this->assertEquals('paid', $sale->payment_status);

        $this->assertEquals(8.0, (float) $product->fresh()->stock_quantity);
        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'quantity' => '2.000',
            'unit_price' => '100.00',
        ]);
        $this->assertDatabaseHas('sale_payments', [
            'sale_id' => $sale->id,
            'payment_method_id' => $cash->id,
            'amount' => '200.00',
        ]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'sale',
            'reference_id' => $sale->id,
        ]);
    }

    public function test_checkout_rejects_insufficient_stock(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $product = $this->makeProduct(['stock_quantity' => 1, 'selling_price' => 100]);
        $cash = PaymentMethod::query()->where('is_cash', true)->firstOrFail();

        CashierShift::query()->create([
            'user_id' => $cashier->id,
            'opening_cash' => 1000,
            'expected_cash' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $response = $this->actingAs($cashier)->post(route('pos.checkout'), [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5, 'discount' => 0],
            ],
            'payments' => [
                ['payment_method_id' => $cash->id, 'amount' => 500],
            ],
        ]);

        $response->assertSessionHasErrors('items');
        $this->assertDatabaseCount('sales', 0);
        $this->assertEquals(1.0, (float) $product->fresh()->stock_quantity);
    }

    public function test_same_idempotency_key_returns_existing_sale_without_duplicate_side_effects(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $product = $this->makeProduct(['stock_quantity' => 10, 'cost_price' => 40, 'selling_price' => 100]);
        $cash = PaymentMethod::query()->where('is_cash', true)->firstOrFail();

        CashierShift::query()->create([
            'user_id' => $cashier->id,
            'opening_cash' => 1000,
            'expected_cash' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $payload = [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'discount' => 0],
            ],
            'payments' => [
                ['payment_method_id' => $cash->id, 'amount' => 200],
            ],
            'idempotency_key' => 'dup-key-1',
        ];

        $this->actingAs($cashier)->post(route('pos.checkout'), $payload)->assertRedirect();
        $sale = Sale::query()->firstOrFail();

        $this->actingAs($cashier)->post(route('pos.checkout'), $payload)->assertRedirect(route('sales.show', $sale));

        $this->assertCount(1, Sale::query()->where('idempotency_key', 'dup-key-1')->get());
        $this->assertEquals(8.0, (float) $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('sale_payments', 1);
        $this->assertDatabaseCount('inventory_movements', 1);
        $this->assertEquals(200.00, (float) $sale->fresh()->paid_amount);
    }

    public function test_different_idempotency_keys_create_separate_sales(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $product = $this->makeProduct(['stock_quantity' => 10, 'cost_price' => 40, 'selling_price' => 100]);
        $cash = PaymentMethod::query()->where('is_cash', true)->firstOrFail();

        CashierShift::query()->create([
            'user_id' => $cashier->id,
            'opening_cash' => 1000,
            'expected_cash' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $base = [
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'discount' => 0]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => 100]],
        ];

        $this->actingAs($cashier)->post(route('pos.checkout'), $base + ['idempotency_key' => 'key-a'])->assertRedirect();
        $this->actingAs($cashier)->post(route('pos.checkout'), $base + ['idempotency_key' => 'key-b'])->assertRedirect();

        $this->assertCount(2, Sale::query()->get());
        $this->assertEquals(8.0, (float) $product->fresh()->stock_quantity);
        $this->assertDatabaseCount('sale_payments', 2);
    }

    public function test_duplicate_idempotency_key_exception_is_detected_for_recovery(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);

        // Create a real sale row with an idempotency key, then force a duplicate insert
        // to obtain a genuine driver QueryException.
        Sale::query()->create([
            'invoice_no' => 'INV-DUP-1',
            'cashier_id' => $cashier->id,
            'status' => Sale::STATUS_COMPLETED,
            'sale_date' => now(),
            'subtotal' => 10,
            'item_discount' => 0,
            'order_discount' => 0,
            'tax_amount' => 0,
            'total_amount' => 10,
            'paid_amount' => 10,
            'change_amount' => 0,
            'due_amount' => 0,
            'payment_status' => 'paid',
            'idempotency_key' => 'dup-key-real',
        ]);

        $service = app(SaleService::class);
        $method = new \ReflectionMethod($service, 'isDuplicateIdempotencyKeyException');
        $method->setAccessible(true);

        try {
            Sale::query()->create([
                'invoice_no' => 'INV-DUP-2',
                'cashier_id' => $cashier->id,
                'status' => Sale::STATUS_COMPLETED,
                'sale_date' => now(),
                'subtotal' => 10,
                'item_discount' => 0,
                'order_discount' => 0,
                'tax_amount' => 0,
                'total_amount' => 10,
                'paid_amount' => 10,
                'change_amount' => 0,
                'due_amount' => 0,
                'payment_status' => 'paid',
                'idempotency_key' => 'dup-key-real',
            ]);
            $this->fail('Expected duplicate key exception.');
        } catch (QueryException $e) {
            $this->assertTrue($method->invoke($service, $e));
        }

        // Non-duplicate query exception should not be treated as idempotency collision.
        try {
            \Illuminate\Support\Facades\DB::table('sales')->insert(['nonexistent_column' => 'x']);
            $this->fail('Expected query exception.');
        } catch (QueryException $e) {
            $this->assertFalse($method->invoke($service, $e));
        }
    }

    public function test_expired_tracked_product_cannot_be_checked_out_or_looked_up(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $expired = $this->makeProduct([
            'name' => 'Expired Milk',
            'sku' => 'MILK-EXP',
            'barcode' => 'EXP-001',
            'track_expiry' => true,
            'expiry_date' => now()->subDay()->toDateString(),
            'stock_quantity' => 5,
            'selling_price' => 100,
        ]);
        $cash = PaymentMethod::query()->where('is_cash', true)->firstOrFail();

        CashierShift::query()->create([
            'user_id' => $cashier->id,
            'opening_cash' => 1000,
            'expected_cash' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $this->actingAs($cashier)->get(route('pos.lookup', ['barcode' => 'EXP-001']))
            ->assertOk()
            ->assertJson(['product' => null])
            ->assertJsonPath('message', fn ($m) => is_string($m) && str_contains($m, 'expired'));

        $response = $this->actingAs($cashier)->post(route('pos.checkout'), [
            'items' => [['product_id' => $expired->id, 'quantity' => 1, 'discount' => 0]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => 100]],
        ]);

        $response->assertSessionHasErrors('items.0.product_id');
        $this->assertDatabaseCount('sales', 0);
        $this->assertEquals(5.0, (float) $expired->fresh()->stock_quantity);
    }

    public function test_future_expiry_and_non_tracked_products_can_be_sold_and_looked_up(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $future = $this->makeProduct([
            'name' => 'Fresh Milk',
            'sku' => 'MILK-FRESH',
            'barcode' => 'FRESH-001',
            'track_expiry' => true,
            'expiry_date' => now()->addDay()->toDateString(),
            'stock_quantity' => 5,
            'selling_price' => 100,
        ]);
        $normal = $this->makeProduct([
            'name' => 'Soap',
            'sku' => 'SOAP-NOEXP',
            'barcode' => 'SOAP-001',
            'track_expiry' => false,
            'expiry_date' => null,
            'stock_quantity' => 5,
            'selling_price' => 50,
        ]);
        $cash = PaymentMethod::query()->where('is_cash', true)->firstOrFail();

        CashierShift::query()->create([
            'user_id' => $cashier->id,
            'opening_cash' => 1000,
            'expected_cash' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $this->actingAs($cashier)->get(route('pos.lookup', ['barcode' => 'FRESH-001']))
            ->assertOk()
            ->assertJsonPath('product.id', $future->id);
        $this->actingAs($cashier)->get(route('pos.lookup', ['barcode' => 'SOAP-001']))
            ->assertOk()
            ->assertJsonPath('product.id', $normal->id);

        $this->actingAs($cashier)->post(route('pos.checkout'), [
            'items' => [
                ['product_id' => $future->id, 'quantity' => 1, 'discount' => 0],
                ['product_id' => $normal->id, 'quantity' => 2, 'discount' => 0],
            ],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => 200]],
        ])->assertRedirect();

        $this->assertDatabaseCount('sales', 1);
        $this->assertEquals(4.0, (float) $future->fresh()->stock_quantity);
        $this->assertEquals(3.0, (float) $normal->fresh()->stock_quantity);
    }
}
