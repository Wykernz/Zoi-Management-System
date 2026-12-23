<?php

namespace App\Http\Controllers\Catalog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreCategoryRequest;
use App\Http\Requests\Catalog\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\ActivityLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function __construct(
        private readonly ActivityLogService $activityLog,
    ) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->string('search'));

        $categories = Category::withCount('products')
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('categories.index', [
            'categories' => $categories,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('categories.create');
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $category = Category::create([
            'name' => $validated['name'],
            'slug' => $this->generateUniqueSlug($validated['name']),
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active', true),
        ]);

        $this->activityLog->log(
            action: 'category.created',
            subject: $category,
            description: "Created category {$category->name}.",
            actor: $request->user(),
        );

        return redirect()
            ->route('categories.index')
            ->with('success', "Category \"{$category->name}\" created.");
    }

    public function edit(Category $category): View
    {
        return view('categories.edit', [
            'category' => $category,
        ]);
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $validated = $request->validated();

        $category->update([
            'name' => $validated['name'],
            'slug' => $category->name !== $validated['name']
                ? $this->generateUniqueSlug($validated['name'], $category->id)
                : $category->slug,
            'description' => $validated['description'] ?? null,
            'sort_order' => (int) ($validated['sort_order'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ]);

        $this->activityLog->log(
            action: 'category.updated',
            subject: $category,
            description: "Updated category {$category->name}.",
            actor: $request->user(),
        );

        return redirect()
            ->route('categories.index')
            ->with('success', "Category \"{$category->name}\" updated.");
    }

    public function toggleActive(Request $request, Category $category): RedirectResponse
    {
        $newStatus = ! $category->is_active;
        $category->update(['is_active' => $newStatus]);

        $this->activityLog->log(
            action: $newStatus ? 'category.activated' : 'category.deactivated',
            subject: $category,
            description: ($newStatus ? 'Activated' : 'Deactivated')." category {$category->name}.",
            actor: $request->user(),
        );

        return back()->with('success', "Category \"{$category->name}\" ".($newStatus ? 'activated' : 'deactivated').'.');
    }

    public function destroy(Request $request, Category $category): RedirectResponse
    {
        if ($category->products()->exists()) {
            return back()->with('error', "Cannot delete \"{$category->name}\" while it still has products. Move or delete those products first.");
        }

        $categoryName = $category->name;
        $category->delete();

        $this->activityLog->log(
            action: 'category.deleted',
            subject: $category,
            description: "Deleted menu category {$categoryName}.",
            actor: $request->user(),
        );

        return redirect()
            ->route('categories.index')
            ->with('success', "Category \"{$categoryName}\" has been deleted.");
    }

    private function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'category';
        $slug = $base;
        $counter = 2;

        while (
            Category::withTrashed()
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
