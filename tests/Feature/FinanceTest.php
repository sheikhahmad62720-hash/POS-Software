<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\PurchaseService;
use App\Services\SaleReturnService;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    public function test_manager_can_record_expense(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $category = ExpenseCategory::query()->where('name', 'Utilities')->firstOrFail();
        $method = PaymentMethod::query()->where('is_cash', true)->firstOrFail();

        $response = $this->actingAs($manager)->post(route('expenses.store'), [
            'expense_category_id' => $category->id,
            'amount' => 2500,
            'expense_date' => now()->toDateString(),
            'description' => 'Electricity bill',
            'payment_method_id' => $method->id,
            'reference' => 'BILL-001',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('expenses', [
            'expense_category_id' => $category->id,
            'amount' => '2500.00',
            'description' => 'Electricity bill',
            'reference' => 'BILL-001',
        ]);
    }

    public function test_purchase_receive_records_payment_and_updates_due(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $supplier = Supplier::query()->create(['name' => 'Acme', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Sugar',
            'sku' => 'SUGAR-1',
            'cost_price' => 50,
            'selling_price' => 70,
            'stock_quantity' => 0,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);
        $method = PaymentMethod::query()->where('is_cash', true)->firstOrFail();

        $service = app(PurchaseService::class);
        $purchase = $service->create([
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'purchase_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 10,
                'unit_cost' => 50,
                'discount_amount' => 0,
                'tax_rate' => 0,
            ]],
        ], $manager);

        $service->receive($purchase, $manager, [[
            'payment_method_id' => $method->id,
            'amount' => 200,
            'reference' => 'PAY-1',
        ]]);

        $purchase->refresh();
        $this->assertSame('received', $purchase->status);
        $this->assertEquals(500.00, (float) $purchase->total_amount);
        $this->assertEquals(200.00, (float) $purchase->paid_amount);
        $this->assertEquals(300.00, (float) $purchase->due_amount);
        $this->assertSame('partial', $purchase->payment_status);
        $this->assertEquals(10.0, (float) $product->fresh()->stock_quantity);
    }

    public function test_sale_return_reduces_due_before_refund(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Oil',
            'sku' => 'OIL-1',
            'cost_price' => 100,
            'selling_price' => 200,
            'stock_quantity' => 10,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);

        $sale = Sale::query()->create([
            'invoice_no' => 'INV-TEST-1',
            'cashier_id' => $cashier->id,
            'status' => Sale::STATUS_COMPLETED,
            'sale_date' => now(),
            'subtotal' => 400,
            'item_discount' => 0,
            'order_discount' => 0,
            'tax_amount' => 0,
            'total_amount' => 400,
            'paid_amount' => 100,
            'change_amount' => 0,
            'due_amount' => 300,
            'payment_status' => 'partial',
        ]);

        $item = $sale->items()->create([
            'product_id' => $product->id,
            'product_name' => $product->name,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'unit_id' => $unit->id,
            'quantity' => 2,
            'unit_price' => 200,
            'gross_amount' => 400,
            'discount_amount' => 0,
            'tax_rate' => 0,
            'tax_amount' => 0,
            'net_amount' => 400,
            'line_total' => 400,
            'cost_price' => 100,
            'returned_quantity' => 0,
        ]);

        $service = app(SaleReturnService::class);
        $return = $service->create($sale, [
            'items' => [
                ['sale_item_id' => $item->id, 'quantity' => 1, 'damaged_quantity' => 0],
            ],
            'reason' => 'Customer changed mind',
        ], $cashier);

        $sale->refresh();
        // Return value is 200. Due was 300, so due is reduced first (no cash refund owed).
        $this->assertEquals(0.00, (float) $return->refund_amount);
        $this->assertEquals(100.00, (float) $sale->due_amount);
        $this->assertSame('partial', $sale->payment_status);
        $this->assertEquals(1.0, (float) $item->fresh()->returned_quantity);
        $this->assertEquals(11.0, (float) $product->fresh()->stock_quantity);
    }

    public function test_receive_calculates_weighted_average_cost_from_pre_receive_stock(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $supplier = Supplier::query()->create(['name' => 'WAC Supplier', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Rice',
            'sku' => 'RICE-1',
            'cost_price' => 100,
            'selling_price' => 150,
            'stock_quantity' => 10,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);

        $service = app(PurchaseService::class);
        $purchase = $service->create([
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'purchase_date' => now()->toDateString(),
            'items' => [[
                'product_id' => $product->id,
                'quantity' => 10,
                'unit_cost' => 200,
                'discount_amount' => 0,
                'tax_rate' => 0,
            ]],
        ], $manager);

        $service->receive($purchase, $manager);

        $product->refresh();
        $this->assertEquals(20.0, (float) $product->stock_quantity);
        $this->assertEquals(150.00, (float) $product->cost_price);
    }

    public function test_receive_applies_cumulative_weighted_average_cost(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $supplier = Supplier::query()->create(['name' => 'WAC Supplier 2', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Flour',
            'sku' => 'FLOUR-1',
            'cost_price' => 100,
            'selling_price' => 150,
            'stock_quantity' => 10,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);

        $service = app(PurchaseService::class);

        $p1 = $service->create([
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'purchase_date' => now()->toDateString(),
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 200, 'discount_amount' => 0, 'tax_rate' => 0]],
        ], $manager);
        $service->receive($p1, $manager);

        $p2 = $service->create([
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'purchase_date' => now()->toDateString(),
            'items' => [['product_id' => $product->id, 'quantity' => 20, 'unit_cost' => 180, 'discount_amount' => 0, 'tax_rate' => 0]],
        ], $manager);
        $service->receive($p2, $manager);

        $product->refresh();
        $this->assertEquals(40.0, (float) $product->stock_quantity);
        $this->assertEquals(165.00, (float) $product->cost_price); // (20*150 + 20*180)/40
    }

    public function test_receive_with_zero_existing_stock_sets_unit_cost_as_average(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $supplier = Supplier::query()->create(['name' => 'WAC Supplier 3', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Salt',
            'sku' => 'SALT-1',
            'cost_price' => 999,
            'selling_price' => 120,
            'stock_quantity' => 0,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);

        $service = app(PurchaseService::class);
        $purchase = $service->create([
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'purchase_date' => now()->toDateString(),
            'items' => [['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => 80, 'discount_amount' => 0, 'tax_rate' => 0]],
        ], $manager);
        $service->receive($purchase, $manager);

        $product->refresh();
        $this->assertEquals(5.0, (float) $product->stock_quantity);
        $this->assertEquals(80.00, (float) $product->cost_price);
    }

    public function test_receive_rejects_payment_greater_than_purchase_total(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $supplier = Supplier::query()->create(['name' => 'Pay Supplier', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Tea',
            'sku' => 'TEA-1',
            'cost_price' => 50,
            'selling_price' => 80,
            'stock_quantity' => 0,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);
        $method = PaymentMethod::query()->where('is_cash', true)->firstOrFail();
        $service = app(PurchaseService::class);
        $purchase = $service->create([
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'purchase_date' => now()->toDateString(),
            'items' => [['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => 100, 'discount_amount' => 0, 'tax_rate' => 0]],
        ], $manager);

        $this->expectException(\Illuminate\Validation\ValidationException::class);

        try {
            $service->receive($purchase, $manager, [[
                'payment_method_id' => $method->id,
                'amount' => 500,
            ]]);
        } finally {
            $purchase->refresh();
            $product->refresh();
            $this->assertSame('draft', $purchase->status);
            $this->assertEquals(0.0, (float) $product->stock_quantity);
            $this->assertSame(0, $purchase->payments()->count());
        }
    }

    public function test_purchase_payment_rejects_inactive_and_nonexistent_method(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $supplier = Supplier::query()->create(['name' => 'Pay Supplier 2', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Soap',
            'sku' => 'SOAP-1',
            'cost_price' => 50,
            'selling_price' => 80,
            'stock_quantity' => 0,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);
        $inactive = PaymentMethod::query()->create([
            'name' => 'Old Cash',
            'code' => 'old_cash',
            'type' => 'cash',
            'is_cash' => true,
            'is_active' => false,
        ]);

        $service = app(PurchaseService::class);
        $makeDraft = fn () => $service->create([
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'purchase_date' => now()->toDateString(),
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => 100, 'discount_amount' => 0, 'tax_rate' => 0]],
        ], $manager);

        $draft1 = $makeDraft();
        try {
            $service->receive($draft1, $manager, [['payment_method_id' => $inactive->id, 'amount' => 10]]);
            $this->fail('Expected inactive method validation failure.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('payments.0.payment_method_id', $e->errors());
        }
        $this->assertSame('draft', $draft1->fresh()->status);
        $this->assertSame(0, $draft1->payments()->count());

        $draft2 = $makeDraft();
        try {
            $service->receive($draft2, $manager, [['payment_method_id' => 999999, 'amount' => 10]]);
            $this->fail('Expected nonexistent method validation failure.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('payments.0.payment_method_id', $e->errors());
        }
        $this->assertSame('draft', $draft2->fresh()->status);
        $this->assertSame(0, $draft2->payments()->count());
    }

    public function test_purchase_accepts_multiple_valid_payments_within_total_and_add_payment_respects_due(): void
    {
        $this->seedBase();
        $manager = $this->makeUser(Role::MANAGER);
        $supplier = Supplier::query()->create(['name' => 'Pay Supplier 3', 'is_active' => true]);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Milk',
            'sku' => 'MILK-1',
            'cost_price' => 50,
            'selling_price' => 80,
            'stock_quantity' => 0,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);
        $cash = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $bank = PaymentMethod::query()->where('code', 'bank')->firstOrFail();

        $service = app(PurchaseService::class);
        $purchase = $service->create([
            'supplier_id' => $supplier->id,
            'status' => 'draft',
            'purchase_date' => now()->toDateString(),
            'items' => [['product_id' => $product->id, 'quantity' => 10, 'unit_cost' => 100, 'discount_amount' => 0, 'tax_rate' => 0]],
        ], $manager);

        $service->receive($purchase, $manager, [
            ['payment_method_id' => $cash->id, 'amount' => 400, 'reference' => 'C1'],
            ['payment_method_id' => $bank->id, 'amount' => 350, 'reference' => 'B1'],
        ]);

        $purchase->refresh();
        $this->assertEquals(750.00, (float) $purchase->paid_amount);
        $this->assertEquals(250.00, (float) $purchase->due_amount);
        $this->assertSame('partial', $purchase->payment_status);
        $this->assertSame(2, $purchase->payments()->count());

        $service->addPayment($purchase, ['payment_method_id' => $cash->id, 'amount' => 100], $manager);
        $purchase->refresh();
        $this->assertEquals(850.00, (float) $purchase->paid_amount);
        $this->assertEquals(150.00, (float) $purchase->due_amount);

        try {
            $service->addPayment($purchase, ['payment_method_id' => $cash->id, 'amount' => 200], $manager);
            $this->fail('Expected over-due payment to be rejected.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('amount', $e->errors());
        }

        $purchase->refresh();
        $this->assertEquals(850.00, (float) $purchase->paid_amount);
        $this->assertSame(3, $purchase->payments()->count());
    }
}
