<?php

namespace Tests\Feature;

use App\Models\CashierShift;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\Unit;
use App\Services\SaleService;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ShiftTest extends TestCase
{
    public function test_cashier_can_open_shift(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);

        $response = $this->actingAs($cashier)->post(route('shifts.open'), [
            'opening_cash' => 1500,
            'notes' => 'Morning float',
        ]);

        $shift = CashierShift::query()->firstOrFail();
        $response->assertRedirect(route('shifts.show', $shift));

        $this->assertSame($cashier->id, $shift->user_id);
        $this->assertEquals(1500.00, (float) $shift->opening_cash);
        $this->assertEquals(1500.00, (float) $shift->expected_cash);
        $this->assertSame('open', $shift->status);
    }

    public function test_cashier_cannot_open_second_shift_while_one_is_open(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);

        $this->actingAs($cashier)->post(route('shifts.open'), ['opening_cash' => 1000])->assertRedirect();
        $response = $this->actingAs($cashier)->post(route('shifts.open'), ['opening_cash' => 500]);

        $response->assertSessionHasErrors();
        $this->assertCount(1, CashierShift::query()->where('user_id', $cashier->id)->get());
    }

    public function test_cashier_can_close_own_shift(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);

        $shift = CashierShift::query()->create([
            'user_id' => $cashier->id,
            'opening_cash' => 1000,
            'expected_cash' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $response = $this->actingAs($cashier)->post(route('shifts.close', $shift), [
            'actual_cash' => 980,
            'notes' => 'Short by 20',
        ]);

        $response->assertRedirect(route('shifts.show', $shift));
        $shift->refresh();

        $this->assertSame('closed', $shift->status);
        $this->assertEquals(980.00, (float) $shift->actual_cash);
        $this->assertEquals(-20.00, (float) $shift->difference);
        $this->assertNotNull($shift->closed_at);
    }

    public function test_cashier_cannot_close_another_users_shift(): void
    {
        $this->seedBase();
        $cashierA = $this->makeUser(Role::CASHIER, ['email' => 'a@example.com']);
        $cashierB = $this->makeUser(Role::CASHIER, ['email' => 'b@example.com']);

        $shift = CashierShift::query()->create([
            'user_id' => $cashierA->id,
            'opening_cash' => 1000,
            'expected_cash' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $this->actingAs($cashierB)
            ->post(route('shifts.close', $shift), ['actual_cash' => 1000])
            ->assertForbidden();

        $this->assertSame('open', $shift->fresh()->status);
    }

    public function test_payout_requires_active_cash_payment_method(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $payoutPermission = \App\Models\Permission::query()->where('slug', 'shifts.payout')->firstOrFail();
        $cashier->permissionOverrides()->syncWithoutDetaching([$payoutPermission->id => ['effect' => 'allow']]);
        $cashier->forgetPermissionCache();

        $shift = CashierShift::query()->create([
            'user_id' => $cashier->id,
            'opening_cash' => 1000,
            'expected_cash' => 1000,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $cash = PaymentMethod::query()->where('code', 'cash')->firstOrFail();
        $bank = PaymentMethod::query()->where('code', 'bank')->firstOrFail();
        $inactiveCash = PaymentMethod::query()->create([
            'name' => 'Old Cash',
            'code' => 'old_cash',
            'type' => 'cash',
            'is_cash' => true,
            'is_active' => false,
        ]);

        // Active cash method accepted.
        $this->actingAs($cashier)->post(route('shifts.payout', $shift), [
            'amount' => 100,
            'description' => 'Petty cash',
            'payment_method_id' => $cash->id,
        ])->assertRedirect();

        $shift->refresh();
        $this->assertEquals(900.00, (float) $shift->expected_cash);
        $this->assertDatabaseHas('cash_movements', [
            'shift_id' => $shift->id,
            'type' => 'payout',
            'payment_method_id' => $cash->id,
        ]);

        // Inactive method rejected.
        $this->actingAs($cashier)->post(route('shifts.payout', $shift), [
            'amount' => 50,
            'description' => 'Bad',
            'payment_method_id' => $inactiveCash->id,
        ])->assertSessionHasErrors('payment_method_id');

        // Non-cash method rejected.
        $this->actingAs($cashier)->post(route('shifts.payout', $shift), [
            'amount' => 50,
            'description' => 'Bank payout',
            'payment_method_id' => $bank->id,
        ])->assertSessionHasErrors('payment_method_id');

        // Missing method rejected.
        $this->actingAs($cashier)->post(route('shifts.payout', $shift), [
            'amount' => 50,
            'description' => 'Missing',
        ])->assertSessionHasErrors('payment_method_id');

        $this->assertCount(1, $shift->fresh()->cashMovements()->where('type', 'payout')->get());
    }

    public function test_voiding_cash_sale_after_shift_close_is_blocked_but_open_shift_records_adjustment(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Bread',
            'sku' => 'BREAD-1',
            'cost_price' => 50,
            'selling_price' => 100,
            'stock_quantity' => 10,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);
        $cash = PaymentMethod::query()->where('is_cash', true)->firstOrFail();

        $shift = CashierShift::query()->create([
            'user_id' => $cashier->id,
            'opening_cash' => 500,
            'expected_cash' => 500,
            'status' => 'open',
            'opened_at' => now(),
        ]);

        $service = app(SaleService::class);
        $sale = $service->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'discount' => 0]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => 100]],
            'idempotency_key' => 'void-open-1',
        ], $cashier);

        $shift->refresh();
        $this->assertEquals(600.00, (float) $shift->expected_cash);

        $service->void($sale, $cashier, 'Customer cancelled');

        $sale->refresh();
        $shift->refresh();
        $product->refresh();
        $this->assertSame(Sale::STATUS_VOIDED, $sale->status);
        $this->assertEquals(10.0, (float) $product->stock_quantity);
        $this->assertEquals(500.00, (float) $shift->expected_cash);
        $this->assertDatabaseHas('cash_movements', [
            'shift_id' => $shift->id,
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'type' => 'refund',
        ]);

        // Now a cash sale whose shift is closed: void must be blocked.
        $shift->update(['status' => 'closed', 'closed_at' => now(), 'actual_cash' => 500, 'difference' => 0]);

        $shift2 = CashierShift::query()->create([
            'user_id' => $cashier->id,
            'opening_cash' => 0,
            'expected_cash' => 0,
            'status' => 'open',
            'opened_at' => now(),
        ]);
        $sale2 = $service->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'discount' => 0]],
            'payments' => [['payment_method_id' => $cash->id, 'amount' => 100]],
            'idempotency_key' => 'void-closed-1',
        ], $cashier);
        $this->assertSame($shift2->id, $sale2->fresh()->shift_id);
        $shift2->update(['status' => 'closed', 'closed_at' => now(), 'actual_cash' => 100, 'difference' => 0]);

        try {
            $service->void($sale2, $cashier, 'Too late');
            $this->fail('Expected closed-shift void to be rejected.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sale', $e->errors());
        }

        $sale2->refresh();
        $product->refresh();
        $this->assertSame(Sale::STATUS_COMPLETED, $sale2->status);
        $this->assertEquals(9.0, (float) $product->stock_quantity); // not restocked
        $this->assertCount(0, $shift2->fresh()->cashMovements()->where('reference_id', $sale2->id)->where('type', 'refund')->get());
    }

    public function test_non_cash_sale_void_is_not_blocked_by_closed_shift_and_return_restriction_remains(): void
    {
        $this->seedBase();
        $cashier = $this->makeUser(Role::CASHIER);
        $unit = Unit::query()->create(['name' => 'Piece', 'short_name' => 'pc', 'is_active' => true]);
        $product = Product::query()->create([
            'unit_id' => $unit->id,
            'name' => 'Juice',
            'sku' => 'JUICE-1',
            'cost_price' => 50,
            'selling_price' => 100,
            'stock_quantity' => 10,
            'min_stock_level' => 0,
            'is_active' => true,
        ]);
        $bank = PaymentMethod::query()->where('code', 'bank')->firstOrFail();

        $service = app(SaleService::class);
        $sale = $service->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'discount' => 0]],
            'payments' => [['payment_method_id' => $bank->id, 'amount' => 100, 'reference' => 'TXN-1']],
            'idempotency_key' => 'void-noncash-1',
        ], $cashier);

        // No shift at all; non-cash sale should still void.
        $service->void($sale, $cashier, 'Bank reversal');
        $sale->refresh();
        $product->refresh();
        $this->assertSame(Sale::STATUS_VOIDED, $sale->status);
        $this->assertEquals(10.0, (float) $product->stock_quantity);

        // Existing completed-return restriction remains intact.
        $sale2 = $service->checkout([
            'items' => [['product_id' => $product->id, 'quantity' => 1, 'discount' => 0]],
            'payments' => [['payment_method_id' => $bank->id, 'amount' => 100, 'reference' => 'TXN-2']],
            'idempotency_key' => 'void-returned-1',
        ], $cashier);
        $sale2->returns()->create([
            'return_no' => 'RET-TEST-1',
            'created_by' => $cashier->id,
            'status' => 'completed',
            'subtotal' => 100,
            'tax_amount' => 0,
            'refund_amount' => 0,
            'returned_at' => now(),
        ]);

        try {
            $service->void($sale2, $cashier, 'Should fail');
            $this->fail('Expected return restriction.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sale', $e->errors());
        }
        $this->assertSame(Sale::STATUS_COMPLETED, $sale2->fresh()->status);
    }
}
