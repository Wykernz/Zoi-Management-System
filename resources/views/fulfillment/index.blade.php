<x-app-layout title="Fulfillment & QC" heading="Fulfillment & Quality Checking">
    <x-card class="mb-6">
        <form method="GET" action="{{ route('fulfillment.index') }}" class="grid gap-3 sm:grid-cols-4 sm:items-end">
            <div class="sm:col-span-2">
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Search</label>
                <input
                    name="search"
                    type="text"
                    value="{{ $filters['search'] }}"
                    placeholder="Order ref or customer name..."
                    class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                >
            </div>
            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">QC Status</label>
                <select name="fulfillment_status" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                    <option value="open" @selected($filters['fulfillment_status'] === 'open')>Awaiting / Partial</option>
                    <option value="fulfilled" @selected($filters['fulfillment_status'] === 'fulfilled')>Fulfilled / Exception</option>
                    <option value="all" @selected($filters['fulfillment_status'] === 'all')>All Confirmed Orders</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Requested Date</label>
                <input name="requested_date" type="date" value="{{ $filters['requested_date'] }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm">
            </div>
            <div class="flex items-center gap-2 sm:col-span-4">
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">Filter</button>
                <a href="{{ route('fulfillment.index') }}" class="rounded-lg border border-warm-border px-3.5 py-2 text-sm text-gray-600 hover:bg-cream">Reset</a>
            </div>
        </form>
    </x-card>

    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-warm-border text-sm">
                <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-5 py-3.5">Order / Customer</th>
                        <th class="px-5 py-3.5">Due Date</th>
                        <th class="px-5 py-3.5">Quantities (Ord / Kitch / Ver)</th>
                        <th class="px-5 py-3.5">QC Status</th>
                        <th class="px-5 py-3.5 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-warm-border">
                    @forelse ($orders as $order)
                        @php
                            $totalOrdered = $order->items->sum('quantity');
                            $totalKitchen = $order->items->sum(fn ($i) => $i->productionTask?->quantity_completed ?? 0);
                            $totalVerified = $order->items->sum(fn ($i) => $i->verifiedQuantity());
                        @endphp
                        <tr class="hover:bg-cream/40">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-forest">{{ $order->order_reference }}</p>
                                <p class="text-xs text-gray-500">{{ $order->customer->name }} · {{ $order->fulfillment_type->label() }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-xs text-gray-700">{{ $order->requested_date->format('M d, Y') }}</td>
                            <td class="px-5 py-3.5 text-xs">
                                <span class="font-medium text-gray-900">{{ $totalOrdered }}</span> ordered ·
                                <span class="font-medium text-sky-800">{{ $totalKitchen }}</span> baked ·
                                <span class="font-semibold text-emerald-800">{{ $totalVerified }}</span> verified
                            </td>
                            <td class="px-5 py-3.5">
                                <x-status-badge :enum="$order->fulfillment_status" />
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <a href="{{ route('fulfillment.show', $order) }}" class="rounded-lg bg-forest px-3.5 py-1.5 text-xs font-semibold text-white hover:bg-forest-dark">
                                    Inspect Items
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-5 py-8 text-center text-sm text-gray-500">
                                No orders awaiting fulfillment verification.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($orders->hasPages())
            <div class="border-t border-warm-border px-5 py-3">
                {{ $orders->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
