<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'phone',
        'email',
        'address',
        'opening_balance',
        'credit_limit',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'opening_balance' => 'decimal:2',
        'credit_limit' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function payments()
    {
        return $this->hasMany(CustomerPayment::class);
    }

    public function returns()
    {
        return $this->hasMany(SaleReturn::class);
    }

    public function outstandingBalance(): float
    {
        $due = $this->sales()->where('status', 'completed')->sum('due_amount');
        $paid = $this->payments()->sum('amount');

        return round((float) $this->opening_balance + (float) $due - (float) $paid, 2);
    }

    public function availableCredit(): float
    {
        return round((float) $this->credit_limit - $this->outstandingBalance(), 2);
    }
}
