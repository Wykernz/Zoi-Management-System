<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->string('search'));

        $products = Product::with('variants')
            ->when($search !== '', function ($q) use ($search) {
                $q->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(50);

        return response()->json($products);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => ['nullable', 'uuid'],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image_url' => ['nullable', 'url:http,https', 'max:1000'],
            'is_available' => ['nullable', 'boolean'],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'uuid'],
            'variants.*.name' => ['required', 'string', 'max:100'],
            'variants.*.price' => ['required', 'numeric', 'min:0'],
            'variants.*.is_available' => ['nullable', 'boolean'],
            'variants.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        $product = DB::transaction(function () use ($data) {
            $product = Product::create([
                'id' => $data['id'] ?? (string) Str::uuid(),
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name']),
                'description' => $data['description'] ?? null,
                'image_url' => $data['image_url'] ?? null,
                'is_available' => $data['is_available'] ?? true,
                'is_archived' => false,
            ]);

            foreach ($data['variants'] as $idx => $v) {
                $product->variants()->create([
                    'id' => $v['id'] ?? (string) Str::uuid(),
                    'name' => $v['name'],
                    'price' => round((float) $v['price'], 2),
                    'is_available' => $v['is_available'] ?? true,
                    'sort_order' => $v['sort_order'] ?? ($idx + 1),
                ]);
            }

            return $product->load('variants');
        });

        return response()->json($product, 201);
    }

    public function show(Product $product): JsonResponse
    {
        return response()->json($product->load('variants'));
    }

    public function update(Request $request, Product $product): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:1000'],
            'image_url' => ['nullable', 'url:http,https', 'max:1000'],
            'is_available' => ['nullable', 'boolean'],
            'is_archived' => ['nullable', 'boolean'],
            'variants' => ['nullable', 'array', 'min:1'],
            'variants.*.id' => ['nullable', 'uuid'],
            'variants.*.name' => ['required_with:variants', 'string', 'max:100'],
            'variants.*.price' => ['required_with:variants', 'numeric', 'min:0'],
            'variants.*.is_available' => ['nullable', 'boolean'],
            'variants.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        DB::transaction(function () use ($data, $product) {
            $product->update([
                'name' => $data['name'] ?? $product->name,
                'slug' => isset($data['name']) && $data['name'] !== $product->name
                    ? $this->uniqueSlug($data['name'], $product->id)
                    : $product->slug,
                'description' => array_key_exists('description', $data) ? $data['description'] : $product->description,
                'image_url' => array_key_exists('image_url', $data) ? $data['image_url'] : $product->image_url,
                'is_available' => $data['is_available'] ?? $product->is_available,
                'is_archived' => $data['is_archived'] ?? $product->is_archived,
            ]);

            if (isset($data['variants'])) {
                $keepIds = [];
                foreach ($data['variants'] as $idx => $v) {
                    $payload = [
                        'name' => $v['name'],
                        'price' => round((float) $v['price'], 2),
                        'is_available' => $v['is_available'] ?? true,
                        'sort_order' => $v['sort_order'] ?? ($idx + 1),
                    ];

                    if (! empty($v['id'])) {
                        $existing = $product->variants()->whereKey($v['id'])->first();
                        if ($existing) {
                            $existing->update($payload);
                            $keepIds[] = $existing->id;

                            continue;
                        }
                    }

                    $created = $product->variants()->create(array_merge($payload, ['id' => $v['id'] ?? (string) Str::uuid()]));
                    $keepIds[] = $created->id;
                }

                $product->variants()->whereNotIn('id', $keepIds)->get()->each->delete();
            }
        });

        return response()->json($product->fresh('variants'));
    }

    public function destroy(Product $product): JsonResponse
    {
        DB::transaction(function () use ($product) {
            $product->variants()->get()->each->delete();
            $product->delete();
        });

        return response()->json(['message' => 'Product deleted.', 'id' => $product->id]);
    }

    private function uniqueSlug(string $name, ?string $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        $counter = 2;

        while (
            Product::withTrashed()
                ->where('slug', $slug)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }
}
