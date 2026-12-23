<?php

namespace App\Models;

use App\Enums\OrderStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Customer extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'phone',
        'email',
        'address',
        'notes',
    ];

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Sum total purchases from all non-cancelled orders.
     */
    public function totalPurchases(): float
    {
        return (float) $this->orders()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->sum('total_amount');
    }
}
