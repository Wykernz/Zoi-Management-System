@extends('layouts.app')

@section('title', 'Dashboard')
@section('subtitle', 'Live overview of orders, sales, and fulfillment progress')

@section('content')
<div class="space-y-6">
    {{-- Welcome & Quick Actions Banner --}}
    <div class="flex flex-col justify-between gap-4 rounded-2xl border border-border-warm bg-white px-6 py-5 shadow-[var(--shadow-soft)] sm:flex-row sm:items-center zoi-stagger-1">
        <div>
            <p class="text-xs font-semibold uppercase tracking-[0.1em] text-gold">{{ now()->format('l, F j, Y') }}</p>
            <h2 class="mt-1 text-xl font-bold tracking-tight text-ink">Good {{ now()->hour < 12 ? 'morning' : (now()->hour < 18 ? 'afternoon' : 'evening') }}, {{ explode(' ', auth()->user()->name)[0] }}</h2>
            <p class="mt-0.5 text-sm text-muted">
                You have <span class="font-semibold text-ink">{{ $stats['pending_orders'] }}</span> pending and
                <span class="font-semibold text-ink">{{ $stats['in_progress_orders'] }}</span> in-progress orders.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('orders.index', ['fulfillment_type' => 'delivery']) }}" class="inline-flex items-center gap-1.5 rounded-xl border border-border-warm bg-cream/60 px-3.5 py-2 text-xs font-semibold text-ink transition hover:border-sage-200 hover:bg-sage-50">
                <svg class="h-3.5 w-3.5 text-forest" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                Deliveries ({{ $stats['delivery_orders'] }})
            </a>
            <a href="{{ route('orders.index', ['fulfillment_type' => 'pickup']) }}" class="inline-flex items-center gap-1.5 rounded-xl border border-border-warm bg-cream/60 px-3.5 py-2 text-xs font-semibold text-ink transition hover:border-amber-200 hover:bg-gold-light">
                <svg class="h-3.5 w-3.5 text-gold" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                Pickups ({{ $stats['pickup_orders'] }})
            </a>
            <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-1.5 rounded-xl border border-border-warm bg-white px-3.5 py-2 text-xs font-semibold text-muted transition hover:bg-cream-dark hover:text-ink">
                View Reports
            </a>
        </div>
    </div>

    {{-- Top 4 KPI Cards --}}
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat-card
            label="Sales Today"
            :value="'₱'.number_format($stats['sales_today'], 2)"
            :raw-number="$stats['sales_today']"
            prefix="₱"
            :decimals="2"
            :subtext="$stats['completed_orders'].' completed orders total'"
            tone="sage"
            :href="route('reports.index', ['period' => 'daily'])"
            delay-class="zoi-stagger-1"
        >
            <x-slot:icon>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 2v20M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            label="Sales This Month"
            :value="'₱'.number_format($stats['sales_this_month'], 2)"
            :raw-number="$stats['sales_this_month']"
            prefix="₱"
            :decimals="2"
            :subtext="now()->format('F Y').' billed revenue'"
            tone="gold"
            :href="route('reports.index', ['period' => 'monthly'])"
            delay-class="zoi-stagger-2"
        >
            <x-slot:icon>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 3v18h18"/><path d="m7 14 4-4 4 4 5-6"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            label="Total Orders"
            :value="number_format($stats['total_orders'])"
            :raw-number="$stats['total_orders']"
            :subtext="$stats['pending_orders'].' pending · '.$stats['in_progress_orders'].' active'"
            tone="sky"
            :href="route('orders.index')"
            delay-class="zoi-stagger-3"
        >
            <x-slot:icon>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/></svg>
            </x-slot:icon>
        </x-stat-card>

        <x-stat-card
            label="Unpaid Balances"
            :value="'₱'.number_format($stats['unpaid_balance_total'], 2)"
            :raw-number="$stats['unpaid_balance_total']"
            prefix="₱"
            :decimals="2"
            :subtext="$stats['unpaid_or_partial_orders'].' order(s) awaiting payment'"
            tone="blush"
            :href="route('orders.index', ['payment_status' => 'unpaid'])"
            delay-class="zoi-stagger-4"
        >
            <x-slot:icon>
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="5" width="20" height="14" rx="2"/><line x1="2" y1="10" x2="22" y2="10"/></svg>
            </x-slot:icon>
        </x-stat-card>
    </div>

    {{-- Analytics Row: 2-col Chart + 1-col Fulfillment & Popular Products --}}
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- 14-Day Sales Trend --}}
        <x-card title="14-Day Sales Trend" subtitle="Daily billed revenue (excluding cancelled orders)" class="lg:col-span-2 zoi-stagger-2">
            <x-slot:actions>
                <a href="{{ route('reports.index') }}" class="rounded-lg border border-border-warm px-3 py-1.5 text-xs font-medium text-muted transition hover:bg-cream-dark hover:text-ink">
                    Full Report
                </a>
            </x-slot:actions>

            <div class="mt-2 h-56 flex items-end gap-1.5 sm:gap-2.5 px-1">
                @foreach ($salesTrend14d as $idx => $point)
                    @php
                        $pct = $trendMax > 0 ? round(($point['billed'] / $trendMax) * 100, 1) : 0;
                        $barHeight = $point['billed'] > 0 ? max(8, $pct) : 3;
                    @endphp
                    <div class="group relative flex h-full flex-1 flex-col items-center justify-end gap-2">
                        {{-- Hover Tooltip --}}
                        <div class="pointer-events-none absolute -top-11 z-10 hidden whitespace-nowrap rounded-lg bg-ink px-2.5 py-1 text-[10px] font-semibold text-white shadow-md group-hover:block">
                            {{ $point['label'] }}: ₱{{ number_format($point['billed'], 2) }} ({{ $point['orders'] }})
                        </div>
                        <div
                            class="zoi-chart-bar w-full rounded-t-lg {{ $point['billed'] > 0 ? 'bg-forest group-hover:bg-gold' : 'bg-cream-dark' }}"
                            style="height: {{ $barHeight }}%; animation-delay: {{ $idx * 35 }}ms;"
                        ></div>
                        <span class="hidden text-[10px] font-medium text-muted sm:block {{ $idx % 2 === 1 ? 'sm:hidden xl:block' : '' }}">
                            {{ \Illuminate\Support\Str::after($point['label'], ' ') }}
                        </span>
                    </div>
                @endforeach
            </div>
        </x-card>

        {{-- Fulfillment Snapshot --}}
        <x-card title="Fulfillment Progress" subtitle="This month's Delivery vs. Pickup checklist status" class="zoi-stagger-3">
            <div class="space-y-4">
                <div class="rounded-xl bg-sage-50/70 p-4 border border-sage-100">
                    <div class="flex items-end justify-between">
                        <div>
                            <p class="text-[11px] font-semibold uppercase tracking-wider text-forest">Avg. Checklist</p>
                            <p class="mt-1 text-2xl font-bold text-ink">{{ number_format($fulfillmentSummary['average_progress_percent'], 1) }}%</p>
                        </div>
                        <span class="rounded-full bg-white px-2.5 py-1 text-[11px] font-semibold text-forest border border-sage-200">
                            {{ $fulfillmentSummary['completed_orders'] }}/{{ $fulfillmentSummary['total_orders'] }} done
                        </span>
                    </div>
                    <div class="mt-3 h-2 w-full overflow-hidden rounded-full bg-white">
                        <div
                            class="h-full rounded-full bg-forest transition-all duration-700 ease-out"
                            style="width: {{ min(100, $fulfillmentSummary['average_progress_percent']) }}%"
                        ></div>
                    </div>
                </div>

                @foreach ($fulfillmentSummary['by_method'] as $row)
                    <div class="space-y-1.5">
                        <div class="flex items-center justify-between text-xs">
                            <span class="font-semibold text-ink">{{ $row['method'] }}</span>
                            <span class="text-muted">{{ $row['completed'] }}/{{ $row['total'] }} completed</span>
                        </div>
                        <div class="h-2 w-full overflow-hidden rounded-full bg-cream-dark">
                            <div
                                class="h-full rounded-full {{ $row['method'] === 'Delivery' ? 'bg-forest' : 'bg-gold' }} transition-all duration-700 ease-out"
                                style="width: {{ min(100, $row['avg_progress']) }}%"
                            ></div>
                        </div>
                    </div>
                @endforeach

                <div class="border-t border-border-warm/80 pt-3">
                    <p class="mb-2.5 text-[11px] font-semibold uppercase tracking-wider text-muted">Top Items This Month</p>
                    <div class="space-y-2">
                        @forelse ($popularProducts->take(3) as $item)
                            <div class="flex items-center justify-between gap-2 text-xs">
                                <span class="truncate font-medium text-ink">{{ $item['product_name'] }} <span class="text-muted">({{ $item['variant_name'] }})</span></span>
                                <span class="shrink-0 font-semibold text-forest">{{ $item['units_sold'] }} sold</span>
                            </div>
                        @empty
                            <p class="text-xs text-muted">No product sales recorded yet this month.</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </x-card>
    </div>

    {{-- Bottom Row: Recent Orders Table + Recent Payments --}}
    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        <x-card title="Recent Orders" subtitle="Latest orders with live fulfillment checklist progress" padding="p-0" class="xl:col-span-2 overflow-hidden zoi-stagger-3">
            <x-slot:actions>
                <div class="pr-5 pt-5">
                    <a href="{{ route('orders.index') }}" class="text-xs font-semibold text-forest hover:underline">View all &rarr;</a>
                </div>
            </x-slot:actions>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-border-warm/80 text-sm">
                    <thead class="bg-cream/60 text-left text-[11px] font-semibold uppercase tracking-wider text-muted">
                        <tr>
                            <th class="px-5 py-3">Order</th>
                            <th class="px-5 py-3">Customer</th>
                            <th class="px-5 py-3">Method</th>
                            <th class="px-5 py-3">Checklist</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3 text-right">Total</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border-warm/60 bg-white">
                        @forelse ($recentOrders as $order)
                            @php $pct = $order->fulfillmentProgressPercent(); @endphp
                            <tr class="transition hover:bg-cream/50">
                                <td class="whitespace-nowrap px-5 py-3.5">
                                    <a href="{{ route('orders.show', $order) }}" class="font-semibold text-forest hover:underline">{{ $order->order_reference }}</a>
                                    <p class="text-[11px] text-muted">{{ $order->requested_date->format('M d, Y') }}</p>
                                </td>
                                <td class="px-5 py-3.5 font-medium text-ink">{{ $order->customer->name }}</td>
                                <td class="whitespace-nowrap px-5 py-3.5">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $order->fulfillment_type->value === 'delivery' ? 'bg-sage-50 text-forest' : 'bg-gold-light text-gold' }}">
                                        {{ $order->fulfillment_type->label() }}
                                    </span>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5">
                                    <div class="flex items-center gap-2">
                                        <div class="h-1.5 w-16 overflow-hidden rounded-full bg-cream-dark">
                                            <div class="h-full rounded-full {{ $pct === 100 ? 'bg-emerald-500' : 'bg-forest' }}" style="width: {{ $pct }}%"></div>
                                        </div>
                                        <span class="text-[11px] font-semibold text-muted">{{ $pct }}%</span>
                                    </div>
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5">
                                    <x-status-badge :status="$order->status" />
                                </td>
                                <td class="whitespace-nowrap px-5 py-3.5 text-right font-semibold text-ink">
                                    ₱{{ number_format((float) $order->total_amount, 2) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-sm text-muted">
                                    No orders yet. <a href="{{ route('orders.create') }}" class="font-semibold text-forest hover:underline">Create your first order</a>.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card title="Recent Payments" subtitle="Latest posted collections & refunds" class="zoi-stagger-4">
            <x-slot:actions>
                <a href="{{ route('payments.index') }}" class="text-xs font-semibold text-forest hover:underline">Ledger &rarr;</a>
            </x-slot:actions>

            <div class="space-y-3">
                @forelse ($recentTransactions as $payment)
                    <a href="{{ route('orders.show', $payment->order) }}" class="flex items-center justify-between gap-3 rounded-xl border border-border-warm/70 bg-cream/40 px-3.5 py-3 transition hover:border-sage-200 hover:bg-sage-50/40">
                        <div class="min-w-0">
                            <p class="truncate text-xs font-semibold text-ink">{{ $payment->order->customer->name }}</p>
                            <p class="truncate text-[11px] text-muted">{{ $payment->order->order_reference }} &middot; {{ $payment->payment_method->label() }}</p>
                        </div>
                        <div class="shrink-0 text-right">
                            <p class="text-xs font-bold {{ $payment->payment_type->value === 'refund' ? 'text-rose-600' : 'text-forest' }}">
                                {{ $payment->payment_type->value === 'refund' ? '-' : '+' }}₱{{ number_format((float) $payment->amount, 2) }}
                            </p>
                            <p class="text-[10px] text-muted">{{ $payment->paid_at->format('M d, g:i A') }}</p>
                        </div>
                    </a>
                @empty
                    <p class="py-8 text-center text-xs text-muted">No posted payments yet.</p>
                @endforelse
            </div>
        </x-card>
    </div>
</div>
@endsection
