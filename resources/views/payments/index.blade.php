<x-app-layout title="Payments" heading="Payments & Transactions Ledger">
    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-stat-card label="Total Collected (Posted)" value="₱{{ number_format($totalCollected, 2) }}" hint="Filtered date range" accent="emerald" />
        <x-stat-card label="Total Refunded (Posted)" value="₱{{ number_format($totalRefunded, 2) }}" hint="Issued refunds" accent="rose" />
        <x-stat-card label="Net Collected" value="₱{{ number_format($netCollected, 2) }}" hint="Collected minus refunds" accent="gold" />
    </div>

    <x-card class="mb-6">
        <form method="GET" action="{{ route('payments.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <div class="lg:col-span-2">
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Search</label>
                <input
                    name="search"
                    type="text"
                    value="{{ $filters['search'] }}"
                    placeholder="Order ref, customer, or payment ref..."
                    class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm focus:border-forest focus:outline-none"
                >
            </div>

            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Method</label>
                <select name="payment_method" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                    <option value="">All Methods</option>
                    @foreach ($methods as $method)
                        <option value="{{ $method->value }}" @selected($filters['payment_method'] === $method->value)>{{ $method->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Type</label>
                <select name="payment_type" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                    <option value="">All Types</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}" @selected($filters['payment_type'] === $type->value)>{{ $type->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">From Date</label>
                <input name="date_from" type="date" value="{{ $filters['date_from'] }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm">
            </div>

            <div>
                <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">To Date</label>
                <input name="date_to" type="date" value="{{ $filters['date_to'] }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm">
            </div>

            <div class="flex flex-wrap items-center gap-2 sm:col-span-2 lg:col-span-6">
                <select name="status" class="rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                    <option value="">Posted &amp; Voided</option>
                    @foreach ($recordStatuses as $rStatus)
                        <option value="{{ $rStatus->value }}" @selected($filters['status'] === $rStatus->value)>{{ $rStatus->label() }}</option>
                    @endforeach
                </select>
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">
                    Apply Filters
                </button>
                <a href="{{ route('payments.index') }}" class="rounded-lg border border-warm-border px-3.5 py-2 text-sm text-gray-600 hover:bg-cream">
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
                        <th class="px-5 py-3.5">Date</th>
                        <th class="px-5 py-3.5">Order / Customer</th>
                        <th class="px-5 py-3.5">Type &amp; Method</th>
                        <th class="px-5 py-3.5">Ref #</th>
                        <th class="px-5 py-3.5">Status</th>
                        <th class="px-5 py-3.5 text-right">Amount</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-warm-border">
                    @forelse ($payments as $payment)
                        <tr class="hover:bg-cream/40 {{ $payment->status === \App\Enums\PaymentRecordStatus::Voided ? 'bg-gray-50 text-gray-400' : '' }}">
                            <td class="px-5 py-3.5 text-xs">
                                <p class="font-medium text-gray-800">{{ $payment->paid_at->format('M d, Y') }}</p>
                                <p class="text-gray-400">{{ $payment->paid_at->format('H:i') }}</p>
                            </td>
                            <td class="px-5 py-3.5">
                                <a href="{{ route('orders.show', $payment->order) }}" class="font-medium text-forest hover:underline">
                                    {{ $payment->order->order_reference }}
                                </a>
                                <p class="text-xs text-gray-500">{{ $payment->order->customer->name }}</p>
                            </td>
                            <td class="px-5 py-3.5">
                                <p class="font-medium">{{ $payment->payment_type->label() }}</p>
                                <p class="text-xs text-gray-500">{{ $payment->payment_method->label() }} · {{ $payment->recordedBy->name }}</p>
                            </td>
                            <td class="px-5 py-3.5 font-mono text-xs">{{ $payment->reference_number ?: '—' }}</td>
                            <td class="px-5 py-3.5">
                                <span class="rounded-full px-2.5 py-0.5 text-xs font-medium {{ $payment->status === \App\Enums\PaymentRecordStatus::Posted ? 'bg-emerald-50 text-emerald-800 border border-emerald-200' : 'bg-rose-50 text-rose-800 border border-rose-200' }}">
                                    {{ $payment->status->label() }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-right font-semibold {{ $payment->payment_type === \App\Enums\PaymentType::Refund ? 'text-rose-700' : 'text-gray-900' }}">
                                {{ $payment->payment_type === \App\Enums\PaymentType::Refund ? '-' : '' }}₱{{ number_format((float) $payment->amount, 2) }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-8 text-center text-sm text-gray-500">
                                No payment transactions found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($payments->hasPages())
            <div class="border-t border-warm-border px-5 py-3">
                {{ $payments->links() }}
            </div>
        @endif
    </x-card>
</x-app-layout>
