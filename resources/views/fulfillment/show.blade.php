<x-app-layout :title="'QC — ' . $order->order_reference" :heading="'Fulfillment Check — ' . $order->order_reference">
    <x-slot:actions>
        <a href="{{ route('fulfillment.index') }}" class="rounded-lg border border-warm-border bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream">
            ← Back to Queue
        </a>
        @if ($order->delivery && auth()->user()->hasPermission('deliveries.view'))
            <a href="{{ route('deliveries.show', $order->delivery) }}" class="rounded-lg bg-forest-soft px-4 py-2 text-sm font-medium text-forest hover:bg-forest hover:text-white">
                View {{ $order->fulfillment_type->label() }}
            </a>
        @endif
    </x-slot:actions>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <div class="rounded-xl border border-warm-border bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Customer &amp; Method</p>
            <p class="mt-1 font-semibold text-gray-900">{{ $order->customer->name }}</p>
            <p class="text-xs text-gray-500">{{ $order->fulfillment_type->label() }} · Due {{ $order->requested_date->format('M d, Y') }}</p>
        </div>
        <div class="rounded-xl border border-warm-border bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Order Fulfillment Status</p>
            <div class="mt-2"><x-status-badge :enum="$order->fulfillment_status" /></div>
        </div>
        <div class="rounded-xl border border-warm-border bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase tracking-wider text-gray-500">Delivery / Pickup Gate</p>
            <p class="mt-1 text-sm font-semibold {{ $order->fulfillment_status->isReadyForHandoff() ? 'text-emerald-700' : 'text-amber-700' }}">
                {{ $order->fulfillment_status->isReadyForHandoff() ? 'Unlocked — Ready for Handoff' : 'Locked until all items verified' }}
            </p>
        </div>
    </div>

    <div class="space-y-6">
        @foreach ($order->items as $item)
            @php
                $kitchenCompleted = (int) ($item->productionTask?->quantity_completed ?? 0);
                $verified = $item->verifiedQuantity();
                $remainingToVerify = max(0, $item->quantity - $verified);
                $availableToInspect = max(0, $kitchenCompleted - $verified);
                $hasException = $item->fulfillmentChecks->contains('is_exception', true);
                $isComplete = $verified >= $item->quantity || $hasException;
            @endphp

            <x-card :title="$item->product_name_snapshot . ' — ' . $item->variant_name_snapshot">
                <x-slot:header>
                    @if ($hasException)
                        <x-status-badge label="Exception Approved" classes="bg-gold-soft text-gold-dark border border-gold/40" />
                    @elseif ($verified >= $item->quantity)
                        <x-status-badge label="Fully Verified" classes="bg-emerald-50 text-emerald-800 border border-emerald-200" />
                    @elseif ($verified > 0)
                        <x-status-badge label="Partially Verified" classes="bg-amber-50 text-amber-800 border border-amber-200" />
                    @else
                        <x-status-badge label="Pending Verification" classes="bg-gray-100 text-gray-700 border border-gray-200" />
                    @endif
                </x-slot:header>

                <div class="mb-5 grid gap-3 sm:grid-cols-5">
                    <div class="rounded-lg bg-cream p-3 text-center">
                        <p class="text-[11px] font-medium uppercase text-gray-500">Ordered</p>
                        <p class="mt-1 text-xl font-semibold text-gray-900">{{ $item->quantity }}</p>
                    </div>
                    <div class="rounded-lg bg-sky-50 p-3 text-center">
                        <p class="text-[11px] font-medium uppercase text-sky-700">Kitchen Done</p>
                        <p class="mt-1 text-xl font-semibold text-sky-900">{{ $kitchenCompleted }}</p>
                    </div>
                    <div class="rounded-lg bg-emerald-50 p-3 text-center">
                        <p class="text-[11px] font-medium uppercase text-emerald-700">Verified</p>
                        <p class="mt-1 text-xl font-semibold text-emerald-900">{{ $verified }}</p>
                    </div>
                    <div class="rounded-lg bg-forest-soft p-3 text-center">
                        <p class="text-[11px] font-medium uppercase text-forest">Ready to Inspect</p>
                        <p class="mt-1 text-xl font-semibold text-forest">{{ $availableToInspect }}</p>
                    </div>
                    <div class="rounded-lg bg-amber-50 p-3 text-center">
                        <p class="text-[11px] font-medium uppercase text-amber-700">Remaining</p>
                        <p class="mt-1 text-xl font-semibold text-amber-900">{{ $remainingToVerify }}</p>
                    </div>
                </div>

                @if (! $isComplete && $order->status !== \App\Enums\OrderStatus::Cancelled)
                    @can('fulfillment.verify')
                        <form method="POST" action="{{ route('fulfillment.checks.store', [$order, $item]) }}" class="rounded-xl border border-warm-border bg-cream/40 p-4">
                            @csrf
                            <h4 class="mb-3 text-sm font-semibold text-gray-900">Record Quality Check</h4>
                            <div class="grid gap-3 sm:grid-cols-4">
                                <div>
                                    <label class="block text-xs font-medium text-gray-600">Verified Good (+)</label>
                                    <input name="quantity_verified" type="number" min="0" max="{{ $availableToInspect }}" value="{{ min($availableToInspect, $remainingToVerify) }}" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600">Missing</label>
                                    <input name="quantity_missing" type="number" min="0" value="0" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600">Damaged (→ Rework)</label>
                                    <input name="quantity_damaged" type="number" min="0" value="0" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                                </div>
                                <div>
                                    <label class="block text-xs font-medium text-gray-600">Rejected (→ Rework)</label>
                                    <input name="quantity_rejected" type="number" min="0" value="0" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                                </div>
                            </div>
                            <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end">
                                <div class="flex-1">
                                    <label class="block text-xs font-medium text-gray-600">Remarks (required if missing/damaged/rejected)</label>
                                    <input name="remarks" type="text" placeholder="Packaging check, frosting condition, or damage details..." class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                                </div>
                                <button type="submit" class="rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white hover:bg-forest-dark">
                                    Save Check
                                </button>
                            </div>
                        </form>
                    @endcan

                    @can('fulfillment.approve_exception')
                        <div x-data="{ open: false }" class="mt-3">
                            <button type="button" @click="open = true" class="text-xs font-semibold text-gold-dark hover:underline">
                                + Approve Fulfillment Exception (Admin Only)
                            </button>
                            <div x-show="open" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-gray-900/50 px-4" @keydown.escape.window="open = false">
                                <div @click.outside="open = false" class="w-full max-w-md rounded-xl border border-warm-border bg-white p-6 shadow-lg">
                                    <h3 class="text-base font-semibold text-gray-900">Approve Fulfillment Exception</h3>
                                    <p class="mt-1 text-xs text-gray-600">Allows this order to proceed to delivery/pickup without 100% verified quantity (e.g., customer accepted partial quantity with refund).</p>
                                    <form method="POST" action="{{ route('fulfillment.exceptions.store', [$order, $item]) }}" class="mt-4 space-y-4">
                                        @csrf
                                        <div>
                                            <label class="block text-xs font-medium uppercase tracking-wider text-gray-500">Approval Reason</label>
                                            <textarea name="exception_reason" rows="3" required class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm"></textarea>
                                        </div>
                                        <div class="flex justify-end gap-2">
                                            <button type="button" @click="open = false" class="rounded-lg border border-warm-border px-3 py-1.5 text-sm">Cancel</button>
                                            <button type="submit" class="rounded-lg bg-gold-dark px-3 py-1.5 text-sm font-semibold text-white">Approve Exception</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </div>
                    @endcan
                @endif

                {{-- Verification History --}}
                @if ($item->fulfillmentChecks->isNotEmpty())
                    <div class="mt-4 border-t border-warm-border pt-3">
                        <p class="mb-2 text-xs font-semibold uppercase tracking-wider text-gray-500">Verification Log</p>
                        <ul class="space-y-2 text-xs">
                            @foreach ($item->fulfillmentChecks->sortByDesc('checked_at') as $check)
                                <li class="rounded-lg border border-warm-border bg-white px-3 py-2">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <span class="font-semibold text-gray-900">
                                            {{ $check->check_status->label() }}
                                            @unless ($check->is_exception)
                                                — Verified: {{ $check->quantity_verified }}
                                                @if ($check->quantity_missing > 0) · Missing: {{ $check->quantity_missing }} @endif
                                                @if ($check->quantity_damaged > 0) · Damaged: {{ $check->quantity_damaged }} @endif
                                                @if ($check->quantity_rejected > 0) · Rejected: {{ $check->quantity_rejected }} @endif
                                            @endunless
                                        </span>
                                        <span class="text-gray-400">
                                            By {{ $check->checker->name }} · {{ $check->checked_at->format('M d, Y H:i') }}
                                        </span>
                                    </div>
                                    @if ($check->remarks)
                                        <p class="mt-1 text-gray-600">{{ $check->remarks }}</p>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </x-card>
        @endforeach
    </div>
</x-app-layout>
