<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class OrderItem extends Model
{
    protected $fillable = [
        'order_id',
        'product_id',
        'product_variant_id',
        'product_name_snapshot',
        'variant_name_snapshot',
        'unit_price',
        'quantity',
        'line_total',
        'special_instructions',
    ];

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'quantity' => 'integer',
            'line_total' => 'decimal:2',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id')->withTrashed();
    }

    public function productionTask(): HasOne
    {
        return $this->hasOne(ProductionTask::class);
    }

    public function fulfillmentChecks(): HasMany
    {
        return $this->hasMany(FulfillmentCheck::class);
    }

    /**
     * Total good units verified across all fulfillment checks for this item.
     */
    public function verifiedQuantity(): int
    {
        if ($this->relationLoaded('fulfillmentChecks')) {
            return (int) $this->fulfillmentChecks->sum('quantity_verified');
        }

        return (int) $this->fulfillmentChecks()->sum('quantity_verified');
    }

    /**
     * Remaining ordered units still needing fulfillment verification.
     */
    public function remainingToVerify(): int
    {
        return max(0, $this->quantity - $this->verifiedQuantity());
    }
}
