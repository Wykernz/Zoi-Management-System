<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Delivery extends Model
{
    protected $fillable = [
        'order_id',
        'method',
        'recipient_name',
        'recipient_phone',
        'delivery_address',
        'scheduled_date',
        'scheduled_time',
        'assigned_to',
        'status',
        'attempt_count',
        'dispatched_at',
        'confirmed_by',
        'confirmed_at',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'method' => FulfillmentType::class,
            'status' => DeliveryStatus::class,
            'scheduled_date' => 'date',
            'attempt_count' => 'integer',
            'dispatched_at' => 'datetime',
            'confirmed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
