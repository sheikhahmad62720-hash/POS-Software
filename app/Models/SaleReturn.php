<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleReturn extends Model
{
    protected $fillable = [
        'return_no',
        'sale_id',
        'customer_id',
        'created_by',
        'shift_id',
        'refund_method_id',
        'subtotal',
        'tax_amount',
        'refund_amount',
        'reason',
        'status',
        'returned_at',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'refund_amount' => 'decimal:2',
        'returned_at' => 'datetime',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function items()
    {
        return $this->hasMany(SaleReturnItem::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function refundMethod()
    {
        return $this->belongsTo(PaymentMethod::class, 'refund_method_id');
    }
}
