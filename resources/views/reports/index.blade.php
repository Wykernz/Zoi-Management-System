@extends('layouts.app')

@section('title', 'Reports & Analytics')
@section('subtitle', 'Sales, collections, top-selling items, and fulfillment checklist metrics')

@section('content')
<div class="space-y-6">
    {{-- Period Filter & Exports --}}
    <x-card padding="p-4">
        <div class="flex flex-col justify-between gap-4 lg:flex-row lg:items-center">
            <form method="GET" action="{{ route('reports.index') }}" class="flex flex-wrap items-center gap-2">
                @foreach (['daily' => 'Today', 'weekly' => 'This Week', 'monthly' => 'This Month', 'annual' => 'This Year'] as $key => $label)
                    <a
                        href="{{ route('reports.index', ['period' => $key]) }}"
                        class="rounded-xl px-3.5 py-2 text-xs font-semibold transition {{ $range['period'] === $key ? 'bg-forest text-white shadow-sm' : 'border border-border-warm bg-cream/50 text-muted hover:bg-cream-dark hover:text-ink' }}"
                    >
                        {{ $label }}
                    </a>
                @endforeach
                <input type="hidden" name="period" value="custom">
                <input type="date" name="date_from" value="{{ $range['from']->toDateString() }}" class="rounded-xl border border-border-warm bg-cream/50 px-3 py-1.5 text-xs text-ink">
                <input type="date" name="date_to" value="{{ $range['to']->toDateString() }}" class="rounded-xl border border-border-warm bg-cream/50 px-3 py-1.5 text-xs text-ink">
                <button type="submit" class="rounded-xl bg-forest px-3.5 py-2 text-xs font-semibold text-white hover:bg-forest-hover">Apply</button>
            </form>

            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('reports.export', ['type' => 'sales', 'period' => $range['period'], 'date_from' => $range['from']->toDateString(), 'date_to' => $range['to']->toDateString()]) }}" class="rounded-xl border border-border-warm bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-cream-dark">Sales CSV</a>
                <a href="{{ route('reports.export', ['type' => 'products', 'period' => $range['period'], 'date_from' => $range['from']->toDateString(), 'date_to' => $range['to']->toDateString()]) }}" class="rounded-xl border border-border-warm bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-cream-dark">Products CSV</a>
                <a href="{{ route('reports.export', ['type' => 'unpaid']) }}" class="rounded-xl border border-border-warm bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-cream-dark">Unpaid CSV</a>
                <a href="{{ route('reports.export', ['type' => 'fulfillment', 'period' => $range['period'], 'date_from' => $range['from']->toDateString(), 'date_to' => $range['to']->toDateString()]) }}" class="rounded-xl border border-border-warm bg-white px-3 py-2 text-xs font-semibold text-ink hover:bg-cream-dark">Fulfillment CSV</a>
                <a href="{{ route('reports.print', ['period' => $range['period'], 'date_from' => $range['from']->toDateString(), 'date_to' => $range['to']->toDateString()]) }}" target="_blank" class="rounded-xl bg-gold px-3.5 py-2 text-xs font-semibold text-white hover:opacity-90">Print / PDF</a>
            </div>
        </div>
    </x-card>

    {{-- Summary KPIs --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card label="Total Billed" :value="'₱'.number_format($sales['total_billed'], 2)" :raw-number="$sales['total_billed']" prefix="₱" :decimals="2" :subtext="$range['label']" tone="sage" />
        <x-stat-card label="Net Cash Collected" :value="'₱'.number_format($sales['net_collected'], 2)" :raw-number="$sales['net_collected']" prefix="₱" :decimals="2" :subtext="'Refunds: ₱'.number_format($sales['total_refunded'], 2)" tone="gold" />
        <x-stat-card label="Active Orders" :value="number_format($sales['order_count'])" :raw-number="$sales['order_count']" :subtext="$sales['completed_count'].' completed · '.$sales['pending_count'].' pending'" tone="sky" />
        <x-stat-card label="Unpaid Balances" :value="'₱'.number_format($unpaidOrders->sum(fn ($o) => $o->remainingBalance()), 2)" :subtext="$unpaidOrders->count().' order(s) outstanding'" tone="blush" />
    </div>

    {{-- Trend Chart & Fulfillment Checklist Breakdown --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <x-card title="Revenue Trend" :subtitle="$range['label']" class="lg:col-span-2">
            <div class="mt-2 h-56 flex items-end gap-1.5 sm:gap-2 px-1">
                @foreach ($sales['trend'] as $idx => $point)
                    @php
                        $pct = $sales['trend_max'] > 0 ? round(($point['billed'] / $sales['trend_max']) * 100, 1) : 0;
                        $barHeight = $point['billed'] > 0 ? max(8, $pct) : 3;
                    @endphp
                    <div class="group relative flex h-full flex-1 flex-col items-center justify-end gap-2">
                        <div class="pointer-events-none absolute -top-11 z-10 hidden whitespace-nowrap rounded-lg bg-ink px-2.5 py-1 text-[10px] font-semibold text-white shadow-md group-hover:block">
                            {{ $point['label'] }}: ₱{{ number_format($point['billed'], 2) }} ({{ $point['orders'] }})
                        </div>
                        <div
                            class="zoi-chart-bar w-full rounded-t-lg {{ $point['billed'] > 0 ? 'bg-forest group-hover:bg-gold' : 'bg-cream-dark' }}"
                            style="height: {{ $barHeight }}%; animation-delay: {{ min(400, $idx * 25) }}ms;"
                        ></div>
                        @if (count($sales['trend']) <= 16 || $idx % 3 === 0)
                            <span class="hidden text-[10px] font-medium text-muted sm:block">{{ $point['label'] }}</span>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-card>

        <x-card title="Fulfillment Breakdown" subtitle="Delivery vs. Customer Pickup checklists">
            <div class="space-y-4">
                <div class="rounded-xl border border-sage-100 bg-sage-50/70 p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-wider text-forest">Completion Rate</p>
                    <p class="mt-1 text-2xl font-bold text-ink">{{ number_format($fulfillment['completion_rate_percent'], 1) }}%</p>
                    <p class="mt-0.5 text-xs text-muted">{{ $fulfillment['completed_orders'] }} of {{ $fulfillment['total_orders'] }} orders completed</p>
                </div>

                @foreach ($fulfillment['by_method'] as $row)
                    <div class="rounded-xl border border-border-warm/80 p-3.5">
                        <div class="flex items-center justify-between text-xs font-semibold text-ink">
                            <span>{{ $row['method'] }}</span>
                            <span class="text-forest">{{ $row['avg_progress'] }}% avg</span>
                        </div>
                        <div class="mt-2 h-2 w-full overflow-hidden rounded-full bg-cream-dark">
                            <div class="h-full rounded-full {{ $row['method'] === 'Delivery' ? 'bg-forest' : 'bg-gold' }}" style="width: {{ min(100, $row['avg_progress']) }}%"></div>
                        </div>
                        <p class="mt-1.5 text-[11px] text-muted">
                            {{ $row['completed'] }} completed · {{ $row['in_progress'] }} active · {{ $row['pending'] }} pending
                        </p>
                    </div>
                @endforeach
            </div>
        </x-card>
    </div>

    {{-- Top Products & Unpaid Orders --}}
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <x-card title="Top-Selling Products" subtitle="Best performers for the selected period" :padding="false" class="overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border-warm/80 text-sm">
                    <thead class="bg-cream/60 text-left text-[11px] font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th class="px-5 py-3">Product</th>
                            <th class="px-5 py-3 text-center">Units</th>
                            <th class="px-5 py-3 text-right">Revenue</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-warm/60 bg-white">
                        @forelse ($products as $row)
                            <tr>
                                <td class="px-5 py-3">
                                    <p class="font-semibold text-ink">{{ $row['product_name'] }}</p>
                                    <p class="text-xs text-muted">{{ $row['variant_name'] }} · {{ $row['order_count'] }} order(s)</p>
                                </td>
                                <td class="px-5 py-3 text-center font-semibold text-ink">{{ $row['units_sold'] }}</td>
                                <td class="px-5 py-3 text-right font-bold text-forest">₱{{ number_format((float) $row['gross_revenue'], 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-5 py-8 text-center text-xs text-muted">No product sales in this period.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Unpaid & Partially Paid Orders" subtitle="Orders requiring payment collection" :padding="false" class="overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border-warm/80 text-sm">
                    <thead class="bg-cream/60 text-left text-[11px] font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th class="px-5 py-3">Order</th>
                            <th class="px-5 py-3">Customer</th>
                            <th class="px-5 py-3 text-right">Balance</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-warm/60 bg-white">
                        @forelse ($unpaidOrders->take(10) as $order)
                            <tr>
                                <td class="whitespace-nowrap px-5 py-3">
                                    <a href="{{ route('orders.show', $order) }}" class="font-semibold text-forest hover:underline">{{ $order->order_reference }}</a>
                                    <p class="text-[11px] text-muted">{{ $order->requested_date->format('M d, Y') }}</p>
                                </td>
                                <td class="px-5 py-3 font-medium text-ink">{{ $order->customer->name }}</td>
                                <td class="whitespace-nowrap px-5 py-3 text-right font-bold text-rose-600">₱{{ number_format($order->remainingBalance(), 2) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-5 py-8 text-center text-xs text-muted">All active orders are fully paid!</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>
    </div>
</div>
@endsection
