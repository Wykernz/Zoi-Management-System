<?php

namespace App\Models;

use App\Enums\FulfillmentCheckStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FulfillmentCheck extends Model
{
    protected $fillable = [
        'order_id',
        'order_item_id',
        'checked_by',
        'quantity_verified',
        'quantity_missing',
        'quantity_damaged',
        'quantity_rejected',
        'check_status',
        'is_exception',
        'exception_approved_by',
        'exception_reason',
        'remarks',
        'checked_at',
    ];

    protected function casts(): array
    {
        return [
            'check_status' => FulfillmentCheckStatus::class,
            'quantity_verified' => 'integer',
            'quantity_missing' => 'integer',
            'quantity_damaged' => 'integer',
            'quantity_rejected' => 'integer',
            'is_exception' => 'boolean',
            'checked_at' => 'datetime',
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

    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function exceptionApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'exception_approved_by');
    }
}
