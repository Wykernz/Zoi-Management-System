@php
    $existingVariants = $product->variants->map(fn ($v) => [
        'id' => $v->id,
        'name' => $v->name,
        'sku' => $v->sku ?? '',
        'price' => (string) $v->price,
        'is_available' => (bool) $v->is_available,
    ])->values()->all();
    $initialVariants = old('variants', $existingVariants);
@endphp
<x-app-layout title="Edit Product" heading="Edit Product">
    <div class="max-w-3xl">
        <x-card title="Update {{ $product->name }}" subtitle="Updating prices only affects new orders. Past orders keep their original prices.">
            <form
                method="POST"
                action="{{ route('products.update', $product) }}"
                enctype="multipart/form-data"
                class="space-y-6"
                x-data="{
                    variants: @js(array_values($initialVariants)),
                    addVariant() {
                        this.variants.push({ id: '', name: '', sku: '', price: '', is_available: true });
                    },
                    removeVariant(index) {
                        if (this.variants.length > 1) {
                            this.variants.splice(index, 1);
                        }
                    }
                }"
            >
                @csrf
                @method('PUT')

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="name" class="block text-sm font-medium text-gray-700">Product Name</label>
                        <input
                            id="name"
                            name="name"
                            type="text"
                            value="{{ old('name', $product->name) }}"
                            required
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                        >
                    </div>

                    <div>
                        <label for="category_id" class="block text-sm font-medium text-gray-700">Category</label>
                        <select
                            id="category_id"
                            name="category_id"
                            required
                            class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                        >
                            @foreach ($categories as $category)
                                <option value="{{ $category->id }}" @selected(old('category_id', $product->category_id) == $category->id)>
                                    {{ $category->name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label for="description" class="block text-sm font-medium text-gray-700">Description (optional)</label>
                    <textarea
                        id="description"
                        name="description"
                        rows="3"
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >{{ old('description', $product->description) }}</textarea>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="image" class="block text-sm font-medium text-gray-700">Replace Image (optional)</label>
                        <input
                            id="image"
                            name="image"
                            type="file"
                            accept="image/jpeg,image/png,image/webp"
                            class="mt-1 block w-full text-sm text-gray-600 file:mr-3 file:rounded-lg file:border-0 file:bg-forest-soft file:px-3 file:py-2 file:text-xs file:font-semibold file:text-forest hover:file:bg-forest hover:file:text-white"
                        >
                        @if ($product->image_path)
                            <p class="mt-1 text-xs text-gray-500">Current image will be replaced if you upload a new file.</p>
                        @endif
                    </div>
                    <div class="flex items-center pt-5">
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input
                                type="checkbox"
                                name="is_available"
                                value="1"
                                @checked(old('is_available', $product->is_available))
                                class="rounded border-warm-border text-forest focus:ring-forest"
                            >
                            <span>Available for ordering</span>
                        </label>
                    </div>
                </div>

                <div class="border-t border-warm-border pt-5">
                    <div class="flex items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-semibold text-gray-900">Variants &amp; Sizes</h3>
                            <p class="text-xs text-gray-500">Removing a variant archives it safely so past orders stay intact.</p>
                        </div>
                        <button
                            type="button"
                            @click="addVariant()"
                            class="rounded-lg bg-forest-soft px-3 py-1.5 text-xs font-semibold text-forest hover:bg-forest hover:text-white"
                        >
                            + Add Variant
                        </button>
                    </div>

                    <div class="mt-3 space-y-3">
                        <template x-for="(variant, index) in variants" :key="index">
                            <div class="grid gap-3 rounded-lg border border-warm-border bg-cream/40 p-3 sm:grid-cols-12 sm:items-end">
                                <input type="hidden" :name="`variants[${index}][id]`" x-model="variant.id">
                                <div class="sm:col-span-4">
                                    <label class="block text-xs font-medium text-gray-600">Variant / Size Name</label>
                                    <input
                                        type="text"
                                        :name="`variants[${index}][name]`"
                                        x-model="variant.name"
                                        required
                                        class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-1.5 text-sm focus:border-forest focus:outline-none"
                                    >
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="block text-xs font-medium text-gray-600">SKU (optional)</label>
                                    <input
                                        type="text"
                                        :name="`variants[${index}][sku]`"
                                        x-model="variant.sku"
                                        class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-1.5 text-sm uppercase focus:border-forest focus:outline-none"
                                    >
                                </div>
                                <div class="sm:col-span-3">
                                    <label class="block text-xs font-medium text-gray-600">Price (₱)</label>
                                    <input
                                        type="number"
                                        step="0.01"
                                        min="0"
                                        :name="`variants[${index}][price]`"
                                        x-model="variant.price"
                                        required
                                        class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-1.5 text-sm focus:border-forest focus:outline-none"
                                    >
                                </div>
                                <div class="flex items-center justify-between gap-2 sm:col-span-2 sm:pb-1">
                                    <label class="inline-flex items-center gap-1.5 text-xs text-gray-600">
                                        <input
                                            type="checkbox"
                                            value="1"
                                            :name="`variants[${index}][is_available]`"
                                            x-model="variant.is_available"
                                            class="rounded border-warm-border text-forest focus:ring-forest"
                                        >
                                        <span>Active</span>
                                    </label>
                                    <button
                                        type="button"
                                        @click="removeVariant(index)"
                                        x-show="variants.length > 1"
                                        class="rounded-md border border-rose-200 bg-rose-50 px-2 py-1 text-xs font-medium text-rose-700 hover:bg-rose-100"
                                    >
                                        Delete
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-warm-border pt-4">
                    <a href="{{ route('products.show', $product) }}" class="rounded-lg border border-warm-border px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream">
                        Cancel
                    </a>
                    <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-dark">
                        Save Changes
                    </button>
                </div>
            </form>
        </x-card>

        @can('delete', $product)
            <div class="mt-6 rounded-xl border border-rose-200 bg-rose-50/60 p-5">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div>
                        <h3 class="text-sm font-semibold text-rose-900">Delete Menu Option</h3>
                        <p class="mt-0.5 text-xs text-rose-700">Removes this product and its variants from new orders while keeping past order history safe.</p>
                    </div>
                    <x-confirm-modal
                        title="Delete Menu Product"
                        :message="'Delete ' . $product->name . ' and all its variants from the menu? Past orders will remain intact.'"
                    >
                        <x-slot:trigger>
                            <button type="button" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-700">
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
                </div>
            </div>
        @endcan
    </div>
</x-app-layout>
