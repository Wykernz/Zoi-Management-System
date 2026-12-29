<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'category' => $this->category,
            'description' => $this->description,
            'cost_price' => $this->cost_price,
            'image_url' => $this->image_url,
            'is_available' => (bool) $this->is_available,
            'is_archived' => (bool) $this->is_archived,
            'variants' => $this->whenLoaded('variants', fn () => $this->variants->map(fn ($v) => [
                'id' => $v->id,
                'product_id' => $v->product_id,
                'name' => $v->name,
                'price' => $v->price,
                'is_available' => (bool) $v->is_available,
                'sort_order' => (int) $v->sort_order,
                'created_at' => $v->created_at?->toIso8601ZuluString(),
                'updated_at' => $v->updated_at?->toIso8601ZuluString(),
                'deleted_at' => $v->deleted_at?->toIso8601ZuluString(),
            ])->values()),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
            'deleted_at' => $this->deleted_at?->toIso8601ZuluString(),
        ];
    }
}
