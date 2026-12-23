@php
    $exportParams = [
        'period' => $range['period'],
        'date_from' => $range['from']->toDateString(),
        'date_to' => $range['to']->toDateString(),
    ];
@endphp
<x-app-layout title="Reports & Analytics" heading="Reports & Analytics">
    <x-slot:actions>
        <a
            href="{{ route('reports.print', $exportParams) }}"
            target="_blank"
            class="rounded-lg border border-warm-border bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream"
        >
            Print / Save PDF
        </a>

        <div x-data="{ open: false }" class="relative">
            <button
                type="button"
                @click="open = !open"
                class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark"
            >
                Export CSV ▾
            </button>
            <div
                x-show="open"
                x-cloak
                @click.outside="open = false"
                class="absolute right-0 z-30 mt-2 w-52 rounded-xl border border-warm-border bg-white py-1.5 shadow-lg"
            >
                <a href="{{ route('reports.export', ['type' => 'sales', ...$exportParams]) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream">Sales Report (.csv)</a>
                <a href="{{ route('reports.export', ['type' => 'unpaid', ...$exportParams]) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream">Unpaid Balances (.csv)</a>
                <a href="{{ route('reports.export', ['type' => 'products', ...$exportParams]) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream">Product Performance (.csv)</a>
                <a href="{{ route('reports.export', ['type' => 'production', ...$exportParams]) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream">Kitchen Performance (.csv)</a>
                <a href="{{ route('reports.export', ['type' => 'fulfillment', ...$exportParams]) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream">Fulfillment QC (.csv)</a>
                <a href="{{ route('reports.export', ['type' => 'deliveries', ...$exportParams]) }}" class="block px-4 py-2 text-sm text-gray-700 hover:bg-cream">Delivery Performance (.csv)</a>
            </div>
        </div>
    </x-slot:actions>

    {{-- Period Switcher & Custom Date Range --}}
    <x-card class="mb-6">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex flex-wrap gap-2">
                @foreach (['daily' => 'Today', 'weekly' => 'This Week', 'monthly' => 'This Month', 'annual' => 'This Year'] as $key => $label)
                    <a
                        href="{{ route('reports.index', ['period' => $key]) }}"
                        class="rounded-lg px-3.5 py-2 text-xs font-semibold transition {{ $range['period'] === $key ? 'bg-forest text-white' : 'border border-warm-border bg-cream/60 text-gray-700 hover:bg-cream' }}"
                    >
                        {{ $label }}
                    </a>
                @endforeach
            </div>

            <form method="GET" action="{{ route('reports.index') }}" class="flex flex-wrap items-end gap-2">
                <input type="hidden" name="period" value="custom">
                <div>
                    <label class="block text-[10px] font-medium uppercase text-gray-500">From</label>
                    <input name="date_from" type="date" value="{{ $range['from']->toDateString() }}" class="rounded-lg border border-warm-border px-2.5 py-1.5 text-xs">
                </div>
                <div>
                    <label class="block text-[10px] font-medium uppercase text-gray-500">To</label>
                    <input name="date_to" type="date" value="{{ $range['to']->toDateString() }}" class="rounded-lg border border-warm-border px-2.5 py-1.5 text-xs">
                </div>
                <button type="submit" class="rounded-lg bg-forest-soft px-3 py-1.5 text-xs font-semibold text-forest hover:bg-forest hover:text-white">
                    Apply
                </button>
            </form>
        </div>
        <p class="mt-3 text-xs text-gray-500">Showing report for: <strong class="text-gray-800">{{ $range['label'] }}</strong></p>
    </x-card>

    {{-- Financial & Order KPIs --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card label="Total Billed Sales" value="₱{{ number_format($sales['total_billed'], 2) }}" hint="Discounts: ₱{{ number_format($sales['total_discounts'], 2) }}" accent="gold" />
        <x-stat-card label="Net Cash Collected" value="₱{{ number_format($sales['net_collected'], 2) }}" hint="Refunds: ₱{{ number_format($sales['total_refunded'], 2) }}" accent="emerald" />
        <x-stat-card label="Active Orders" :value="$sales['order_count']" hint="{{ $sales['pending_count'] }} pending · {{ $sales['in_progress_count'] }} in progress · {{ $sales['completed_count'] }} completed" accent="forest" />
        <x-stat-card label="Total Unpaid Balance" value="₱{{ number_format($unpaidOrders->sum(fn ($o) => $o->remainingBalance()), 2) }}" hint="{{ $unpaidOrders->count() }} open order(s)" accent="amber" />
    </div>

    {{-- Sales Trend Chart --}}
    <x-card title="Sales Trend" :subtitle="$range['label']" class="mb-6">
        <div class="flex h-48 items-end gap-1 overflow-x-auto pt-6 sm:gap-2" x-data="{ activeBar: null }">
            @foreach ($sales['trend'] as $index => $point)
                @php
                    $heightPercent = $point['billed'] > 0
                        ? max(6, (int) round(($point['billed'] / $sales['trend_max']) * 100))
                        : 2;
                @endphp
                <div
                    class="relative flex h-full min-w-[14px] flex-1 flex-col items-center justify-end"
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
                    <span class="mt-1.5 text-[10px] text-gray-400">
                        {{ count($sales['trend']) <= 14 || $index % 5 === 0 ? $point['label'] : '' }}
                    </span>
                </div>
            @endforeach
        </div>
    </x-card>

    <div class="mb-6 grid gap-6 lg:grid-cols-2">
        {{-- Top-Selling Products --}}
        <x-card title="Top-Selling Products" subtitle="Ranked by gross revenue" :padding="false">
            @if ($products->isEmpty())
                <p class="p-6 text-center text-sm text-gray-500">No product sales in this period.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-warm-border text-sm">
                        <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-5 py-3">Product / Variant</th>
                                <th class="px-5 py-3 text-center">Units</th>
                                <th class="px-5 py-3 text-right">Revenue</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-warm-border">
                            @foreach ($products as $row)
                                <tr>
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-gray-900">{{ $row['product_name'] }}</p>
                                        <p class="text-xs text-gray-500">{{ $row['variant_name'] }} · {{ $row['order_count'] }} order(s)</p>
                                    </td>
                                    <td class="px-5 py-3 text-center font-medium text-gray-700">{{ $row['units_sold'] }}</td>
                                    <td class="px-5 py-3 text-right font-semibold text-forest">₱{{ number_format($row['gross_revenue'], 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>

        {{-- Unpaid Balances --}}
        <x-card title="Unpaid & Partially Paid Orders" subtitle="All currently open receivables" :padding="false">
            @if ($unpaidOrders->isEmpty())
                <p class="p-6 text-center text-sm text-emerald-700">All active orders are fully paid!</p>
            @else
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-warm-border text-sm">
                        <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-5 py-3">Order / Customer</th>
                                <th class="px-5 py-3">Due</th>
                                <th class="px-5 py-3 text-right">Balance</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-warm-border">
                            @foreach ($unpaidOrders->take(10) as $order)
                                <tr>
                                    <td class="px-5 py-3">
                                        <a href="{{ route('orders.show', $order) }}" class="font-medium text-forest hover:underline">{{ $order->order_reference }}</a>
                                        <p class="text-xs text-gray-500">{{ $order->customer->name }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-xs text-gray-600">{{ $order->requested_date->format('M d, Y') }}</td>
                                    <td class="px-5 py-3 text-right font-semibold text-amber-700">₱{{ number_format($order->remainingBalance(), 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-card>
    </div>

    {{-- Operational Performance Cards --}}
    <div class="grid gap-6 lg:grid-cols-3">
        <x-card title="Kitchen Performance" subtitle="Production due in selected period">
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-gray-600">Tasks (Done / Total)</dt><dd class="font-semibold">{{ $production['completed_tasks'] }} / {{ $production['total_tasks'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Units Completed</dt><dd class="font-semibold text-emerald-700">{{ $production['total_completed'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Units Rejected / Spoiled</dt><dd class="font-semibold text-rose-700">{{ $production['total_rejected'] }}</dd></div>
                <div class="flex justify-between border-t border-warm-border pt-2"><dt class="text-gray-600">Rejection Rate</dt><dd class="font-semibold">{{ $production['rejection_rate_percent'] }}%</dd></div>
            </dl>
        </x-card>

        <x-card title="Fulfillment QC Performance" subtitle="Independent quality checks">
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-gray-600">Checks Performed</dt><dd class="font-semibold">{{ $fulfillment['total_checks'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Units Verified Good</dt><dd class="font-semibold text-emerald-700">{{ $fulfillment['total_verified'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Missing / Damaged / Rejected</dt><dd class="font-semibold text-rose-700">{{ $fulfillment['total_missing'] + $fulfillment['total_damaged'] + $fulfillment['total_rejected'] }}</dd></div>
                <div class="flex justify-between border-t border-warm-border pt-2"><dt class="text-gray-600">QC Pass Rate</dt><dd class="font-semibold">{{ $fulfillment['pass_rate_percent'] }}% ({{ $fulfillment['exceptions_approved'] }} exc.)</dd></div>
            </dl>
        </x-card>

        <x-card title="Delivery & Pickup Performance" subtitle="Scheduled in selected period">
            <dl class="space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-gray-600">Delivered / Picked Up</dt><dd class="font-semibold text-emerald-700">{{ $deliveries['delivered'] }} / {{ $deliveries['picked_up'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Failed Attempts</dt><dd class="font-semibold text-rose-700">{{ $deliveries['failed'] }}</dd></div>
                <div class="flex justify-between"><dt class="text-gray-600">Delivery vs Pickup</dt><dd class="font-semibold">{{ $deliveries['delivery_count'] }} / {{ $deliveries['pickup_count'] }}</dd></div>
                <div class="flex justify-between border-t border-warm-border pt-2"><dt class="text-gray-600">Success Rate</dt><dd class="font-semibold">{{ $deliveries['success_rate_percent'] }}%</dd></div>
            </dl>
        </x-card>
    </div>
</x-app-layout>
