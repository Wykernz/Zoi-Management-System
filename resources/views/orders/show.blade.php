@extends('layouts.app')

@section('title', $order->order_reference)
@section('subtitle', $order->fulfillment_type->label().' · Requested '.$order->requested_date->format('M d, Y'))

@section('content')
<div
    class="space-y-6"
    x-data="{
        statusLabel: @js($order->status->label()),
        statusBadge: @js($order->status->badgeClasses()),
        completedAt: @js($order->completed_at?->format('M d, Y g:i A')),
    }"
    @zoi-order-status-updated.window="
        statusLabel = $event.detail.orderStatusLabel;
        statusBadge = $event.detail.orderStatusBadge;
        completedAt = $event.detail.completedAt;
    "
>
    {{-- Header Summary Bar --}}
    <div class="flex flex-col justify-between gap-4 rounded-2xl border border-border-warm bg-white p-5 shadow-[var(--shadow-soft)] lg:flex-row lg:items-center">
        <div class="space-y-2">
            <div class="flex flex-wrap items-center gap-2.5">
                <a href="{{ route('orders.index') }}" class="text-xs font-medium text-muted hover:text-forest">&larr; Orders</a>
                <span class="text-border-warm">/</span>
                <h2 class="text-lg font-bold tracking-tight text-ink">{{ $order->order_reference }}</h2>
                <span
                    class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-semibold transition-colors duration-300"
                    :class="statusBadge"
                >
                    <span class="h-1.5 w-1.5 rounded-full bg-current opacity-70"></span>
                    <span x-text="statusLabel">{{ $order->status->label() }}</span>
                </span>
                <x-status-badge :status="$order->payment_status" />
                <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-[11px] font-semibold {{ $order->fulfillment_type->value === 'delivery' ? 'bg-sage-50 text-forest border border-sage-200' : 'bg-gold-light text-gold border border-amber-200' }}">
                    {{ $order->fulfillment_type->label() }}
                </span>
            </div>
            <p class="text-xs text-muted">
                Customer: <a href="{{ route('customers.show', $order->customer) }}" class="font-semibold text-ink hover:text-forest hover:underline">{{ $order->customer->name }}</a>
                &middot; Requested: <span class="font-medium text-ink">{{ $order->requested_date->format('M d, Y') }} {{ $order->requested_time }}</span>
                <template x-if="completedAt">
                    <span> &middot; Completed: <span class="font-semibold text-emerald-700" x-text="completedAt"></span></span>
                </template>
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @can('confirm', $order)
                <form method="POST" action="{{ route('orders.confirm', $order) }}">
                    @csrf
                    @method('PATCH')
                    <button type="submit" class="inline-flex items-center gap-1.5 rounded-xl bg-forest px-4 py-2 text-xs font-semibold text-white shadow-sm transition hover:bg-forest-hover">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="m5 12 5 5L20 7"/></svg>
                        Confirm Order
                    </button>
                </form>
            @endcan

            @can('update', $order)
                <a href="{{ route('orders.edit', $order) }}" class="rounded-xl border border-border-warm bg-white px-3.5 py-2 text-xs font-semibold text-ink transition hover:bg-cream-dark">
                    Edit Order
                </a>
            @endcan

            @can('cancel', $order)
                <x-confirm-modal
                    title="Cancel {{ $order->order_reference }}?"
                    message="Cancelling stops fulfillment progress. Payment records are always preserved for your audit trail."
                    confirm-text="Cancel Order"
                    :danger="true"
                    :action="route('orders.cancel', $order)"
                    method="PATCH"
                >
                    <x-slot:trigger>
                        <button type="button" class="rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700 transition hover:bg-rose-100">
                            Cancel
                        </button>
                    </x-slot:trigger>
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-ink">Cancellation Reason <span class="text-rose-500">*</span></label>
                        <textarea name="cancellation_reason" rows="2" required placeholder="e.g. Customer requested cancellation" class="w-full rounded-xl border border-border-warm px-3 py-2 text-sm focus:border-rose-400 focus:outline-none focus:ring-2 focus:ring-rose-200"></textarea>
                    </div>
                </x-confirm-modal>
            @endcan
        </div>
    </div>

    <div class="grid grid-cols-1 gap-6 xl:grid-cols-3">
        {{-- Left Column (2/3): Interactive Checklist + Order Items + Payments --}}
        <div class="space-y-6 xl:col-span-2">
            {{-- INTERACTIVE DELIVERY / PICKUP FULFILLMENT CHECKLIST --}}
            <div
                x-data="fulfillmentChecklist({
                    orderId: {{ $order->id }},
                    toggleUrlTemplate: @js(route('orders.checklist.toggle', ['order' => $order->id, 'stepKey' => '__STEP__'])),
                    csrfToken: @js(csrf_token()),
                    initial: @js($checklist),
                    isCancelled: @js($order->status->value === 'cancelled'),
                })"
                class="zoi-card overflow-hidden rounded-2xl"
            >
                <div class="border-b border-border-warm/80 bg-cream/40 px-5 py-4 sm:px-6">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-7 w-7 items-center justify-center rounded-lg {{ $order->fulfillment_type->value === 'delivery' ? 'bg-sage-100 text-forest' : 'bg-gold-light text-gold' }}">
                                    @if ($order->fulfillment_type->value === 'delivery')
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
                                    @else
                                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
                                    @endif
                                </span>
                                <h3 class="text-base font-bold tracking-tight text-ink">
                                    {{ $order->fulfillment_type === \App\Enums\FulfillmentType::Delivery ? 'Delivery Fulfillment Checklist' : 'Customer Pickup Checklist' }}
                                </h3>
                            </div>
                            <p class="mt-1 text-xs text-muted">
                                Check off each step as you go. Progress saves automatically and updates the order status.
                            </p>
                        </div>

                        <div class="text-right">
                            <p class="text-2xl font-bold tracking-tight" :class="state.progress_percent === 100 ? 'text-emerald-600' : 'text-forest'" x-text="state.progress_percent + '%'"></p>
                            <p class="text-[11px] font-medium text-muted">
                                <span x-text="state.completed_count"></span> completed &middot;
                                <span x-text="state.pending_count"></span> pending
                            </p>
                        </div>
                    </div>

                    {{-- Animated Progress Bar --}}
                    <div class="mt-4 h-2.5 w-full overflow-hidden rounded-full bg-cream-dark">
                        <div
                            class="h-full rounded-full transition-all duration-500 ease-[cubic-bezier(0.22,1,0.36,1)]"
                            :class="state.progress_percent === 100 ? 'bg-emerald-500' : 'bg-forest'"
                            :style="`width: ${state.progress_percent}%`"
                        ></div>
                    </div>
                </div>

                <div class="p-5 sm:p-6">
                    <div x-show="errorMessage" x-cloak class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2.5 text-xs font-medium text-rose-700" x-text="errorMessage"></div>

                    <ul class="space-y-2.5">
                        <template x-for="step in state.steps" :key="step.step_key">
                            <li>
                                <button
                                    type="button"
                                    @click="onToggle(step)"
                                    :disabled="isCancelled || busyStep === step.step_key"
                                    class="group flex w-full items-center gap-3.5 rounded-2xl border px-4 py-3.5 text-left transition-all duration-200 active:scale-[0.995] disabled:cursor-not-allowed disabled:opacity-60"
                                    :class="step.is_completed
                                        ? 'border-sage-200 bg-sage-50/60 hover:bg-sage-50'
                                        : 'border-border-warm bg-white hover:border-sage-200 hover:bg-cream/50'"
                                >
                                    {{-- Custom Touch-Friendly Animated Checkbox --}}
                                    <span
                                        class="flex h-6 w-6 shrink-0 items-center justify-center rounded-lg border-2 transition-all duration-200"
                                        :class="step.is_completed
                                            ? 'border-forest bg-forest text-white zoi-check-pop'
                                            : 'border-border-warm bg-white group-hover:border-forest/60'"
                                    >
                                        <svg x-show="busyStep === step.step_key" class="h-3.5 w-3.5 animate-spin text-current" viewBox="0 0 24 24" fill="none"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v8H4Z"/></svg>
                                        <svg x-show="step.is_completed && busyStep !== step.step_key" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path d="m5 12 5 5L20 7"/></svg>
                                    </span>

                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span
                                                class="text-sm font-semibold transition-colors"
                                                :class="step.is_completed ? 'text-forest line-through decoration-forest/40' : 'text-ink'"
                                                x-text="step.label"
                                            ></span>
                                            <span
                                                x-show="step.is_final"
                                                class="rounded-full bg-gold-light px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-gold"
                                            >Completes Order</span>
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted" x-show="step.is_completed && step.completed_at_formatted">
                                            Completed <span x-text="step.completed_at_formatted"></span>
                                            <template x-if="step.completed_by_name">
                                                <span> by <span class="font-medium text-ink" x-text="step.completed_by_name"></span></span>
                                            </template>
                                        </p>
                                        <p class="mt-0.5 text-[11px] text-muted/80" x-show="!step.is_completed">
                                            Pending &middot; Tap to mark completed
                                        </p>
                                    </div>

                                    <span
                                        class="hidden rounded-full px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider sm:inline-flex"
                                        :class="step.is_completed ? 'bg-white text-forest border border-sage-200' : 'bg-cream-dark text-muted'"
                                        x-text="step.is_completed ? 'Done' : 'Pending'"
                                    ></span>
                                </button>
                            </li>
                        </template>
                    </ul>

                    @if ($order->status->value === 'cancelled')
                        <p class="mt-4 rounded-xl bg-rose-50 px-4 py-2.5 text-xs font-medium text-rose-700">
                            This order is cancelled. Checklist steps are locked for historical accuracy.
                        </p>
                    @endif
                </div>

                {{-- Final Completion Confirmation Modal --}}
                <div
                    x-show="confirmModalOpen"
                    x-cloak
                    @keydown.escape.window="cancelFinalStep()"
                    x-transition:enter="transition ease-out duration-200"
                    x-transition:enter-start="opacity-0"
                    x-transition:enter-end="opacity-100"
                    x-transition:leave="transition ease-in duration-150"
                    x-transition:leave-start="opacity-100"
                    x-transition:leave-end="opacity-0"
                    class="fixed inset-0 z-50 flex items-center justify-center bg-ink/40 p-4 backdrop-blur-[2px]"
                    role="dialog"
                    aria-modal="true"
                >
                    <div
                        @click.outside="cancelFinalStep()"
                        class="w-full max-w-md rounded-2xl border border-border-warm bg-white p-6 shadow-xl"
                    >
                        <div class="flex items-start gap-3">
                            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-sage-50 text-forest">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg>
                            </div>
                            <div>
                                <h4 class="text-base font-bold text-ink">Mark Order Completed?</h4>
                                <p class="mt-1 text-sm text-muted">
                                    Confirm that <span class="font-semibold text-ink">{{ $order->order_reference }}</span> has been
                                    <span x-text="pendingFinalStep ? pendingFinalStep.label.toLowerCase() : 'completed'"></span>.
                                    This updates the order status to <strong class="text-forest">Completed</strong>.
                                </p>
                            </div>
                        </div>
                        <div class="mt-5 flex items-center justify-end gap-2.5">
                            <button type="button" @click="cancelFinalStep()" class="rounded-xl border border-border-warm px-4 py-2 text-xs font-semibold text-ink hover:bg-cream-dark">Not Yet</button>
                            <button type="button" @click="confirmFinalStep()" class="rounded-xl bg-forest px-4 py-2 text-xs font-semibold text-white hover:bg-forest-hover">Yes, Mark Completed</button>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Order Items Card --}}
            <x-card title="Order Items" subtitle="Original unit prices are snapshotted to protect historical accuracy" padding="p-0" class="overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border-warm/80 text-sm">
                        <thead class="bg-cream/60 text-left text-[11px] font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th class="px-5 py-3">Item</th>
                                <th class="px-5 py-3 text-right">Unit Price</th>
                                <th class="px-5 py-3 text-center">Qty</th>
                                <th class="px-5 py-3 text-right">Line Total</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border-warm/60 bg-white">
                            @foreach ($order->items as $item)
                                <tr>
                                    <td class="px-5 py-3.5">
                                        <p class="font-semibold text-ink">{{ $item->product_name_snapshot }}</p>
                                        <p class="text-xs text-muted">{{ $item->variant_name_snapshot }}</p>
                                        @if ($item->special_instructions)
                                            <p class="mt-1 text-xs italic text-gold">Note: {{ $item->special_instructions }}</p>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-right text-muted">₱{{ number_format((float) $item->unit_price, 2) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-center font-semibold text-ink">{{ $item->quantity }}</td>
                                    <td class="whitespace-nowrap px-5 py-3.5 text-right font-bold text-ink">₱{{ number_format((float) $item->line_total, 2) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-border-warm/80 bg-cream/40 px-5 py-4 text-sm">
                    <div class="ml-auto max-w-xs space-y-1.5">
                        <div class="flex justify-between text-muted">
                            <span>Subtotal</span>
                            <span>₱{{ number_format((float) $order->subtotal_amount, 2) }}</span>
                        </div>
                        @if ((float) $order->discount_amount > 0)
                            <div class="flex justify-between text-emerald-700">
                                <span>Discount {{ $order->discount_reason ? '('.$order->discount_reason.')' : '' }}</span>
                                <span>-₱{{ number_format((float) $order->discount_amount, 2) }}</span>
                            </div>
                        @endif
                        @if ((float) $order->delivery_fee > 0)
                            <div class="flex justify-between text-muted">
                                <span>Delivery Fee</span>
                                <span>₱{{ number_format((float) $order->delivery_fee, 2) }}</span>
                            </div>
                        @endif
                        <div class="flex justify-between border-t border-border-warm pt-2 text-base font-bold text-ink">
                            <span>Total Due</span>
                            <span>₱{{ number_format((float) $order->total_amount, 2) }}</span>
                        </div>
                        <div class="flex justify-between text-xs font-medium text-forest">
                            <span>Paid</span>
                            <span>₱{{ number_format((float) $order->amount_paid, 2) }}</span>
                        </div>
                        <div class="flex justify-between text-xs font-bold {{ $order->remainingBalance() > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                            <span>Remaining Balance</span>
                            <span>₱{{ number_format($order->remainingBalance(), 2) }}</span>
                        </div>
                    </div>
                </div>
            </x-card>

            {{-- Payment History --}}
            <x-card title="Payment History" subtitle="Every payment, down payment, refund, and void is preserved" padding="p-0" class="overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border-warm/80 text-sm">
                        <thead class="bg-cream/60 text-left text-[11px] font-semibold uppercase tracking-wider text-muted">
                            <tr>
                                <th class="px-5 py-3">Date</th>
                                <th class="px-5 py-3">Type / Method</th>
                                <th class="px-5 py-3">Reference</th>
                                <th class="px-5 py-3 text-right">Amount</th>
                                <th class="px-5 py-3 text-right">Status / Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border-warm/60 bg-white">
                            @forelse ($order->payments->sortByDesc('paid_at') as $payment)
                                <tr class="{{ $payment->status->value === 'voided' ? 'opacity-60' : '' }}">
                                    <td class="whitespace-nowrap px-5 py-3 text-xs text-muted">{{ $payment->paid_at->format('M d, Y g:i A') }}</td>
                                    <td class="px-5 py-3">
                                        <p class="text-xs font-semibold text-ink">{{ $payment->payment_type->label() }}</p>
                                        <p class="text-[11px] text-muted">{{ $payment->payment_method->label() }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-xs text-muted">{{ $payment->reference_number ?: '—' }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right font-bold {{ $payment->payment_type->value === 'refund' ? 'text-rose-600' : 'text-ink' }}">
                                        {{ $payment->payment_type->value === 'refund' ? '-' : '' }}₱{{ number_format((float) $payment->amount, 2) }}
                                    </td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right">
                                        @if ($payment->status->value === 'posted')
                                            <x-confirm-modal
                                                title="Void payment?"
                                                message="Voiding preserves this record in the ledger and recalculates the order balance."
                                                confirm-text="Void Payment"
                                                :danger="true"
                                                :action="route('payments.void', $payment)"
                                                method="PATCH"
                                            >
                                                <x-slot:trigger>
                                                    <button type="button" class="text-xs font-semibold text-rose-600 hover:underline">Void</button>
                                                </x-slot:trigger>
                                                <div>
                                                    <label class="mb-1 block text-xs font-semibold text-ink">Reason</label>
                                                    <input type="text" name="void_reason" required placeholder="e.g. Duplicate entry" class="w-full rounded-xl border border-border-warm px-3 py-2 text-sm">
                                                </div>
                                            </x-confirm-modal>
                                        @else
                                            <span class="rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-semibold text-rose-700">Voided</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-5 py-6 text-center text-xs text-muted">No payments recorded yet.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>

        {{-- Right Column (1/3): Record Payment, Logistics, Activity --}}
        <div class="space-y-6">
            {{-- Record Payment Form --}}
            @if ($order->status->value !== 'cancelled' && ($order->remainingBalance() > 0 || (float) $order->amount_paid > 0))
                <x-card title="Record Payment" subtitle="Balance due: ₱{{ number_format($order->remainingBalance(), 2) }}">
                    <form method="POST" action="{{ route('orders.payments.store', $order) }}" class="space-y-3.5">
                        @csrf
                        <input type="hidden" name="idempotency_key" value="{{ $paymentIdempotencyKey }}">

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-ink">Payment Type</label>
                            <select name="payment_type" class="w-full rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                                @if ($order->remainingBalance() > 0)
                                    <option value="down_payment">Down Payment</option>
                                    <option value="payment" selected>Payment / Balance</option>
                                @endif
                                @if ((float) $order->amount_paid > 0)
                                    <option value="refund">Refund</option>
                                @endif
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-ink">Amount (₱)</label>
                            <input
                                type="number"
                                name="amount"
                                step="0.01"
                                min="0.01"
                                value="{{ number_format($order->remainingBalance() > 0 ? $order->remainingBalance() : (float) $order->amount_paid, 2, '.', '') }}"
                                required
                                class="w-full rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm font-semibold focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10"
                            >
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-ink">Method</label>
                            <select name="payment_method" class="w-full rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                                @foreach ($paymentMethods as $method)
                                    <option value="{{ $method->value }}">{{ $method->label() }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-ink">Reference # <span class="font-normal text-muted">(optional)</span></label>
                            <input type="text" name="reference_number" placeholder="GCash / bank ref #" class="w-full rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-semibold text-ink">Notes <span class="font-normal text-muted">(optional)</span></label>
                            <input type="text" name="notes" placeholder="Optional note" class="w-full rounded-xl border border-border-warm bg-cream/50 px-3 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                        </div>

                        <button type="submit" class="w-full rounded-xl bg-forest px-4 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-forest-hover active:scale-[0.99]">
                            Save Payment
                        </button>
                    </form>
                </x-card>
            @endif

            {{-- Fulfillment Details Card --}}
            <x-card title="{{ $order->fulfillment_type->label() }} Details">
                <dl class="space-y-2.5 text-xs">
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted">Recipient</dt>
                        <dd class="font-semibold text-ink">{{ $order->delivery?->recipient_name ?? $order->customer->name }}</dd>
                    </div>
                    <div class="flex justify-between gap-2">
                        <dt class="text-muted">Contact</dt>
                        <dd class="font-semibold text-ink">{{ $order->delivery?->recipient_phone ?? $order->customer->phone }}</dd>
                    </div>
                    @if ($order->fulfillment_type->value === 'delivery')
                        <div class="border-t border-border-warm/60 pt-2">
                            <dt class="text-muted">Delivery Address</dt>
                            <dd class="mt-1 font-medium text-ink">{{ $order->delivery?->delivery_address ?: ($order->customer->address ?: 'No address provided') }}</dd>
                        </div>
                    @endif
                    @if ($order->special_instructions)
                        <div class="border-t border-border-warm/60 pt-2">
                            <dt class="text-muted">Special Instructions</dt>
                            <dd class="mt-1 rounded-xl bg-gold-light/70 p-2.5 font-medium text-ink">{{ $order->special_instructions }}</dd>
                        </div>
                    @endif
                </dl>
            </x-card>

            {{-- Activity Timeline --}}
            <x-card title="Activity Timeline">
                <div class="space-y-3">
                    @forelse ($order->activityLogs->sortByDesc('created_at')->take(8) as $log)
                        <div class="border-l-2 border-sage-200 pl-3 text-xs">
                            <p class="font-medium text-ink">{{ $log->description }}</p>
                            <p class="mt-0.5 text-[11px] text-muted">{{ $log->created_at->format('M d, g:i A') }} {{ $log->user ? '· '.$log->user->name : '' }}</p>
                        </div>
                    @empty
                        <p class="text-xs text-muted">No activity recorded yet.</p>
                    @endforelse
                </div>
            </x-card>
        </div>
    </div>
</div>
@endsection
