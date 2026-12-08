<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'invoice_no',
        'idempotency_key',
        'customer_id',
        'cashier_id',
        'shift_id',
        'status',
        'sale_date',
        'subtotal',
        'item_discount',
        'order_discount',
        'tax_amount',
        'total_amount',
        'paid_amount',
        'change_amount',
        'due_amount',
        'payment_status',
        'notes',
    ];

    protected $casts = [
        'sale_date' => 'datetime',
        'subtotal' => 'decimal:2',
        'item_discount' => 'decimal:2',
        'order_discount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'change_amount' => 'decimal:2',
        'due_amount' => 'decimal:2',
    ];

    public function items()
    {
        return $this->hasMany(SaleItem::class);
    }

    public function payments()
    {
        return $this->hasMany(SalePayment::class);
    }

    public function returns()
    {
        return $this->hasMany(SaleReturn::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function cashier()
    {
        return $this->belongsTo(User::class, 'cashier_id');
    }

    public function shift()
    {
        return $this->belongsTo(CashierShift::class, 'shift_id');
    }

    public function netRevenue(): float
    {
        return round((float) $this->total_amount - (float) $this->tax_amount, 2);
    }

    public function costOfGoods(): float
    {
        return round($this->items->sum(fn (SaleItem $item) => (float) $item->cost_price * (float) $item->quantity), 2);
    }
}
