<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id',
        'unit_id',
        'name',
        'sku',
        'barcode',
        'description',
        'image_path',
        'cost_price',
        'selling_price',
        'wholesale_price',
        'tax_rate',
        'stock_quantity',
        'min_stock_level',
        'track_expiry',
        'expiry_date',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'cost_price' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'wholesale_price' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'stock_quantity' => 'decimal:3',
        'min_stock_level' => 'decimal:3',
        'track_expiry' => 'boolean',
        'expiry_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function movements()
    {
        return $this->hasMany(InventoryMovement::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeLowStock(Builder $query): Builder
    {
        return $query->whereColumn('stock_quantity', '<=', 'min_stock_level')
            ->where('stock_quantity', '>', 0);
    }

    public function scopeOutOfStock(Builder $query): Builder
    {
        return $query->where('stock_quantity', '<=', 0);
    }

    public function isExpired(): bool
    {
        return $this->track_expiry
            && $this->expiry_date !== null
            && $this->expiry_date->lt(now()->startOfDay());
    }

    public function scopeNotExpired(Builder $query): Builder
    {
        return $query->where(function (Builder $inner) {
            $inner->where('track_expiry', false)
                ->orWhereNull('expiry_date')
                ->orWhereDate('expiry_date', '>=', now()->toDateString());
        });
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (! $term) {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\\%', '\\_'], trim($term)).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('name', 'like', $like)
                ->orWhere('sku', 'like', $like)
                ->orWhere('barcode', 'like', $like);
        });
    }

    public function isLowStock(): bool
    {
        return (float) $this->stock_quantity <= (float) $this->min_stock_level && (float) $this->stock_quantity > 0;
    }

    public function isOutOfStock(): bool
    {
        return (float) $this->stock_quantity <= 0;
    }

    public function isExpiringSoon(int $days = 30): bool
    {
        return $this->expiry_date !== null
            && $this->expiry_date->isFuture()
            && $this->expiry_date->lte(now()->addDays($days));
    }
}
