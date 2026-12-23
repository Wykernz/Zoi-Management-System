<?php

namespace App\Models;

use App\Enums\FulfillmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Order extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'order_reference',
        'customer_id',
        'created_by',
        'fulfillment_type',
        'requested_date',
        'requested_time',
        'status',
        'payment_status',
        'fulfillment_status',
        'subtotal_amount',
        'discount_amount',
        'discount_reason',
        'discount_approved_by',
        'delivery_fee',
        'total_amount',
        'amount_paid',
        'special_instructions',
        'confirmed_by',
        'confirmed_at',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'fulfillment_type' => FulfillmentType::class,
            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'fulfillment_status' => FulfillmentStatus::class,
            'requested_date' => 'date',
            'subtotal_amount' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'confirmed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function discountApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_approved_by');
    }

    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function productionTasks(): HasMany
    {
        return $this->hasMany(ProductionTask::class);
    }

    public function fulfillmentChecks(): HasMany
    {
        return $this->hasMany(FulfillmentCheck::class);
    }

    public function fulfillmentSteps(): HasMany
    {
        return $this->hasMany(OrderFulfillmentStep::class)->orderBy('sort_order');
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function activityLogs(): MorphMany
    {
        return $this->morphMany(ActivityLog::class, 'subject');
    }

    /**
     * Calculate checklist completion percentage (0..100) using eager-loaded steps when available.
     */
    public function fulfillmentProgressPercent(): int
    {
        $steps = $this->relationLoaded('fulfillmentSteps')
            ? $this->fulfillmentSteps
            : $this->fulfillmentSteps()->get();

        $total = $steps->count();
        if ($total === 0) {
            return $this->status === OrderStatus::Completed ? 100 : 0;
        }

        $completed = $steps->where('is_completed', true)->count();

        return (int) round(($completed / $total) * 100);
    }

    /**
     * Calculate unpaid remaining balance safely (never negative).
     */
    public function remainingBalance(): float
    {
        return max(0.0, round((float) $this->total_amount - (float) $this->amount_paid, 2));
    }
}
