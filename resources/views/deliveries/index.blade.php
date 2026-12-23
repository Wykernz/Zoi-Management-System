<x-app-layout title="Deliveries & Pickups" heading="Delivery & Pickup Management">
    <x-card class="mb-6">
        <form method="GET" action="{{ route('deliveries.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div class="lg:col-span-2">
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Search</label>
                <input
                    name="search"
                    type="text"
                    value="{{ $filters['search'] }}"
                    placeholder="Order ref, recipient, or phone..."
                    class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                >
            </div>
            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Status</label>
                <select name="status" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                    <option value="active" @selected($filters['status'] === 'active')>Active Queue</option>
                    @foreach ($statuses as $status)
                        <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                    @endforeach
                    <option value="all" @selected($filters['status'] === 'all')>All Records</option>
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Method</label>
                <select name="method" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                    <option value="">Pickup &amp; Delivery</option>
                    @foreach ($methods as $method)
                        <option value="{{ $method->value }}" @selected($filters['method'] === $method->value)>{{ $method->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Scheduled Date</label>
                <input name="scheduled_date" type="date" value="{{ $filters['scheduled_date'] }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm">
            </div>
            <div class="flex items-center gap-2 sm:col-span-2 lg:col-span-5">
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">Filter</button>
                <a href="{{ route('deliveries.index') }}" class="rounded-lg border border-warm-border px-3.5 py-2 text-sm text-gray-600 hover:bg-cream">Reset</a>
            </div>
        </form>
    </x-card>

    <div class="grid gap-4 md:grid-cols-2">
        @forelse ($deliveries as $delivery)
            <div class="rounded-xl border border-warm-border bg-white p-5 shadow-xs">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-gold-dark">
                            {{ $delivery->order->order_reference }} · {{ $delivery->method->label() }}
                        </p>
                        <a href="{{ route('deliveries.show', $delivery) }}" class="mt-1 block text-base font-semibold text-gray-900 hover:text-forest">
                            {{ $delivery->recipient_name ?: $delivery->order->customer->name }}
                        </a>
                        <p class="text-xs text-gray-500">{{ $delivery->recipient_phone ?: $delivery->order->customer->phone }}</p>
                    </div>
                    <x-status-badge :enum="$delivery->status" />
                </div>

                <div class="mt-3 space-y-1 text-xs text-gray-600">
                    <p>
                        <span class="font-medium text-gray-800">Schedule:</span>
                        {{ $delivery->scheduled_date->format('M d, Y') }}
                        {{ $delivery->scheduled_time ? 'at '.substr($delivery->scheduled_time, 0, 5) : '' }}
                    </p>
                    @if ($delivery->method === \App\Enums\FulfillmentType::Delivery)
                        <p class="truncate"><span class="font-medium text-gray-800">Address:</span> {{ $delivery->delivery_address }}</p>
                    @endif
                    <p>
                        <span class="font-medium text-gray-800">Assigned Rider:</span>
                        {{ $delivery->assignedUser?->name ?: 'Unassigned' }}
                    </p>
                </div>

                @if ($delivery->order->remainingBalance() > 0 && ! in_array($delivery->status, [\App\Enums\DeliveryStatus::Delivered, \App\Enums\DeliveryStatus::PickedUp, \App\Enums\DeliveryStatus::Cancelled], true))
                    <p class="mt-3 rounded-lg bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-800">
                        Balance Due: ₱{{ number_format($delivery->order->remainingBalance(), 2) }}
                    </p>
                @endif

                <div class="mt-4 flex items-center justify-between border-t border-warm-border pt-3 text-xs">
                    <x-status-badge :enum="$delivery->order->fulfillment_status" />
                    <a href="{{ route('deliveries.show', $delivery) }}" class="rounded-lg bg-forest px-3.5 py-2 font-semibold text-white hover:bg-forest-dark">
                        Open Details
                    </a>
                </div>
            </div>
        @empty
            <x-card class="md:col-span-2">
                <p class="py-8 text-center text-sm text-gray-500">No deliveries or pickups match your current filters.</p>
            </x-card>
        @endforelse
    </div>

    @if ($deliveries->hasPages())
        <div class="mt-6">
            {{ $deliveries->links() }}
        </div>
    @endif
</x-app-layout>
