<x-app-layout title="Orders" heading="Order Management">
    <x-slot:actions>
        @can('orders.create')
            <a
                href="{{ route('orders.create') }}"
                class="inline-flex items-center rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white transition hover:bg-forest-dark"
            >
                + New Order
            </a>
        @endcan
    </x-slot:actions>

    <x-card class="mb-6">
        <form method="GET" action="{{ route('orders.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <label for="search" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Search</label>
                <input
                    id="search"
                    name="search"
                    type="text"
                    value="{{ $filters['search'] }}"
                    placeholder="Order ref, customer name, or phone..."
                    class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                >
            </div>

            <div>
                <label for="status" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Order Status</label>
                <select id="status" name="status" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm focus:border-forest focus:outline-none">
                    <option value="">All Statuses</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="payment_status" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Payment</label>
                <select id="payment_status" name="payment_status" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm focus:border-forest focus:outline-none">
                    <option value="">All Payments</option>
                    @foreach ($paymentStatuses as $pStatus)
                        <option value="{{ $pStatus->value }}" @selected($filters['payment_status'] === $pStatus->value)>{{ $pStatus->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="requested_date" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Requested Date</label>
                <input
                    id="requested_date"
                    name="requested_date"
                    type="date"
                    value="{{ $filters['requested_date'] }}"
                    class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm focus:border-forest focus:outline-none"
                >
            </div>

            <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-5">
                <select name="fulfillment_type" class="rounded-lg border border-warm-border bg-white px-3 py-2 text-sm focus:border-forest focus:outline-none">
                    <option value="">Pickup &amp; Delivery</option>
                    @foreach ($fulfillmentTypes as $type)
                        <option value="{{ $type->value }}" @selected($filters['fulfillment_type'] === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">
                    Filter
                </button>
                <a href="{{ route('orders.index') }}" class="rounded-lg border border-warm-border px-3.5 py-2 text-sm text-gray-600 hover:bg-cream">
                    Reset
                </a>
            </div>
        </form>
    </x-card>

    <x-card :padding="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-warm-border text-sm">
                <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                    <tr>
                        <th class="px-5 py-3.5">Order Ref</th>
                        <th class="px-5 py-3.5">Customer</th>
                        <th class="px-5 py-3.5">Schedule</th>
                        <th class="px-5 py-3.5">Order Status</th>
                        <th class="px-5 py-3.5">Payment</th>
                        <th class="px-5 py-3.5 text-right">Total / Balance</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-warm-border">
                    @forelse ($orders as $order)
                        <tr class="hover:bg-cream/40">
                            <td class="px-5 py-3.5">
                                <a href="{{ route('orders.show', $order) }}" class="font-semibold text-forest hover:underline">
                                    {{ $order->order_reference }}
                                </a>
                                <p class="text-xs text-gray-400">{{ $order->items_count }} item(s) · {{ $order->fulfillment_type->label() }}</p>
                            </td>
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-gray-900">{{ $order->customer->name }}</p>
                                <p class="text-xs text-gray-500">{{ $order->customer->phone }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-xs text-gray-600">
                                <p class="font-medium text-gray-800">{{ $order->requested_date->format('M d, Y') }}</p>
                                <p class="text-gray-400">{{ $order->requested_time ? substr($order->requested_time, 0, 5) : 'Flexible time' }}</p>
                            </td>
                            <td class="px-5 py-3.5">
                                <x-status-badge :enum="$order->status" />
                            </td>
                            <td class="px-5 py-3.5">
                                <x-status-badge :enum="$order->payment_status" />
                            </td>
                            <td class="px-5 py-3.5 text-right">
                                <p class="font-semibold text-gray-900">₱{{ number_format((float) $order->total_amount, 2) }}</p>
                                @if ($order->remainingBalance() > 0 && $order->status !== \App\Enums\OrderStatus::Cancelled)
                                    <p class="text-xs text-amber-700">Bal: ₱{{ number_format($order->remainingBalance(), 2) }}</p>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-8 text-center text-sm text-gray-500">
                                No orders found matching your filters.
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
