<x-app-layout title="Customers" heading="Customer Directory">
    <x-slot:actions>
        @can('customers.manage')
            <a
                href="{{ route('customers.create') }}"
                class="inline-flex items-center rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white transition hover:bg-forest-dark"
            >
                + Add Customer
            </a>
        @endcan
    </x-slot:actions>

    <x-card class="mb-6">
        <form method="GET" action="{{ route('customers.index') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="flex-1">
                <label for="search" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Search Customers</label>
                <input
                    id="search"
                    name="search"
                    type="text"
                    value="{{ $search }}"
                    placeholder="Name, contact number, or email..."
                    class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                >
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">
                    Search
                </button>
                @if ($search !== '')
                    <a href="{{ route('customers.index') }}" class="rounded-lg border border-warm-border px-3.5 py-2 text-sm text-gray-600 hover:bg-cream">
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
                        <th class="px-5 py-3.5">Customer</th>
                        <th class="px-5 py-3.5">Contact</th>
                        <th class="px-5 py-3.5 text-center">Orders</th>
                        <th class="px-5 py-3.5 text-right">Total Purchases</th>
                        <th class="px-5 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-warm-border">
                    @forelse ($customers as $customer)
                        <tr class="hover:bg-cream/40">
                            <td class="px-5 py-3.5">
                                <a href="{{ route('customers.show', $customer) }}" class="font-medium text-forest hover:underline">
                                    {{ $customer->name }}
                                </a>
                                @if ($customer->address)
                                    <p class="mt-0.5 max-w-xs truncate text-xs text-gray-500">{{ $customer->address }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-gray-700">
                                <p>{{ $customer->phone }}</p>
                                @if ($customer->email)
                                    <p class="text-xs text-gray-500">{{ $customer->email }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-center text-gray-700">{{ $customer->orders_count }}</td>
                            <td class="px-5 py-3.5 text-right font-semibold text-gray-900">
                                ₱{{ number_format((float) ($customer->total_purchases ?? 0), 2) }}
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <div class="inline-flex items-center gap-2">
                                    <a href="{{ route('customers.show', $customer) }}" class="rounded-lg border border-warm-border px-3 py-1.5 text-xs font-medium text-gray-700 hover:bg-cream">
                                        History
                                    </a>
                                    @can('update', $customer)
                                        <a href="{{ route('customers.edit', $customer) }}" class="rounded-lg bg-forest-soft px-3 py-1.5 text-xs font-medium text-forest hover:bg-forest hover:text-white">
                                            Edit
                                        </a>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-8 text-center text-sm text-gray-500">
                                No customers found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($customers->hasPages())
            <div class="border-t border-warm-border px-5 py-3">
                {{ $customers->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
