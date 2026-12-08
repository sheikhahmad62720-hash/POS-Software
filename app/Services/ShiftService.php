<?php

namespace App\Services;

use App\Models\CashierShift;
use App\Models\CashMovement;
use App\Models\PaymentMethod;
use App\Models\Sale;
use App\Models\SaleReturn;
use Illuminate\Support\Facades\DB;

class ShiftService
{
    public function __construct(private readonly SettingService $settings)
    {
    }

    public function activeShiftFor(int $userId): ?CashierShift
    {
        return CashierShift::query()
            ->where('user_id', $userId)
            ->where('status', CashierShift::STATUS_OPEN)
            ->latest('opened_at')
            ->first();
    }

    public function open(int $userId, float $openingCash, ?string $notes = null): CashierShift
    {
        return DB::transaction(function () use ($userId, $openingCash, $notes) {
            $existing = CashierShift::query()
                ->where('user_id', $userId)
                ->where('status', CashierShift::STATUS_OPEN)
                ->lockForUpdate()
                ->exists();

            if ($existing) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'opening_cash' => 'You already have an open shift. Close it before opening a new one.',
                ]);
            }

            $shift = CashierShift::query()->create([
                'user_id' => $userId,
                'opened_at' => now(),
                'opening_cash' => round($openingCash, 2),
                'expected_cash' => round($openingCash, 2),
                'status' => CashierShift::STATUS_OPEN,
                'notes' => $notes,
            ]);

            CashMovement::query()->create([
                'shift_id' => $shift->id,
                'user_id' => $userId,
                'type' => CashMovement::TYPE_OPENING,
                'amount' => round($openingCash, 2),
                'description' => 'Opening cash float',
            ]);

            return $shift;
        });
    }

    public function close(CashierShift $shift, float $actualCash, ?string $notes = null, ?int $userId = null): CashierShift
    {
        return DB::transaction(function () use ($shift, $actualCash, $notes, $userId) {
            /** @var CashierShift $locked */
            $locked = CashierShift::query()->lockForUpdate()->findOrFail($shift->id);

            if ($locked->status !== CashierShift::STATUS_OPEN) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'actual_cash' => 'This shift is already closed.',
                ]);
            }

            $this->recalculate($locked);

            $expected = (float) $locked->expected_cash;
            $actual = round($actualCash, 2);

            $locked->update([
                'closed_at' => now(),
                'actual_cash' => $actual,
                'difference' => round($actual - $expected, 2),
                'status' => CashierShift::STATUS_CLOSED,
                'notes' => $notes ?? $locked->notes,
            ]);

            return $locked->fresh();
        });
    }

    public function recordPayout(CashierShift $shift, float $amount, string $description, int $userId, ?int $paymentMethodId = null): CashMovement
    {
        if ($amount <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'amount' => 'Payout amount must be greater than zero.',
            ]);
        }

        $method = null;

        if (! empty($paymentMethodId)) {
            $method = PaymentMethod::query()
                ->where('id', $paymentMethodId)
                ->where('is_active', true)
                ->first();

            if (! $method) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'payment_method_id' => 'Selected payment method is invalid or inactive.',
                ]);
            }

            if (! $method->is_cash) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'payment_method_id' => 'Payouts must use an active cash payment method.',
                ]);
            }
        } else {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payment_method_id' => 'Select a cash payment method for the payout.',
            ]);
        }

        return DB::transaction(function () use ($shift, $amount, $description, $userId, $method) {
            /** @var CashierShift $locked */
            $locked = CashierShift::query()->lockForUpdate()->findOrFail($shift->id);

            if ($locked->status !== CashierShift::STATUS_OPEN) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'amount' => 'Cannot record a payout on a closed shift.',
                ]);
            }

            $movement = CashMovement::query()->create([
                'shift_id' => $locked->id,
                'user_id' => $userId,
                'type' => CashMovement::TYPE_PAYOUT,
                'amount' => -round($amount, 2),
                'payment_method_id' => $method->id,
                'description' => $description,
            ]);

            $this->recalculate($locked);

            return $movement;
        });
    }

    /**
     * Recalculate shift totals from the immutable cash movement ledger.
     * Expected Closing Cash = Opening + Cash Sales - Cash Refunds - Cash Payouts.
     */
    public function recalculate(CashierShift $shift): void
    {
        $cashSales = (float) $shift->cashMovements()->where('type', CashMovement::TYPE_SALE)->sum('amount');
        $cashRefunds = abs((float) $shift->cashMovements()->where('type', CashMovement::TYPE_REFUND)->sum('amount'));
        $cashPayouts = abs((float) $shift->cashMovements()->where('type', CashMovement::TYPE_PAYOUT)->sum('amount'));
        $totalSales = (float) $shift->sales()->where('status', Sale::STATUS_COMPLETED)->sum('total_amount');

        $shift->cash_sales = round($cashSales, 2);
        $shift->cash_refunds = round($cashRefunds, 2);
        $shift->cash_payouts = round($cashPayouts, 2);
        $shift->total_sales = round($totalSales, 2);
        $shift->expected_cash = round((float) $shift->opening_cash + $cashSales - $cashRefunds - $cashPayouts, 2);
        $shift->save();
    }

    public function recordCashSale(CashierShift $shift, Sale $sale, PaymentMethod $method, float $amount, int $userId): void
    {
        CashMovement::query()->create([
            'shift_id' => $shift->id,
            'user_id' => $userId,
            'type' => CashMovement::TYPE_SALE,
            'amount' => round($amount, 2),
            'payment_method_id' => $method->id,
            'reference_type' => Sale::class,
            'reference_id' => $sale->id,
            'description' => "Cash sale {$sale->invoice_no}",
        ]);

        $this->recalculate($shift);
    }

    /**
     * Record a generic signed cash movement (used for voids and corrections)
     * against an open shift and refresh the expected cash total.
     */
    public function recordCashAdjustment(
        CashierShift $shift,
        float $signedAmount,
        string $type,
        string $description,
        int $userId,
        ?string $referenceType = null,
        ?int $referenceId = null,
        ?int $paymentMethodId = null,
    ): CashMovement {
        $movement = CashMovement::query()->create([
            'shift_id' => $shift->id,
            'user_id' => $userId,
            'type' => $type,
            'amount' => round($signedAmount, 2),
            'payment_method_id' => $paymentMethodId,
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'description' => $description,
        ]);

        $this->recalculate($shift);

        return $movement;
    }

    public function recordCashRefund(CashierShift $shift, SaleReturn $return, float $amount, int $userId): void
    {
        CashMovement::query()->create([
            'shift_id' => $shift->id,
            'user_id' => $userId,
            'type' => CashMovement::TYPE_REFUND,
            'amount' => -round($amount, 2),
            'payment_method_id' => $return->refund_method_id,
            'reference_type' => SaleReturn::class,
            'reference_id' => $return->id,
            'description' => "Refund {$return->return_no}",
        ]);

        $this->recalculate($shift);
    }
}
