<?php

namespace App\Http\Controllers;

use App\Http\Requests\CloseShiftRequest;
use App\Http\Requests\OpenShiftRequest;
use App\Http\Requests\PayoutRequest;
use App\Models\CashierShift;
use App\Services\ShiftService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ShiftController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $canManage = $user->hasPermission('shifts.manage');

        $query = CashierShift::query()
            ->with('user:id,name')
            ->when(! $canManage, fn ($q) => $q->where('user_id', $user->id))
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->query('from'), fn ($q, $from) => $q->whereDate('opened_at', '>=', $from))
            ->when($request->query('to'), fn ($q, $to) => $q->whereDate('opened_at', '<=', $to));

        return Inertia::render('Shifts/Index', [
            'shift' => CashierShift::query()
                ->where('user_id', $user->id)
                ->where('status', CashierShift::STATUS_OPEN)
                ->latest('opened_at')
                ->first(),
            'shifts' => $query->latest('opened_at')->paginate(15)->withQueryString()->through(fn (CashierShift $shift) => [
                'id' => $shift->id,
                'cashier' => $shift->user?->name,
                'opened_at' => $shift->opened_at?->toIso8601String(),
                'closed_at' => $shift->closed_at?->toIso8601String(),
                'opening_cash' => (float) $shift->opening_cash,
                'expected_cash' => (float) $shift->expected_cash,
                'actual_cash' => $shift->actual_cash !== null ? (float) $shift->actual_cash : null,
                'difference' => $shift->difference !== null ? (float) $shift->difference : null,
                'cash_sales' => (float) $shift->cash_sales,
                'cash_refunds' => (float) $shift->cash_refunds,
                'cash_payouts' => (float) $shift->cash_payouts,
                'total_sales' => (float) $shift->total_sales,
                'status' => $shift->status,
                'notes' => $shift->notes,
            ]),
            'filters' => [
                'status' => $request->query('status', ''),
                'from' => $request->query('from', ''),
                'to' => $request->query('to', ''),
            ],
            'canOpen' => $user->hasPermission('shifts.open'),
            'canManage' => $canManage,
        ]);
    }

    public function show(Request $request, CashierShift $shift): Response
    {
        $user = $request->user();

        if (! $user->hasPermission('shifts.manage') && (int) $shift->user_id !== (int) $user->id) {
            abort(403, 'You can only view your own shifts.');
        }

        $shift->load([
            'user:id,name',
            'cashMovements.paymentMethod:id,name',
            'sales' => fn ($q) => $q->latest('sale_date')->limit(100),
            'saleReturns' => fn ($q) => $q->latest('returned_at')->limit(50),
        ]);

        return Inertia::render('Shifts/Show', [
            'shift' => [
                'id' => $shift->id,
                'cashier' => $shift->user?->name,
                'opened_at' => $shift->opened_at?->toIso8601String(),
                'closed_at' => $shift->closed_at?->toIso8601String(),
                'opening_cash' => (float) $shift->opening_cash,
                'cash_sales' => (float) $shift->cash_sales,
                'cash_refunds' => (float) $shift->cash_refunds,
                'cash_payouts' => (float) $shift->cash_payouts,
                'total_sales' => (float) $shift->total_sales,
                'expected_cash' => (float) $shift->expected_cash,
                'actual_cash' => $shift->actual_cash !== null ? (float) $shift->actual_cash : null,
                'difference' => $shift->difference !== null ? (float) $shift->difference : null,
                'status' => $shift->status,
                'notes' => $shift->notes,
            ],
            'movements' => $shift->cashMovements->map(fn ($movement) => [
                'id' => $movement->id,
                'type' => $movement->type,
                'amount' => (float) $movement->amount,
                'method' => $movement->paymentMethod?->name,
                'description' => $movement->description,
                'created_at' => $movement->created_at?->toIso8601String(),
            ]),
            'sales' => $shift->sales->map(fn ($sale) => [
                'id' => $sale->id,
                'invoice_no' => $sale->invoice_no,
                'total_amount' => (float) $sale->total_amount,
                'payment_status' => $sale->payment_status,
                'sale_date' => $sale->sale_date?->toIso8601String(),
            ]),
            'returns' => $shift->saleReturns->map(fn ($return) => [
                'id' => $return->id,
                'return_no' => $return->return_no,
                'refund_amount' => (float) $return->refund_amount,
                'returned_at' => $return->returned_at?->toIso8601String(),
            ]),
            'canClose' => $shift->status === CashierShift::STATUS_OPEN
                && ($user->hasPermission('shifts.manage') || ((int) $shift->user_id === (int) $user->id && $user->hasPermission('shifts.close'))),
            'canPayout' => $shift->status === CashierShift::STATUS_OPEN
                && ($user->hasPermission('shifts.manage') || ((int) $shift->user_id === (int) $user->id && $user->hasPermission('shifts.payout'))),
        ]);
    }

    public function open(OpenShiftRequest $request, ShiftService $shifts)
    {
        $shift = $shifts->open($request->user()->id, (float) $request->input('opening_cash'), $request->input('notes'));

        return redirect()->route('shifts.show', $shift)->with('success', 'Cash shift opened.');
    }

    public function close(CloseShiftRequest $request, CashierShift $shift, ShiftService $shifts)
    {
        $shifts->close($shift, (float) $request->input('actual_cash'), $request->input('notes'), $request->user()->id);

        return redirect()->route('shifts.show', $shift)->with('success', 'Cash shift closed.');
    }

    public function payout(PayoutRequest $request, CashierShift $shift, ShiftService $shifts)
    {
        $user = $request->user();

        if (! $user->hasPermission('shifts.manage') && (int) $shift->user_id !== (int) $user->id) {
            abort(403, 'You can only record payouts on your own shift.');
        }

        $shifts->recordPayout(
            $shift,
            (float) $request->input('amount'),
            $request->string('description')->toString(),
            $user->id,
            $request->integer('payment_method_id') ?: null
        );

        return back()->with('success', 'Cash payout recorded.');
    }
}
