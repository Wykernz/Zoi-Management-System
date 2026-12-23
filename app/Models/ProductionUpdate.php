<?php

namespace App\Models;

use App\Enums\ProductionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProductionUpdate extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'production_task_id',
        'user_id',
        'previous_status',
        'new_status',
        'quantity_started_delta',
        'quantity_completed_delta',
        'quantity_rejected_delta',
        'remarks',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'previous_status' => ProductionStatus::class,
            'new_status' => ProductionStatus::class,
            'quantity_started_delta' => 'integer',
            'quantity_completed_delta' => 'integer',
            'quantity_rejected_delta' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(ProductionTask::class, 'production_task_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
