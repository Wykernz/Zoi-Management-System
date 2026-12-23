<x-app-layout :title="$order->order_reference" :heading="$order->order_reference">
    <x-slot:actions>
        @can('confirm', $order)
            <form method="POST" action="{{ route('orders.confirm', $order) }}">
                @csrf
                @method('PATCH')
                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-medium text-white hover:bg-forest-dark">
                    Confirm Order
                </button>
            </form>
        @endcan

        @can('update', $order)
            <a href="{{ route('orders.edit', $order) }}" class="rounded-lg border border-warm-border bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream">
                Edit Order
            </a>
        @endcan

        @can('cancel', $order)
            <div x-data="{ open: false }" class="inline-block">
                <button type="button" @click="open = true" class="rounded-lg border border-rose-200 bg-white px-4 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50">
                    Cancel Order
                </button>
                <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" @keydown.escape.window="open = false">
                    <div @click.outside="open = false" class="w-full max-w-md rounded-xl border border-warm-border bg-white p-6 shadow-lg">
                        <h3 class="text-base font-semibold text-gray-900">Cancel {{ $order->order_reference }}</h3>
                        <p class="mt-1 text-sm text-gray-600">Open kitchen tasks and delivery will be cancelled. Recorded payments are preserved for audit/refund.</p>
                        <form method="POST" action="{{ route('orders.cancel', $order) }}" class="mt-4 space-y-4">
                            @csrf
                            @method('PATCH')
                            <div>
                                <label for="cancellation_reason" class="block text-xs font-medium uppercase tracking-wider text-gray-500">Cancellation Reason</label>
                                <textarea
                                    id="cancellation_reason"
                                    name="cancellation_reason"
                                    rows="3"
                                    required
                                    placeholder="e.g. Customer requested reschedule..."
                                    class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm focus:border-forest focus:outline-none"
                                ></textarea>
                            </div>
                            <div class="flex justify-end gap-2">
                                <button type="button" @click="open = false" class="rounded-lg border border-warm-border px-4 py-2 text-sm text-gray-700 hover:bg-cream">
                                    Keep Order
                                </button>
                                <button type="submit" class="rounded-lg bg-rose-600 px-4 py-2 text-sm font-medium text-white hover:bg-rose-700">
                                    Confirm Cancel
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endcan
    </x-slot:actions>

    {{-- 4 Independent Status Tracks --}}
    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl border border-warm-border bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Order Status</p>
            <div class="mt-2"><x-status-badge :enum="$order->status" /></div>
        </div>
        <div class="rounded-xl border border-warm-border bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Payment Status</p>
            <div class="mt-2"><x-status-badge :enum="$order->payment_status" /></div>
        </div>
        <div class="rounded-xl border border-warm-border bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Fulfillment / QC</p>
            <div class="mt-2"><x-status-badge :enum="$order->fulfillment_status" /></div>
            @can('fulfillment.view')
                <a href="{{ route('fulfillment.show', $order) }}" class="mt-2 inline-block text-xs font-medium text-forest hover:underline">Open QC →</a>
            @endcan
        </div>
        <div class="rounded-xl border border-warm-border bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Delivery / Pickup</p>
            <div class="mt-2">
                @if ($order->delivery)
                    <x-status-badge :enum="$order->delivery->status" />
                    @can('deliveries.view')
                        <a href="{{ route('deliveries.show', $order->delivery) }}" class="mt-2 block text-xs font-medium text-forest hover:underline">Open {{ $order->fulfillment_type->label() }} →</a>
                    @endcan
                @else
                    <span class="text-xs text-gray-400">Not scheduled</span>
                @endif
            </div>
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            {{-- Items Table --}}
            <x-card title="Order Items" subtitle="Original prices are snapshotted at the time of ordering." :padding="false">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-warm-border text-sm">
                        <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                            <tr>
                                <th class="px-5 py-3">Product &amp; Variant</th>
                                <th class="px-5 py-3 text-right">Unit Price</th>
                                <th class="px-5 py-3 text-center">Qty</th>
                                <th class="px-5 py-3">Production / QC</th>
                                <th class="px-5 py-3 text-right">Line Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-warm-border">
                            @foreach ($order->items as $item)
                                <tr>
                                    <td class="px-5 py-3.5">
                                        <p class="font-medium text-gray-900">{{ $item->product_name_snapshot }}</p>
                                        <p class="text-xs text-gray-500">{{ $item->variant_name_snapshot }}</p>
                                        @if ($item->special_instructions)
                                            <p class="mt-1 text-xs italic text-gold-dark">Note: {{ $item->special_instructions }}</p>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5 text-right text-gray-700">₱{{ number_format((float) $item->unit_price, 2) }}</td>
                                    <td class="px-5 py-3.5 text-center font-medium text-gray-900">{{ $item->quantity }}</td>
                                    <td class="px-5 py-3.5 text-xs text-gray-600">
                                        @if ($item->productionTask)
                                            <p>Kitchen: <span class="font-medium">{{ $item->productionTask->quantity_completed }}/{{ $item->productionTask->quantity_required }}</span></p>
                                        @else
                                            <p class="text-gray-400">Kitchen: Not queued</p>
                                        @endif
                                        <p>Verified: <span class="font-medium">{{ $item->verifiedQuantity() }}/{{ $item->quantity }}</span></p>
                                    </td>
                                    <td class="px-5 py-3.5 text-right font-semibold text-gray-900">₱{{ number_format((float) $item->line_total, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-warm-border bg-cream/40 px-5 py-4">
                    <dl class="ml-auto max-w-xs space-y-1.5 text-sm">
                        <div class="flex justify-between text-gray-600">
                            <dt>Subtotal</dt>
                            <dd>₱{{ number_format((float) $order->subtotal_amount, 2) }}</dd>
                        </div>
                        @if ((float) $order->discount_amount > 0)
                            <div class="flex justify-between text-emerald-700">
                                <dt>Discount {{ $order->discount_reason ? "({$order->discount_reason})" : '' }}</dt>
                                <dd>-₱{{ number_format((float) $order->discount_amount, 2) }}</dd>
                            </div>
                        @endif
                        @if ((float) $order->delivery_fee > 0)
                            <div class="flex justify-between text-gray-600">
                                <dt>Delivery Fee</dt>
                                <dd>₱{{ number_format((float) $order->delivery_fee, 2) }}</dd>
                            </div>
                        @endif
                        <div class="flex justify-between border-t border-warm-border pt-2 text-base font-semibold text-forest">
                            <dt>Total Amount</dt>
                            <dd>₱{{ number_format((float) $order->total_amount, 2) }}</dd>
                        </div>
                        <div class="flex justify-between text-gray-700">
                            <dt>Amount Paid</dt>
                            <dd class="font-medium">₱{{ number_format((float) $order->amount_paid, 2) }}</dd>
                        </div>
                        <div class="flex justify-between text-sm font-semibold {{ $order->remainingBalance() > 0 ? 'text-amber-700' : 'text-emerald-700' }}">
                            <dt>Remaining Balance</dt>
                            <dd>₱{{ number_format($order->remainingBalance(), 2) }}</dd>
                        </div>
                    </dl>
                </div>
            </x-card>

            {{-- Payment History & Record Form --}}
            @can('payments.view')
                <x-card title="Payments & Refunds" subtitle="Financial records are never deleted; errors are voided with a reason." :padding="false">
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-warm-border text-sm">
                            <thead class="bg-cream/60 text-left text-xs font-semibold uppercase tracking-wider text-gray-500">
                                <tr>
                                    <th class="px-5 py-3">Date</th>
                                    <th class="px-5 py-3">Type / Method</th>
                                    <th class="px-5 py-3">Reference</th>
                                    <th class="px-5 py-3">Status</th>
                                    <th class="px-5 py-3 text-right">Amount</th>
                                    @can('payments.void_or_refund')
                                        <th class="px-5 py-3 text-right">Action</th>
                                    @endcan
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-warm-border">
                                @forelse ($order->payments as $payment)
                                    <tr class="{{ $payment->status === \App\Enums\PaymentRecordStatus::Voided ? 'bg-gray-50 text-gray-400 line-through' : '' }}">
                                        <td class="px-5 py-3 text-xs">{{ $payment->paid_at->format('M d, Y H:i') }}</td>
                                        <td class="px-5 py-3">
                                            <p class="font-medium">{{ $payment->payment_type->label() }}</p>
                                            <p class="text-xs text-gray-500">{{ $payment->payment_method->label() }} · by {{ $payment->recordedBy->name }}</p>
                                        </td>
                                        <td class="px-5 py-3 font-mono text-xs">{{ $payment->reference_number ?: '—' }}</td>
                                        <td class="px-5 py-3">
                                            <span class="rounded-full px-2 py-0.5 text-[11px] font-medium {{ $payment->status === \App\Enums\PaymentRecordStatus::Posted ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-800' }}">
                                                {{ $payment->status->label() }}
                                            </span>
                                            @if ($payment->void_reason)
                                                <p class="mt-0.5 text-[11px] no-underline">{{ $payment->void_reason }}</p>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3 text-right font-semibold">
                                            {{ $payment->payment_type === \App\Enums\PaymentType::Refund ? '-' : '' }}₱{{ number_format((float) $payment->amount, 2) }}
                                        </td>
                                        @can('payments.void_or_refund')
                                            <td class="px-5 py-3 text-right">
                                                @if ($payment->status === \App\Enums\PaymentRecordStatus::Posted)
                                                    <div x-data="{ open: false }" class="inline-block">
                                                        <button type="button" @click="open = true" class="rounded border border-rose-200 px-2.5 py-1 text-xs font-medium text-rose-700 hover:bg-rose-50">
                                                            Void
                                                        </button>
                                                        <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4 text-left" @keydown.escape.window="open = false">
                                                            <div @click.outside="open = false" class="w-full max-w-md rounded-xl border border-warm-border bg-white p-6 shadow-lg">
                                                                <h3 class="text-base font-semibold text-gray-900">Void Payment #{{ $payment->id }}</h3>
                                                                <form method="POST" action="{{ route('payments.void', $payment) }}" class="mt-4 space-y-4">
                                                                    @csrf
                                                                    @method('PATCH')
                                                                    <div>
                                                                        <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Reason for Voiding</label>
                                                                        <textarea name="void_reason" rows="2" required class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm"></textarea>
                                                                    </div>
                                                                    <div class="flex justify-end gap-2">
                                                                        <button type="button" @click="open = false" class="rounded-lg border border-warm-border px-3 py-1.5 text-sm">Cancel</button>
                                                                        <button type="submit" class="rounded-lg bg-rose-600 px-3 py-1.5 text-sm font-medium text-white">Confirm Void</button>
                                                                    </div>
                                                                </form>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                            </td>
                                        @endcan
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="px-5 py-6 text-center text-sm text-gray-500">No payments recorded yet.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @can('payments.record')
                        @if ($order->remainingBalance() > 0 || (auth()->user()->hasPermission('payments.void_or_refund') && (float) $order->amount_paid > 0))
                            <form method="POST" action="{{ route('orders.payments.store', $order) }}" class="border-t border-warm-border bg-cream/30 p-5">
                                @csrf
                                <input type="hidden" name="idempotency_key" value="{{ $paymentIdempotencyKey }}">
                                <h3 class="mb-3 text-sm font-semibold text-gray-900">Record Payment / Refund</h3>
                                <div class="grid gap-3 sm:grid-cols-4">
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600">Type</label>
                                        <select name="payment_type" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                                            @if ($order->status !== \App\Enums\OrderStatus::Cancelled && $order->remainingBalance() > 0)
                                                <option value="payment">Payment</option>
                                                <option value="down_payment">Down Payment</option>
                                            @endif
                                            @can('payments.void_or_refund')
                                                @if ((float) $order->amount_paid > 0)
                                                    <option value="refund">Refund</option>
                                                @endif
                                            @endcan
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600">Method</label>
                                        <select name="payment_method" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                                            @foreach ($paymentMethods as $method)
                                                <option value="{{ $method->value }}">{{ $method->label() }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600">Amount (₱)</label>
                                        <input
                                            name="amount"
                                            type="number"
                                            step="0.01"
                                            min="0.01"
                                            value="{{ $order->remainingBalance() > 0 ? number_format($order->remainingBalance(), 2, '.', '') : '' }}"
                                            required
                                            class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm"
                                        >
                                    </div>
                                    <div>
                                        <label class="block text-xs font-medium text-gray-600">Reference # (optional)</label>
                                        <input name="reference_number" type="text" placeholder="e.g. GCash ref" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                                    </div>
                                </div>
                                <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
                                    <div class="flex-1">
                                        <input name="notes" type="text" placeholder="Payment notes (optional)..." class="block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-xs">
                                    </div>
                                    <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-dark">
                                        Save Payment
                                    </button>
                                </div>
                            </form>
                        @endif
                    @endcan
                </x-card>
            @endcan
        </div>

        {{-- Sidebar Info --}}
        <div class="space-y-6">
            <x-card title="Customer">
                <a href="{{ route('customers.show', $order->customer) }}" class="text-base font-semibold text-forest hover:underline">
                    {{ $order->customer->name }}
                </a>
                <p class="mt-1 text-sm text-gray-600">{{ $order->customer->phone }}</p>
                @if ($order->customer->email)
                    <p class="text-xs text-gray-500">{{ $order->customer->email }}</p>
                @endif
            </x-card>

            <x-card title="{{ $order->fulfillment_type->label() }} Details">
                <dl class="space-y-2.5 text-sm">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Requested Schedule</dt>
                        <dd class="font-medium text-gray-900">
                            {{ $order->requested_date->format('M d, Y') }}
                            {{ $order->requested_time ? 'at '.substr($order->requested_time, 0, 5) : '' }}
                        </dd>
                    </div>
                    @if ($order->delivery)
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Recipient</dt>
                            <dd class="text-gray-800">{{ $order->delivery->recipient_name }} ({{ $order->delivery->recipient_phone }})</dd>
                        </div>
                        @if ($order->fulfillment_type === \App\Enums\FulfillmentType::Delivery)
                            <div>
                                <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Address</dt>
                                <dd class="text-gray-800">{{ $order->delivery->delivery_address }}</dd>
                            </div>
                        @endif
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Assigned Rider</dt>
                            <dd class="text-gray-800">{{ $order->delivery->assignedUser?->name ?: 'Unassigned' }}</dd>
                        </div>
                    @endif
                    @if ($order->special_instructions)
                        <div>
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Order Notes</dt>
                            <dd class="whitespace-pre-line text-gray-700">{{ $order->special_instructions }}</dd>
                        </div>
                    @endif
                </dl>
            </x-card>

            @if ($order->status === \App\Enums\OrderStatus::Cancelled)
                <x-card title="Cancellation Info">
                    <p class="text-sm text-rose-800">{{ $order->cancellation_reason }}</p>
                    <p class="mt-2 text-xs text-gray-500">
                        By {{ $order->cancelledBy?->name ?? 'System' }} on {{ $order->cancelled_at?->format('M d, Y H:i') }}
                    </p>
                </x-card>
            @endif

            <x-card title="Activity Log">
                <ul class="space-y-3 text-xs">
                    @forelse ($order->activityLogs->sortByDesc('created_at')->take(8) as $log)
                        <li class="border-l-2 border-warm-border pl-3">
                            <p class="text-gray-800">{{ $log->description }}</p>
                            <p class="mt-0.5 text-gray-400">
                                {{ $log->user?->name ?? 'System' }} · {{ $log->created_at->diffForHumans() }}
                            </p>
                        </li>
                    @empty
                        <li class="text-gray-400">No activity logged yet.</li>
                    @endforelse
                </ul>
            </x-card>
        </div>
    </div>
</x-app-layout>
