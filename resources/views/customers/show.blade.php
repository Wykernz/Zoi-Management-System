<x-app-layout :title="$customer->name" :heading="$customer->name">
    <x-slot:actions>
        @can('orders.create')
            <a
                href="{{ route('orders.create', ['customer_id' => $customer->id]) }}"
                class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark"
            >
                + New Order
            </a>
        @endcan
        @can('update', $customer)
            <a
                href="{{ route('customers.edit', $customer) }}"
                class="rounded-lg border border-warm-border bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream"
            >
                Edit
            </a>
        @endcan
        @can('archive', $customer)
            <x-confirm-modal
                title="Archive Customer"
                :message="'Archive ' . $customer->name . '? Their historical orders will remain safely stored.'"
            >
                <x-slot:trigger>
                    <button type="button" class="rounded-lg border border-rose-200 px-4 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50">
                        Archive
                    </button>
                </x-slot:trigger>
                <x-slot:action>
                    <form method="POST" action="{{ route('customers.destroy', $customer) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-700">
                            Yes, Archive
                        </button>
                    </form>
                </x-slot:action>
            </x-confirm-modal>
        @endcan
    </x-slot:actions>

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <x-stat-card label="Total Purchases" value="₱{{ number_format($totalPurchases, 2) }}" hint="Non-cancelled orders" accent="gold" />
        <x-stat-card label="Outstanding Balance" value="₱{{ number_format($outstandingBalance, 2) }}" hint="Unpaid amount across orders" :accent="$outstandingBalance > 0 ? 'amber' : 'emerald'" />
        <x-stat-card label="Total Orders" :value="$orders->total()" hint="Includes all order records" accent="forest" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card title="Customer Details" class="lg:col-span-1">
            <dl class="space-y-3 text-sm">
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Contact Number</dt>
                    <dd class="mt-0.5 font-medium text-gray-900">{{ $customer->phone }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Email</dt>
                    <dd class="mt-0.5 text-gray-800">{{ $customer->email ?: 'Not provided' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Address</dt>
                    <dd class="mt-0.5 text-gray-800">{{ $customer->address ?: 'Not provided' }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Notes</dt>
                    <dd class="mt-0.5 whitespace-pre-line text-gray-700">{{ $customer->notes ?: 'No notes recorded.' }}</dd>
                </div>
            </dl>
        </x-card>

        <x-card title="Order History" class="lg:col-span-2" :padding="false">
            @if ($orders->isEmpty())
                <p class="p-6 text-center text-sm text-gray-500">No orders placed by this customer yet.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-warm-border text-sm">
                        <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-5 py-3">Order</th>
                                <th class="px-5 py-3">Requested</th>
                                <th class="px-5 py-3">Order Status</th>
                                <th class="px-5 py-3">Payment</th>
                                <th class="px-5 py-3 text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-warm-border">
                            @foreach ($orders as $order)
                                <tr class="hover:bg-cream/40">
                                    <td class="px-5 py-3">
                                        @can('orders.view')
                                            <a href="{{ route('orders.show', $order) }}" class="font-medium text-forest hover:underline">
                                                {{ $order->order_reference }}
                                            </a>
                                        @else
                                            <span class="font-medium text-gray-900">{{ $order->order_reference }}</span>
                                        @endcan
                                    </td>
                                    <td class="px-5 py-3 text-xs text-gray-600">
                                        {{ $order->requested_date->format('M d, Y') }}
                                        <span class="block text-gray-400">{{ $order->fulfillment_type->label() }}</span>
                                    </td>
                                    <td class="px-5 py-3"><x-status-badge :enum="$order->status" /></td>
                                    <td class="px-5 py-3"><x-status-badge :enum="$order->payment_status" /></td>
                                    <td class="px-5 py-3 text-right font-semibold text-gray-900">
                                        ₱{{ number_format((float) $order->total_amount, 2) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($orders->hasPages())
                    <div class="border-t border-warm-border px-5 py-3">
                        {{ $orders->links() }}
                    </div>
                @endif
            @endif
        </x-card>
    </div>
</x-app-layout>
