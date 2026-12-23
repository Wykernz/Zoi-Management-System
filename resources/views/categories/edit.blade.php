<x-app-layout title="Edit Category" heading="Edit Product Category">
    <div class="max-w-xl">
        <x-card title="Update {{ $category->name }}">
            <form method="POST" action="{{ route('categories.update', $category) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label for="name" class="block text-sm font-medium text-gray-700">Category Name</label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        value="{{ old('name', $category->name) }}"
                        required
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >
                </div>

                <div>
                    <label for="description" class="block text-sm font-medium text-gray-700">Description (optional)</label>
                    <textarea
                        id="description"
                        name="description"
                        rows="3"
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >{{ old('description', $category->description) }}</textarea>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="sort_order" class="block text-sm font-medium text-gray-700">Sort Order</label>
                        <input
                            id="sort_order"
                            name="sort_order"
                            type="number"
                            min="0"
                            value="{{ old('sort_order', $category->sort_order) }}"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                        >
                    </div>
                    <div class="flex items-end pb-2">
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input
                                type="checkbox"
                                name="is_active"
                                value="1"
                                @checked(old('is_active', $category->is_active))
                                class="rounded border-warm-border text-forest focus:ring-forest"
                            >
                            <span>Active</span>
                        </label>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-warm-border pt-4">
                    <a href="{{ route('categories.index') }}" class="rounded-lg border border-warm-border px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream">
                        Cancel
                    </a>
                    <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-dark">
                        Save Changes
                    </button>
                </div>
            </form>
        </x-card>
    </div>
</x-app-layout>
