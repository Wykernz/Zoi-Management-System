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
            <div class="flex flex-wrap items-center gap-3">
                @can('orders.create')
                    <a href="{{ route('orders.create') }}" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">
                        + New Order
                    </a>
                @endcan
                @can('reports.view')
                    <a href="{{ route('reports.index') }}" class="rounded-lg border border-warm-border bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream">
                        View Reports
                    </a>
                @endcan
            </div>
        </div>
    </div>

    {{-- Role-Aware KPI Cards --}}
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @isset($stats['sales_today'])
            <x-stat-card
                label="Sales Today"
                value="₱{{ number_format($stats['sales_today'], 2) }}"
                hint="{{ now()->format('M d, Y') }}"
                accent="emerald"
            />
        @endisset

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
                label="Orders Overview"
                :value="$stats['total_orders']"
                hint="{{ $stats['pending_orders'] }} pending · {{ $stats['in_progress_orders'] }} active · {{ $stats['completed_orders'] }} done"
                accent="forest"
            />
        @endisset

        @isset($stats['unpaid_or_partial_orders'])
            <x-stat-card
                label="Unpaid / Partially Paid"
                :value="$stats['unpaid_or_partial_orders']"
                hint="Balance due: ₱{{ number_format($stats['unpaid_balance_total'], 2) }}"
                accent="amber"
            />
        @endisset

        @isset($stats['active_production_tasks'])
            <x-stat-card
                label="Kitchen Production Queue"
                :value="$stats['active_production_tasks']"
                hint="Tasks in progress"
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

    {{-- 14-Day Sales Chart & Popular Products --}}
    @if (! empty($salesTrend14d) || $popularProducts->isNotEmpty())
        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            @if (! empty($salesTrend14d))
                <x-card title="Sales Trend (Last 14 Days)" subtitle="Hover over any bar to inspect daily sales & order count" class="lg:col-span-2">
                    <div
                        class="flex h-48 items-end gap-1.5 pt-6 sm:gap-2"
                        x-data="{ activeBar: null }"
                    >
                        @foreach ($salesTrend14d as $index => $point)
                            @php
                                $heightPercent = $point['billed'] > 0
                                    ? max(6, (int) round(($point['billed'] / $trendMax) * 100))
                                    : 2;
                            @endphp
                            <div
                                class="relative flex h-full flex-1 flex-col items-center justify-end"
                                @mouseenter="activeBar = {{ $index }}"
                                @mouseleave="activeBar = null"
                            >
                                <div
                                    x-show="activeBar === {{ $index }}"
                                    x-cloak
                                    class="pointer-events-none absolute -top-11 z-10 whitespace-nowrap rounded-lg bg-gray-900 px-2.5 py-1 text-[11px] text-white shadow-md"
                                >
                                    {{ $point['label'] }}: ₱{{ number_format($point['billed'], 2) }} ({{ $point['orders'] }})
                                </div>
                                <div
                                    class="w-full rounded-t-md transition {{ $point['billed'] > 0 ? 'bg-forest hover:bg-gold' : 'bg-cream-dark' }}"
                                    style="height: {{ $heightPercent }}%"
                                ></div>
                                <span class="mt-1.5 hidden text-[10px] text-gray-400 sm:block">
                                    {{ $index % 2 === 0 ? $point['label'] : '' }}
                                </span>
                            </div>
                        @endforeach
                    </div>
                </x-card>
            @endif

            @if ($user->hasPermission('orders.view'))
                <x-card title="Popular Products" subtitle="Top items this month" :padding="false">
                    @if ($popularProducts->isEmpty())
                        <p class="p-5 text-sm text-gray-500">No product sales recorded this month yet.</p>
                    @else
                        <ul class="divide-y divide-warm-border text-sm">
                            @foreach ($popularProducts as $item)
                                <li class="flex items-center justify-between gap-3 px-5 py-3">
                                    <div class="min-w-0">
                                        <p class="truncate font-medium text-gray-900">{{ $item['product_name'] }}</p>
                                        <p class="truncate text-xs text-gray-500">{{ $item['variant_name'] }} · {{ $item['units_sold'] }} sold</p>
                                    </div>
                                    <span class="shrink-0 font-semibold text-forest">
                                        ₱{{ number_format($item['gross_revenue'], 2) }}
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-card>
            @endif
        </div>
    @endif

    {{-- Role-Filtered Operational Lists --}}
    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        @if ($user->hasPermission('orders.view'))
            <x-card title="Recent Orders" subtitle="Latest customer orders" :padding="false">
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
                                        <td class="px-5 py-3"><x-status-badge :enum="$order->status" /></td>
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

        @if ($user->hasPermission('payments.view'))
            <x-card title="Recent Transactions" subtitle="Latest posted payments and refunds" :padding="false">
                @if ($recentTransactions->isEmpty())
                    <p class="p-5 text-sm text-gray-500">No payment transactions recorded yet.</p>
                @else
                    <ul class="divide-y divide-warm-border text-sm">
                        @foreach ($recentTransactions as $tx)
                            <li class="flex items-center justify-between gap-3 px-5 py-3">
                                <div class="min-w-0">
                                    <a href="{{ route('orders.show', $tx->order) }}" class="font-medium text-forest hover:underline">
                                        {{ $tx->order->order_reference }}
                                    </a>
                                    <span class="text-xs text-gray-500">· {{ $tx->order->customer->name }}</span>
                                    <p class="text-xs text-gray-400">
                                        {{ $tx->payment_type->label() }} via {{ $tx->payment_method->label() }} · {{ $tx->paid_at->format('M d, H:i') }}
                                    </p>
                                </div>
                                <span class="shrink-0 font-semibold {{ $tx->payment_type === \App\Enums\PaymentType::Refund ? 'text-rose-700' : 'text-emerald-700' }}">
                                    {{ $tx->payment_type === \App\Enums\PaymentType::Refund ? '-' : '+' }}₱{{ number_format((float) $tx->amount, 2) }}
                                </span>
                            </li>
                        @endforeach
                    </ul>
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
