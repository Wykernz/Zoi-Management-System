<x-app-layout title="Categories" heading="Product Categories">
    <x-slot:actions>
        @can('products.manage')
            <a
                href="{{ route('categories.create') }}"
                class="inline-flex items-center rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white transition hover:bg-forest-dark"
            >
                + Add Category
            </a>
        @endcan
    </x-slot:actions>

    <x-card class="mb-6">
        <form method="GET" action="{{ route('categories.index') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex-1">
                <label for="search" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Search Categories</label>
                <input
                    id="search"
                    name="search"
                    type="text"
                    value="{{ $search }}"
                    placeholder="e.g. Cakes, Lasagna, Cookies..."
                    class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                >
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">
                    Search
                </button>
                @if ($search !== '')
                    <a href="{{ route('categories.index') }}" class="rounded-lg border border-warm-border px-3.5 py-2 text-sm text-gray-600 hover:bg-cream">
                        Reset
                    </a>
                @endif
            </div>
        </form>
    </x-card>

    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-warm-border text-sm">
                <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-5 py-3.5">Category</th>
                        <th class="px-5 py-3.5">Products</th>
                        <th class="px-5 py-3.5">Sort Order</th>
                        <th class="px-5 py-3.5">Status</th>
                        @can('products.manage')
                            <th class="px-5 py-3.5 text-right">Actions</th>
                        @endcan
                    </tr>
                </thead>
                <tbody class="divide-y divide-warm-border">
                    @forelse ($categories as $category)
                        <tr class="hover:bg-cream/40">
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-gray-900">{{ $category->name }}</p>
                                @if ($category->description)
                                    <p class="mt-0.5 text-xs text-gray-500">{{ $category->description }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-gray-700">{{ $category->products_count }}</td>
                            <td class="px-5 py-3.5 text-gray-600">{{ $category->sort_order }}</td>
                            <td class="px-5 py-3.5">
                                @if ($category->is_active)
                                    <x-status-badge label="Active" classes="bg-emerald-50 text-emerald-800 border border-emerald-200" />
                                @else
                                    <x-status-badge label="Inactive" classes="bg-gray-100 text-gray-700 border border-gray-200" />
                                @endif
                            </td>
                            @can('products.manage')
                                <td class="px-5 py-3.5 text-right">
                                    <div class="inline-flex items-center gap-2">
                                        <a
                                            href="{{ route('categories.edit', $category) }}"
                                            class="rounded-lg border border-warm-border px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-cream"
                                        >
                                            Edit
                                        </a>
                                        <form method="POST" action="{{ route('categories.toggle-active', $category) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button
                                                type="submit"
                                                class="rounded-lg border px-3 py-1.5 text-xs font-medium {{ $category->is_active ? 'border-amber-200 text-amber-800 hover:bg-amber-50' : 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' }}"
                                            >
                                                {{ $category->is_active ? 'Deactivate' : 'Activate' }}
                                            </button>
                                        </form>
                                        <x-confirm-modal
                                            title="Delete Menu Category"
                                            :message="'Delete ' . $category->name . '? Categories that still have products cannot be deleted.'"
                                        >
                                            <x-slot:trigger>
                                                <button type="button" class="rounded-lg border border-rose-200 px-3 py-1.5 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                                    Delete
                                                </button>
                                            </x-slot:trigger>
                                            <x-slot:action>
                                                <form method="POST" action="{{ route('categories.destroy', $category) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-700">
                                                        Yes, Delete
                                                    </button>
                                                </form>
                                            </x-slot:action>
                                        </x-confirm-modal>
                                    </div>
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-8 text-center text-sm text-gray-500">
                                No categories found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($categories->hasPages())
            <div class="border-t border-warm-border px-5 py-3">
                {{ $categories->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
