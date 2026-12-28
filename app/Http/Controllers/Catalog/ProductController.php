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
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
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
        $statusFilter = (string) $request->string('status', 'active');

        $products = Product::with(['variants'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->when($statusFilter === 'active', fn ($q) => $q->where('is_archived', false)->where('is_available', true))
            ->when($statusFilter === 'unavailable', fn ($q) => $q->where('is_archived', false)->where('is_available', false))
            ->when($statusFilter === 'archived', fn ($q) => $q->where('is_archived', true))
            ->orderBy('name')
            ->paginate(12)
            ->withQueryString();

        return view('products.index', [
            'products' => $products,
            'search' => $search,
            'statusFilter' => $statusFilter,
        ]);
    }

    public function create(): View
    {
        Gate::authorize('create', Product::class);

        return view('products.create');
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        Gate::authorize('create', Product::class);

        $validated = $request->validated();

        $product = DB::transaction(function () use ($validated, $request): Product {
            $imagePath = ! empty($validated['image_url']) ? trim((string) $validated['image_url']) : null;
            $imageData = null;
            $imageMime = null;

            if ($request->hasFile('image')) {
                [$imageData, $imageMime] = $this->compressUploadedImage($request->file('image'));
                $imagePath = null;
            }

            $defaultCategory = Category::firstOrCreate(
                ['slug' => 'menu'],
                ['name' => 'Menu', 'is_active' => true, 'sort_order' => 1]
            );

            $product = Product::create([
                'category_id' => $defaultCategory->id,
                'name' => $validated['name'],
                'slug' => $this->generateUniqueSlug($validated['name']),
                'description' => $validated['description'] ?? null,
                'image_path' => $imagePath,
                'image_data' => $imageData,
                'image_mime' => $imageMime,
                'is_available' => $request->boolean('is_available', true),
                'is_archived' => false,
            ]);

            foreach ($validated['variants'] as $index => $variantData) {
                $product->variants()->create([
                    'name' => $variantData['name'],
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

        if ($request->boolean('add_another')) {
            return redirect()
                ->route('products.create')
                ->with('success', "Product \"{$product->name}\" has been created. Ready to add another!");
        }

        return redirect()
            ->route('products.show', $product)
            ->with('success', "Product \"{$product->name}\" has been created.");
    }

    public function show(Product $product): View
    {
        Gate::authorize('view', $product);

        $product->load(['variants']);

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
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        Gate::authorize('update', $product);

        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request, $product): void {
            $newImagePath = $product->image_path;
            $newImageData = $product->image_data;
            $newImageMime = $product->image_mime;

            if ($request->boolean('remove_image')) {
                $newImagePath = null;
                $newImageData = null;
                $newImageMime = null;
            } elseif ($request->hasFile('image')) {
                [$newImageData, $newImageMime] = $this->compressUploadedImage($request->file('image'));
                $newImagePath = null;
            } elseif (! empty($validated['image_url'])) {
                $newImagePath = trim((string) $validated['image_url']);
                $newImageData = null;
                $newImageMime = null;
            }

            $product->update([
                'name' => $validated['name'],
                'slug' => $product->name !== $validated['name']
                    ? $this->generateUniqueSlug($validated['name'], $product->id)
                    : $product->slug,
                'description' => $validated['description'] ?? null,
                'image_path' => $newImagePath,
                'image_data' => $newImageData,
                'image_mime' => $newImageMime,
                'is_available' => $request->boolean('is_available'),
            ]);

            $keptVariantIds = [];
            foreach ($validated['variants'] as $index => $variantData) {
                $payload = [
                    'name' => $variantData['name'],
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

    public function image(Product $product): Response
    {
        abort_if(empty($product->image_data), 404);

        $binary = base64_decode($product->image_data, true);
        abort_if($binary === false, 404);

        return response($binary, 200, [
            'Content-Type' => $product->image_mime ?: 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Resize & compress uploaded photos (max 800px, ~30–60 KB JPEG) so they survive
     * ephemeral cloud restarts (Wasmer Edge) while keeping database storage tiny.
     *
     * @return array{0: string, 1: string}
     */
    private function compressUploadedImage(UploadedFile $file): array
    {
        $rawBytes = (string) file_get_contents($file->getRealPath());
        $mime = $file->getMimeType() ?: 'image/jpeg';

        if (function_exists('imagecreatefromstring') && function_exists('imagejpeg')) {
            $src = @imagecreatefromstring($rawBytes);
            if ($src !== false) {
                $width = imagesx($src);
                $height = imagesy($src);
                $maxDim = 800;

                if ($width > $maxDim || $height > $maxDim) {
                    $ratio = min($maxDim / $width, $maxDim / $height);
                    $newWidth = max(1, (int) round($width * $ratio));
                    $newHeight = max(1, (int) round($height * $ratio));

                    $dst = imagecreatetruecolor($newWidth, $newHeight);
                    $white = imagecolorallocate($dst, 255, 255, 255);
                    imagefill($dst, 0, 0, $white);
                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
                    imagedestroy($src);
                    $src = $dst;
                }

                ob_start();
                imagejpeg($src, null, 78);
                $compressed = (string) ob_get_clean();
                imagedestroy($src);

                if ($compressed !== '') {
                    return [base64_encode($compressed), 'image/jpeg'];
                }
            }
        }

        return [base64_encode($rawBytes), $mime];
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
