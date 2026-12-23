<x-app-layout title="Dashboard" heading="Business Overview">
    {{-- Role Welcome Banner --}}
    <div class="mb-6 rounded-xl border border-warm-border bg-white p-5 shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-xs font-semibold uppercase tracking-wider text-gold-dark">
                    {{ $user->roles->pluck('name')->join(' · ') ?: 'Staff Member' }}
                </p>
                <h2 class="mt-1 text-xl font-semibold text-gray-900">
                    Welcome back, {{ $user->name }}
                </h2>
                <p class="mt-0.5 text-sm text-gray-500">
                    Showing live workspace metrics based on your assigned role permissions.
                </p>
            </div>
            <div class="text-right text-xs text-gray-500">
                <p class="font-medium text-gray-700">{{ now()->format('l, F j, Y') }}</p>
                <p>Asia/Manila (PHP ₱)</p>
            </div>
        </div>
    </div>

    {{-- Role-Aware KPI Cards --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @isset($stats['sales_this_month'])
            <x-stat-card
                label="Sales This Month"
                value="₱{{ number_format($stats['sales_this_month'], 2) }}"
                hint="Excludes cancelled orders"
                accent="gold"
            />
        @endisset

        @isset($stats['total_orders'])
            <x-stat-card
                label="Active & Completed Orders"
                :value="$stats['total_orders']"
                hint="{{ $stats['pending_orders'] }} pending · {{ $stats['in_progress_orders'] }} in progress"
                accent="forest"
            />
        @endisset

        @isset($stats['unpaid_or_partial_orders'])
            <x-stat-card
                label="Unpaid / Partially Paid"
                :value="$stats['unpaid_or_partial_orders']"
                hint="Orders with remaining balance"
                accent="amber"
            />
        @endisset

        @isset($stats['active_production_tasks'])
            <x-stat-card
                label="Kitchen Production Queue"
                :value="$stats['active_production_tasks']"
                hint="Items not yet completed"
                accent="forest"
            />
        @endisset

        @isset($stats['awaiting_fulfillment'])
            <x-stat-card
                label="Awaiting Fulfillment QC"
                :value="$stats['awaiting_fulfillment']"
                hint="Orders needing verification"
                accent="gold"
            />
        @endisset

        @isset($stats['active_deliveries'])
            <x-stat-card
                label="Active Deliveries & Pickups"
                :value="$stats['active_deliveries']"
                hint="Pending handoff"
                accent="emerald"
            />
        @endisset
    </div>

    {{-- Role-Filtered Live Previews --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @if ($user->hasPermission('orders.view'))
            <x-card title="Recent Orders" subtitle="Latest customer orders in the system" :padding="false">
                @if ($recentOrders->isEmpty())
                    <p class="p-5 text-sm text-gray-500">No orders recorded yet.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-warm-border text-sm">
                            <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th class="px-5 py-3">Order</th>
                                    <th class="px-5 py-3">Customer</th>
                                    <th class="px-5 py-3">Status</th>
                                    <th class="px-5 py-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-warm-border">
                                @foreach ($recentOrders as $order)
                                    <tr class="hover:bg-cream/40">
                                        <td class="px-5 py-3 font-medium">
                                            <a href="{{ route('orders.show', $order) }}" class="text-forest hover:underline">
                                                {{ $order->order_reference }}
                                            </a>
                                        </td>
                                        <td class="px-5 py-3 text-gray-700">{{ $order->customer->name }}</td>
                                        <td class="px-5 py-3">
                                            <x-status-badge :enum="$order->status" />
                                        </td>
                                        <td class="px-5 py-3 text-right font-medium text-gray-900">
                                            ₱{{ number_format((float) $order->total_amount, 2) }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-card>
        @endif

        @if ($user->hasPermission('production.view'))
            <x-card title="Kitchen Production Activity" subtitle="Open items ordered by due date" :padding="false">
                @if ($kitchenQueue->isEmpty())
                    <p class="p-5 text-sm text-gray-500">All kitchen production tasks are complete.</p>
                @else
                    <div class="divide-y divide-warm-border">
                        @foreach ($kitchenQueue as $task)
                            <div class="flex items-center justify-between gap-4 px-5 py-3.5 text-sm">
                                <div class="min-w-0">
                                    <a href="{{ route('production.show', $task) }}" class="truncate font-medium text-gray-900 hover:text-forest hover:underline">
                                        {{ $task->orderItem->product_name_snapshot }}
                                        <span class="text-xs text-gray-500">({{ $task->orderItem->variant_name_snapshot }})</span>
                                    </a>
                                    <p class="mt-0.5 text-xs text-gray-500">
                                        {{ $task->order->order_reference }} · Completed {{ $task->quantity_completed }}/{{ $task->quantity_required }}
                                        ({{ $task->remainingQuantity() }} left)
                                    </p>
                                </div>
                                <x-status-badge :enum="$task->status" />
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-card>
        @endif
    </div>
</x-app-layout>
