<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->string('search'));
        $category = trim((string) $request->string('category'));
        $useCursor = $request->has('cursor');

        $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';

        if ($useCursor) {
            $cursorProducts = Product::with('variants')
                ->when($search !== '', function ($q) use ($search, $likeOp) {
                    $q->where(function ($sub) use ($search, $likeOp) {
                        $sub->where('name', $likeOp, "%{$search}%")
                            ->orWhere('description', $likeOp, "%{$search}%")
                            ->orWhere('category', $likeOp, "%{$search}%");
                    });
                })
                ->when($category !== '' && strtolower($category) !== 'all', function ($q) use ($category) {
                    $q->where('category', $category);
                })
                ->orderBy('name')
                ->orderBy('id')
                ->cursorPaginate(50);

            return ProductResource::collection($cursorProducts)
                ->response()
                ->header('Cache-Control', 'private, max-age=15');
        }

        $isUnfilteredFirstPage = $search === ''
            && ($category === '' || strtolower($category) === 'all')
            && (int) $request->integer('page', 1) === 1;

        if ($isUnfilteredFirstPage) {
            $version = (int) Cache::get('products_catalog_v', 1);
            $payload = Cache::remember("products_catalog_p1_v{$version}", 60, function () {
                $products = Product::with('variants')->orderBy('name')->paginate(50);

                return ProductResource::collection($products)->response()->getData(true);
            });

            return response()->json($payload)->header('Cache-Control', 'private, max-age=15');
        }

        $products = Product::with('variants')
            ->when($search !== '', function ($q) use ($search, $likeOp) {
                $q->where(function ($sub) use ($search, $likeOp) {
                    $sub->where('name', $likeOp, "%{$search}%")
                        ->orWhere('description', $likeOp, "%{$search}%")
                        ->orWhere('category', $likeOp, "%{$search}%");
                });
            })
            ->when($category !== '' && strtolower($category) !== 'all', function ($q) use ($category) {
                $q->where('category', $category);
            })
            ->orderBy('name')
            ->paginate(50);

        return ProductResource::collection($products)
            ->response()
            ->header('Cache-Control', 'private, max-age=15');
    }

    public function store(StoreProductRequest $request): JsonResponse
    {
        $data = $request->validated();

        $product = DB::transaction(function () use ($data) {
            $product = Product::create([
                'id' => $data['id'] ?? (string) Str::uuid(),
                'name' => $data['name'],
                'slug' => $this->uniqueSlug($data['name']),
                'category' => isset($data['category']) && trim((string) $data['category']) !== ''
                    ? trim((string) $data['category'])
                    : null,
                'description' => $data['description'] ?? null,
                'cost_price' => isset($data['cost_price']) && $data['cost_price'] !== ''
                    ? round((float) $data['cost_price'], 2)
                    : null,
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

        $this->bumpCatalogCache();

        return (new ProductResource($product))->response()->setStatusCode(201);
    }

    public function show(Product $product): JsonResponse
    {
        return (new ProductResource($product->load('variants')))->response();
    }

    public function update(UpdateProductRequest $request, Product $product): JsonResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($data, $product) {
            $product->update([
                'name' => $data['name'] ?? $product->name,
                'slug' => isset($data['name']) && $data['name'] !== $product->name
                    ? $this->uniqueSlug($data['name'], $product->id)
                    : $product->slug,
                'category' => array_key_exists('category', $data)
                    ? (trim((string) ($data['category'] ?? '')) !== '' ? trim((string) $data['category']) : null)
                    : $product->category,
                'description' => array_key_exists('description', $data) ? $data['description'] : $product->description,
                'cost_price' => array_key_exists('cost_price', $data)
                    ? ($data['cost_price'] !== null && $data['cost_price'] !== '' ? round((float) $data['cost_price'], 2) : null)
                    : $product->cost_price,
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

        $this->bumpCatalogCache();

        return (new ProductResource($product->fresh('variants')))->response();
    }

    public function destroy(Product $product): JsonResponse
    {
        DB::transaction(function () use ($product) {
            $product->variants()->get()->each->delete();
            $product->delete();
        });

        $this->bumpCatalogCache();

        return response()->json(['message' => 'Product deleted.', 'id' => $product->id]);
    }

    private function bumpCatalogCache(): void
    {
        $next = ((int) Cache::get('products_catalog_v', 1)) + 1;
        Cache::forever('products_catalog_v', $next);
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
