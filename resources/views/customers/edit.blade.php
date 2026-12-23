<x-app-layout title="Edit Customer" heading="Edit Customer">
    <div class="max-w-xl">
        <x-card title="Update {{ $customer->name }}">
            <form method="POST" action="{{ route('customers.update', $customer) }}" class="space-y-4">
                @csrf
                @method('PUT')

                <div>
                    <label for="name" class="block text-sm font-medium text-gray-700">Full Name</label>
                    <input
                        id="name"
                        name="name"
                        type="text"
                        value="{{ old('name', $customer->name) }}"
                        required
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="phone" class="block text-sm font-medium text-gray-700">Contact Number</label>
                        <input
                            id="phone"
                            name="phone"
                            type="text"
                            value="{{ old('phone', $customer->phone) }}"
                            required
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                        >
                    </div>
                    <div>
                        <label for="email" class="block text-sm font-medium text-gray-700">Email (optional)</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="{{ old('email', $customer->email) }}"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                        >
                    </div>
                </div>

                <div>
                    <label for="address" class="block text-sm font-medium text-gray-700">Default Address (optional)</label>
                    <textarea
                        id="address"
                        name="address"
                        rows="2"
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >{{ old('address', $customer->address) }}</textarea>
                </div>

                <div>
                    <label for="notes" class="block text-sm font-medium text-gray-700">Customer Notes (optional)</label>
                    <textarea
                        id="notes"
                        name="notes"
                        rows="2"
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >{{ old('notes', $customer->notes) }}</textarea>
                </div>

                <div class="flex items-center justify-end gap-3 border-t border-warm-border pt-4">
                    <a href="{{ route('customers.show', $customer) }}" class="rounded-lg border border-warm-border px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream">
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
