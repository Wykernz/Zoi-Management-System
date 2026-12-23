<x-app-layout :title="$product->name" :heading="$product->name">
    <x-slot:actions>
        @can('update', $product)
            <a href="{{ route('products.edit', $product) }}" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">
                Edit Product
            </a>
        @endcan
        @can('archive', $product)
            <form method="POST" action="{{ route('products.toggle-archive', $product) }}">
                @csrf
                @method('PATCH')
                <button
                    type="submit"
                    class="rounded-lg border px-4 py-2 text-sm font-medium {{ $product->is_archived ? 'border-emerald-200 text-emerald-700 hover:bg-emerald-50' : 'border-amber-200 text-amber-800 hover:bg-amber-50' }}"
                >
                    {{ $product->is_archived ? 'Restore Product' : 'Archive Product' }}
                </button>
            </form>
        @endcan
        @can('delete', $product)
            <x-confirm-modal
                title="Delete Menu Product"
                :message="'Delete ' . $product->name . ' and its variants from the menu? Past orders will remain completely intact.'"
            >
                <x-slot:trigger>
                    <button type="button" class="rounded-lg border border-rose-200 bg-white px-4 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50">
                        Delete Product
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
    </x-slot:actions>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card class="lg:col-span-1" :padding="false">
            <div class="h-64 w-full overflow-hidden rounded-t-xl bg-cream-dark">
                @if ($product->image_path)
                    <img src="{{ Storage::url($product->image_path) }}" alt="{{ $product->name }}" class="h-full w-full object-cover">
                @else
                    <div class="flex h-full w-full items-center justify-center text-xs font-medium uppercase tracking-widest text-gray-400">
                        No Image Uploaded
                    </div>
                @endif
            </div>
            <div class="space-y-3 p-5 text-sm">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-gold-dark">{{ $product->category->name }}</span>
                    @if ($product->is_archived)
                        <x-status-badge label="Archived" classes="bg-gray-100 text-gray-700 border border-gray-200" />
                    @elseif ($product->is_available)
                        <x-status-badge label="Available" classes="bg-emerald-50 text-emerald-800 border border-emerald-200" />
                    @else
                        <x-status-badge label="Unavailable" classes="bg-amber-50 text-amber-800 border border-amber-200" />
                    @endif
                </div>
                <p class="text-gray-600">{{ $product->description ?: 'No description provided.' }}</p>
            </div>
        </x-card>

        <x-card class="lg:col-span-2" title="Variants & Pricing" subtitle="Historical orders always retain the price at the time of ordering." :padding="false">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-warm-border text-sm">
                    <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                        <tr>
                            <th class="px-5 py-3">Variant / Size</th>
                            <th class="px-5 py-3">SKU</th>
                            <th class="px-5 py-3 text-right">Price</th>
                            <th class="px-5 py-3">Availability</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-warm-border">
                        @foreach ($product->variants as $variant)
                            <tr>
                                <td class="px-5 py-3.5 font-medium text-gray-900">{{ $variant->name }}</td>
                                <td class="px-5 py-3.5 font-mono text-xs text-gray-500">{{ $variant->sku ?: '—' }}</td>
                                <td class="px-5 py-3.5 text-right font-semibold text-gray-900">₱{{ number_format((float) $variant->price, 2) }}</td>
                                <td class="px-5 py-3.5">
                                    @if ($variant->is_available)
                                        <x-status-badge label="Available" classes="bg-emerald-50 text-emerald-800 border border-emerald-200" />
                                    @else
                                        <x-status-badge label="Unavailable" classes="bg-gray-100 text-gray-700 border border-gray-200" />
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    </div>
</x-app-layout>
