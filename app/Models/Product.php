<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'description',
        'image_path',
        'image_data',
        'image_mime',
        'is_available',
        'is_archived',
    ];

    protected function casts(): array
    {
        return [
            'is_available' => 'boolean',
            'is_archived' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort_order');
    }

    public function orderItems(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function scopeNotArchived(Builder $query): Builder
    {
        return $query->where('is_archived', false);
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('is_archived', false)->where('is_available', true);
    }

    /**
     * Resolve a persistent display URL for the product photo:
     * 1) External image URL (0 DB storage)
     * 2) Database-persisted compressed image route (survives Wasmer Edge restarts)
     * 3) Legacy local storage path
     */
    public function imageUrl(): ?string
    {
        if ($this->image_path && Str::startsWith($this->image_path, ['http://', 'https://'])) {
            return $this->image_path;
        }

        if (! empty($this->image_data)) {
            return route('products.image', [
                'product' => $this->id,
                'v' => $this->updated_at?->timestamp ?? 1,
            ]);
        }

        if ($this->image_path) {
            return Storage::url($this->image_path);
        }

        return null;
    }
}
