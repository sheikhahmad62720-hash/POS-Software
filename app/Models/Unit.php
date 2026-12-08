<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    protected $fillable = ['name', 'short_name', 'base_unit_id', 'conversion_factor', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
        'conversion_factor' => 'decimal:4',
    ];

    public function baseUnit()
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    /**
     * Multiply a quantity in this unit to its base-unit quantity.
     */
    public function toBase(float $quantity): float
    {
        return round($quantity * (float) $this->conversion_factor, 4);
    }
}
