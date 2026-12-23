<x-app-layout title="Products" heading="Product Catalog">
    <x-slot:actions>
        @can('products.manage')
            <a
                href="{{ route('products.create') }}"
                class="inline-flex items-center rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white transition hover:bg-forest-dark"
            >
                + Add Product
            </a>
        @endcan
    </x-slot:actions>

    <x-card class="mb-6">
        <form method="GET" action="{{ route('products.index') }}" class="grid gap-3 sm:grid-cols-4 sm:items-end">
            <div class="sm:col-span-2">
                <label for="search" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Search</label>
                <input
                    id="search"
                    name="search"
                    type="text"
                    value="{{ $search }}"
                    placeholder="Search product name or description..."
                    class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                >
            </div>

            <div>
                <label for="category_id" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Category</label>
                <select
                    id="category_id"
                    name="category_id"
                    class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                >
                    <option value="">All Categories</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category->id }}" @selected($categoryFilter === (string) $category->id)>
                            {{ $category->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="status" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Status</label>
                <select
                    id="status"
                    name="status"
                    class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                >
                    <option value="active" @selected($statusFilter === 'active')>Available</option>
                    <option value="unavailable" @selected($statusFilter === 'unavailable')>Unavailable</option>
                    <option value="archived" @selected($statusFilter === 'archived')>Archived</option>
                    <option value="all" @selected($statusFilter === 'all')>All Products</option>
                </select>
            </div>

            <div class="flex items-center gap-2 sm:col-span-4">
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">
                    Apply Filters
                </button>
                <a href="{{ route('products.index') }}" class="rounded-lg border border-warm-border px-3.5 py-2 text-sm text-gray-600 hover:bg-cream">
                    Reset
                </a>
            </div>
        </form>
    </x-card>

    @if ($products->isEmpty())
        <x-card>
            <p class="py-8 text-center text-sm text-gray-500">No products matched your filters.</p>
        </x-card>
    @else
        <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($products as $product)
                <div class="flex flex-col overflow-hidden rounded-xl border border-warm-border bg-white shadow-xs">
                    <div class="h-44 w-full bg-cream-dark">
                        @if ($product->image_path)
                            <img
                                src="{{ Storage::url($product->image_path) }}"
                                alt="{{ $product->name }}"
                                class="h-full w-full object-cover"
                            >
                        @else
                            <div class="flex h-full w-full items-center justify-center text-xs font-medium uppercase tracking-widest text-gray-400">
                                {{ $product->category->name }}
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-1 flex-col p-5">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <p class="text-[11px] font-semibold uppercase tracking-wider text-gold-dark">
                                    {{ $product->category->name }}
                                </p>
                                <a href="{{ route('products.show', $product) }}" class="mt-0.5 block text-base font-semibold text-gray-900 hover:text-forest">
                                    {{ $product->name }}
                                </a>
                            </div>
                            @if ($product->is_archived)
                                <x-status-badge label="Archived" classes="bg-gray-100 text-gray-700 border border-gray-200" />
                            @elseif ($product->is_available)
                                <x-status-badge label="Available" classes="bg-emerald-50 text-emerald-800 border border-emerald-200" />
                            @else
                                <x-status-badge label="Unavailable" classes="bg-amber-50 text-amber-800 border border-amber-200" />
                            @endif
                        </div>

                        <div class="mt-3 space-y-1 text-xs text-gray-600">
                            @foreach ($product->variants->take(3) as $variant)
                                <div class="flex items-center justify-between">
                                    <span class="truncate">{{ $variant->name }}</span>
                                    <span class="font-semibold text-gray-900">₱{{ number_format((float) $variant->price, 2) }}</span>
                                </div>
                            @endforeach
                            @if ($product->variants->count() > 3)
                                <p class="text-[11px] text-gray-400">+ {{ $product->variants->count() - 3 }} more variant(s)</p>
                            @endif
                        </div>

                        <div class="mt-4 flex items-center gap-2 border-t border-warm-border pt-3">
                            <a href="{{ route('products.show', $product) }}" class="flex-1 rounded-lg border border-warm-border px-3 py-1.5 text-center text-xs font-medium text-gray-700 hover:bg-cream">
                                View
                            </a>
                            @can('update', $product)
                                <a href="{{ route('products.edit', $product) }}" class="flex-1 rounded-lg bg-forest-soft px-3 py-1.5 text-center text-xs font-medium text-forest hover:bg-forest hover:text-white">
                                    Edit
                                </a>
                            @endcan
                            @can('delete', $product)
                                <x-confirm-modal
                                    title="Delete Menu Product"
                                    :message="'Delete ' . $product->name . ' and its variants from the menu? Past orders will keep their original records.'"
                                >
                                    <x-slot:trigger>
                                        <button type="button" class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                            Delete
                                        </button>
                                    </x-slot:trigger>
                                    <x-slot:action>
                                        <form method="POST" action="{{ route('products.destroy', $product) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-700">
                                                Yes, Delete
                                            </button>
                                        </form>
                                    </x-slot:action>
                                </x-confirm-modal>
                            @endcan
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if ($products->hasPages())
            <div class="mt-6">
                {{ $products->links() }}
            </div>
        @endif
    @endif
</x-app-layout>
