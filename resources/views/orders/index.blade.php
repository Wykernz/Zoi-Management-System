@extends('layouts.app')

@section('title', 'Orders')
@section('subtitle', 'Track delivery & customer pickup orders with live fulfillment checklists')

@section('content')
<div class="space-y-5">
    {{-- Method Tabs & Primary Action --}}
    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
        <div class="inline-flex flex-wrap items-center gap-1 rounded-2xl border border-border-warm bg-white p-1 shadow-[var(--shadow-soft)]">
            @php
                $currentType = $filters['fulfillment_type'];
                $tabBase = 'rounded-xl px-3.5 py-2 text-xs font-semibold transition-all duration-200';
            @endphp
            <a
                href="{{ route('orders.index', array_merge(request()->except('fulfillment_type', 'page'), [])) }}"
                class="{{ $tabBase }} {{ $currentType === '' ? 'bg-forest text-white shadow-sm' : 'text-muted hover:bg-cream-dark hover:text-ink' }}"
            >
                All Orders <span class="ml-1 opacity-80">{{ $methodCounts['all'] }}</span>
            </a>
            <a
                href="{{ route('orders.index', array_merge(request()->except('page'), ['fulfillment_type' => 'delivery'])) }}"
                class="{{ $tabBase }} {{ $currentType === 'delivery' ? 'bg-forest text-white shadow-sm' : 'text-muted hover:bg-cream-dark hover:text-ink' }}"
            >
                Delivery <span class="ml-1 opacity-80">{{ $methodCounts['delivery'] }}</span>
            </a>
            <a
                href="{{ route('orders.index', array_merge(request()->except('page'), ['fulfillment_type' => 'pickup'])) }}"
                class="{{ $tabBase }} {{ $currentType === 'pickup' ? 'bg-gold text-white shadow-sm' : 'text-muted hover:bg-cream-dark hover:text-ink' }}"
            >
                Customer Pickup <span class="ml-1 opacity-80">{{ $methodCounts['pickup'] }}</span>
            </a>
        </div>

        <a href="{{ route('orders.create') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-forest px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-forest-hover active:scale-[0.99]">
            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M12 5v14M5 12h14"/></svg>
            New Order
        </a>
    </div>

    {{-- Filters --}}
    <x-card padding="p-4">
        <form method="GET" action="{{ route('orders.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
            @if ($filters['fulfillment_type'] !== '')
                <input type="hidden" name="fulfillment_type" value="{{ $filters['fulfillment_type'] }}">
            @endif
            <div class="lg:col-span-2">
                <input
                    type="search"
                    name="search"
                    value="{{ $filters['search'] }}"
                    placeholder="Reference #, customer name, or phone..."
                    class="w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2 text-sm text-ink placeholder:text-muted/80 focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10"
                >
            </div>
            <select name="status" class="rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm text-ink focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                <option value="">All Statuses</option>
                @foreach ($statuses as $status)
                    <option value="{{ $status->value }}" @selected($filters['status'] === $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select>
            <select name="payment_status" class="rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm text-ink focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                <option value="">All Payments</option>
                @foreach ($paymentStatuses as $ps)
                    <option value="{{ $ps->value }}" @selected($filters['payment_status'] === $ps->value)>{{ $ps->label() }}</option>
                @endforeach
            </select>
            <input
                type="date"
                name="requested_date"
                value="{{ $filters['requested_date'] }}"
                class="rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm text-ink focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10"
            >
            <div class="flex items-center gap-2">
                <button type="submit" class="flex-1 rounded-xl bg-forest px-4 py-2 text-sm font-semibold text-white transition hover:bg-forest-hover">Filter</button>
                <a href="{{ route('orders.index') }}" class="rounded-xl border border-border-warm bg-white px-3 py-2 text-sm font-medium text-muted transition hover:bg-cream-dark hover:text-ink">Reset</a>
            </div>
        </form>
    </x-card>

    {{-- Orders Table --}}
    <x-card padding="p-0" class="overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border-warm/80 text-sm">
                <thead class="bg-cream/60 text-left text-[11px] font-semibold uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-5 py-3.5">Order</th>
                        <th class="px-5 py-3.5">Customer</th>
                        <th class="px-5 py-3.5">Fulfillment</th>
                        <th class="px-5 py-3.5">Checklist Progress</th>
                        <th class="px-5 py-3.5">Status</th>
                        <th class="px-5 py-3.5">Payment</th>
                        <th class="px-5 py-3.5 text-right">Total</th>
                        <th class="px-5 py-3.5 text-right">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-warm/60 bg-white">
                    @forelse ($orders as $order)
                        @php $pct = $order->fulfillmentProgressPercent(); @endphp
                        <tr class="transition hover:bg-cream/50">
                            <td class="whitespace-nowrap px-5 py-4">
                                <a href="{{ route('orders.show', $order) }}" class="font-bold text-forest hover:underline">{{ $order->order_reference }}</a>
                                <p class="text-xs text-muted">{{ $order->items_count }} item(s) &middot; {{ $order->requested_date->format('M d, Y') }}</p>
                            </td>
                            <td class="px-5 py-4">
                                <p class="font-semibold text-ink">{{ $order->customer->name }}</p>
                                <p class="text-xs text-muted">{{ $order->customer->phone }}</p>
                            </td>
                            <td class="whitespace-nowrap px-5 py-4">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $order->fulfillment_type->value === 'delivery' ? 'bg-sage-50 text-forest' : 'bg-gold-light text-gold' }}">
                                    {{ $order->fulfillment_type->label() }}
                                </span>
                            </td>
                            <td class="whitespace-nowrap px-5 py-4">
                                <div class="flex items-center gap-2.5">
                                    <div class="h-2 w-24 overflow-hidden rounded-full bg-cream-dark">
                                        <div
                                            class="h-full rounded-full transition-all duration-500 {{ $pct === 100 ? 'bg-emerald-500' : 'bg-forest' }}"
                                            style="width: {{ $pct }}%"
                                        ></div>
                                    </div>
                                    <span class="text-xs font-semibold text-ink">{{ $pct }}%</span>
                                </div>
                            </td>
                            <td class="whitespace-nowrap px-5 py-4">
                                <x-status-badge :status="$order->status" />
                            </td>
                            <td class="whitespace-nowrap px-5 py-4">
                                <x-status-badge :status="$order->payment_status" />
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 text-right">
                                <p class="font-bold text-ink">₱{{ number_format((float) $order->total_amount, 2) }}</p>
                                @if ($order->remainingBalance() > 0 && $order->status->value !== 'cancelled')
                                    <p class="text-[11px] font-medium text-rose-600">Bal: ₱{{ number_format($order->remainingBalance(), 2) }}</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-5 py-4 text-right">
                                <a href="{{ route('orders.show', $order) }}" class="inline-flex items-center rounded-xl border border-border-warm bg-white px-3 py-1.5 text-xs font-semibold text-ink transition hover:border-sage-200 hover:bg-sage-50 hover:text-forest">
                                    Open
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-5 py-12 text-center text-sm text-muted">
                                No orders matched your filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($orders->hasPages())
            <div class="border-t border-border-warm/80 bg-cream/40 px-5 py-3">
                {{ $orders->links() }}
            </div>
        @endif
    </x-card>
</div>
@endsection
