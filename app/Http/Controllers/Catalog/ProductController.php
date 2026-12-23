<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreProductRequest;
use App\Http\Requests\Catalog\UpdateProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Services\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Product::class);

        $search = trim((string) $request->string('search'));
        $categoryFilter = (string) $request->string('category_id');
        $statusFilter = (string) $request->string('status', 'active');

        $products = Product::with(['category', 'variants'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhereHas('variants', fn ($vq) => $vq->where('sku', 'like', "%{$search}%"));
                });
            })
            ->when($categoryFilter !== '', fn ($q) => $q->where('category_id', (int) $categoryFilter))
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_archived', false)->where('is_available', true))
            ->when($statusFilter === 'unavailable', fn ($q) => $q->where('is_archived', false)->where('is_available', false))
            ->when($statusFilter === 'archived', fn ($q) => $q->where('is_archived', true))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('products.index', [
            'products' => $products,
            'categories' => Category::orderBy('sort_order')->orderBy('name')->get(),
            'search' => $search,
            'categoryFilter' => $categoryFilter,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Product::class);

        return view('products.create', [
            'categories' => Category::active()->orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        Gate::authorize('create', Product::class);

        $validated = $request->validated();

        $product = DB::transaction(function () use ($validated, $request): Product {
            $imagePath = null;
            if ($request->hasFile('image')) {
                $imagePath = Storage::disk('public')->putFile('products', $request->file('image'));
            }

            $product = Product::create([
                'category_id' => $validated['category_id'],
                'name' => $validated['name'],
                'slug' => $this->generateUniqueSlug($validated['name']),
                'description' => $validated['description'] ?? null,
                'image_path' => $imagePath,
                'is_available' => $request->boolean('is_available', true),
                'is_archived' => false,
            ]);

            foreach ($validated['variants'] as $index => $variantData) {
                $product->variants()->create([
                    'name' => $variantData['name'],
                    'sku' => ! empty($variantData['sku']) ? strtoupper(trim($variantData['sku'])) : null,
                    'price' => round((float) $variantData['price'], 2),
                    'is_available' => ! empty($variantData['is_available']),
                    'sort_order' => (int) ($variantData['sort_order'] ?? ($index + 1)),
                ]);
            }

            $this->activityLog->log(
                action: 'product.created',
                subject: $product,
                description: "Created product {$product->name} with ".count($validated['variants']).' variant(s).',
                actor: $request->user(),
            );

            return $product;
        });

        return redirect()
            ->route('products.show', $product)
            ->with('success', "Product \"{$product->name}\" has been created.");
    }

    public function show(Product $product): View
    {
        Gate::authorize('view', $product);

        $product->load(['category', 'variants']);

        return view('products.show', [
            'product' => $product,
        ]);
    }

    public function edit(Product $product): View
    {
        Gate::authorize('update', $product);

        $product->load('variants');

        return view('products.edit', [
            'product' => $product,
            'categories' => Category::orderBy('sort_order')->orderBy('name')->get(),
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);

        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request, $product): void {
            $oldImagePath = $product->image_path;
            $newImagePath = $oldImagePath;

            if ($request->hasFile('image')) {
                $newImagePath = Storage::disk('public')->putFile('products', $request->file('image'));
            }

            $product->update([
                'category_id' => $validated['category_id'],
                'name' => $validated['name'],
                'slug' => $product->name !== $validated['name']
                    ? $this->generateUniqueSlug($validated['name'], $product->id)
                    : $product->slug,
                'description' => $validated['description'] ?? null,
                'image_path' => $newImagePath,
                'is_available' => $request->boolean('is_available'),
            ]);

            if ($newImagePath !== $oldImagePath && $oldImagePath) {
                Storage::disk('public')->delete($oldImagePath);
            }

            $keptVariantIds = [];
            foreach ($validated['variants'] as $index => $variantData) {
                $payload = [
                    'name' => $variantData['name'],
                    'sku' => ! empty($variantData['sku']) ? strtoupper(trim($variantData['sku'])) : null,
                    'price' => round((float) $variantData['price'], 2),
                    'is_available' => ! empty($variantData['is_available']),
                    'sort_order' => (int) ($variantData['sort_order'] ?? ($index + 1)),
                ];

                if (! empty($variantData['id'])) {
                    $existing = $product->variants()->whereKey((int) $variantData['id'])->first();
                    if ($existing) {
                        $existing->update($payload);
                        $keptVariantIds[] = $existing->id;

                        continue;
                    }
                }

                $created = $product->variants()->create($payload);
                $keptVariantIds[] = $created->id;
            }

            // Soft-delete removed variants so past order_items retain their foreign key references
            $product->variants()->whereNotIn('id', $keptVariantIds)->get()->each->delete();

            $this->activityLog->log(
                action: 'product.updated',
                subject: $product,
                description: "Updated product {$product->name} and its variants.",
                actor: $request->user(),
            );
        });

        return redirect()
            ->route('products.show', $product)
            ->with('success', "Product \"{$product->name}\" has been updated.");
    }

    public function toggleArchive(Request $request, Product $product): RedirectResponse
    {
        Gate::authorize('archive', $product);

        $archiving = ! $product->is_archived;

        $product->update([
            'is_archived' => $archiving,
            'is_available' => $archiving ? false : $product->is_available,
        ]);

        $this->activityLog->log(
            action: $archiving ? 'product.archived' : 'product.restored',
            subject: $product,
            description: ($archiving ? 'Archived' : 'Restored')." product {$product->name}.",
            actor: $request->user(),
        );

        return back()->with('success', "Product \"{$product->name}\" has been ".($archiving ? 'archived' : 'restored').'.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        Gate::authorize('delete', $product);

        $productName = $product->name;

        DB::transaction(function () use ($product, $request, $productName): void {
            $product->variants()->get()->each->delete();
            $product->delete();

            $this->activityLog->log(
                action: 'product.deleted',
                subject: $product,
                description: "Deleted menu product {$productName} and its variants (historical orders preserved).",
                actor: $request->user(),
            );
        });

        return redirect()
            ->route('products.index')
            ->with('success', "Product \"{$productName}\" has been deleted from the menu. Past orders remain intact.");
    }

    private function generateUniqueSlug(string $name, ?int $ignoreId = null): string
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
