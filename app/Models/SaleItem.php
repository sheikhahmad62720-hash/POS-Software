<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id',
        'product_id',
        'product_name',
        'sku',
        'barcode',
        'unit_id',
        'quantity',
        'unit_price',
        'gross_amount',
        'discount_amount',
        'tax_rate',
        'tax_amount',
        'net_amount',
        'line_total',
        'cost_price',
        'returned_quantity',
    ];

    protected $casts = [
        'quantity' => 'decimal:3',
        'unit_price' => 'decimal:2',
        'gross_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'line_total' => 'decimal:2',
        'cost_price' => 'decimal:2',
        'returned_quantity' => 'decimal:3',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function returnableQuantity(): float
    {
        return max(0, round((float) $this->quantity - (float) $this->returned_quantity, 3));
    }
}
