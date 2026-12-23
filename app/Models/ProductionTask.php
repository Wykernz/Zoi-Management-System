<?php

namespace App\Models;

use App\Enums\ProductionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductionTask extends Model
{
    protected $fillable = [
        'order_id',
        'order_item_id',
        'assigned_to',
        'status',
        'quantity_required',
        'quantity_started',
        'quantity_completed',
        'quantity_rejected',
        'due_date',
        'started_at',
        'completed_at',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'status' => ProductionStatus::class,
            'quantity_required' => 'integer',
            'quantity_started' => 'integer',
            'quantity_completed' => 'integer',
            'quantity_rejected' => 'integer',
            'due_date' => 'date',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(ProductionUpdate::class)->latest('created_at');
    }

    /**
     * Good units still remaining to be completed by the kitchen.
     */
    public function remainingQuantity(): int
    {
        return max(0, $this->quantity_required - $this->quantity_completed);
    }
}
