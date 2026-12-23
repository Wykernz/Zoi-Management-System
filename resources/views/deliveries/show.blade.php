@php
    $order = $delivery->order;
    $isFulfillmentReady = $order->fulfillment_status->isReadyForHandoff();
    $isFinished = in_array($delivery->status, [\App\Enums\DeliveryStatus::Delivered, \App\Enums\DeliveryStatus::PickedUp, \App\Enums\DeliveryStatus::Cancelled], true);
@endphp
<x-app-layout :title="$delivery->method->label() . ' — ' . $order->order_reference" :heading="$delivery->method->label() . ' — ' . $order->order_reference">
    <x-slot:actions>
        <a href="{{ route('deliveries.index') }}" class="rounded-lg border border-warm-border bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream">
            ← Back to Queue
        </a>
    </x-slot:actions>

    @if ($order->remainingBalance() > 0 && ! $isFinished)
        <div class="mb-5 rounded-xl border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <strong>Remaining Balance Due: ₱{{ number_format($order->remainingBalance(), 2) }}</strong>
            @if ($requireFullPayment)
                <span class="block text-xs">Store policy requires full payment before confirming handoff.</span>
            @else
                <span class="block text-xs">Please collect balance upon handoff if COD / Pay on Pickup.</span>
            @endif
        </div>
    @endif

    @if (! $isFulfillmentReady && ! $isFinished)
        <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-900">
            <strong>Locked — Awaiting Fulfillment Verification:</strong>
            This order's status is currently <em>{{ $order->fulfillment_status->label() }}</em>. Delivery or pickup cannot be confirmed until Fulfillment finishes verifying all items (or an Admin approves an exception).
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card title="{{ $delivery->method->label() }} Information">
                <x-slot:header>
                    <x-status-badge :enum="$delivery->status" />
                </x-slot:header>

                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Recipient</dt>
                        <dd class="mt-0.5 font-semibold text-gray-900">{{ $delivery->recipient_name ?: $order->customer->name }}</dd>
                        <dd class="text-xs text-gray-600">{{ $delivery->recipient_phone ?: $order->customer->phone }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Scheduled Date &amp; Time</dt>
                        <dd class="mt-0.5 font-medium text-gray-900">
                            {{ $delivery->scheduled_date->format('F d, Y') }}
                            {{ $delivery->scheduled_time ? 'at '.substr($delivery->scheduled_time, 0, 5) : '' }}
                        </dd>
                    </div>
                    @if ($delivery->method === \App\Enums\FulfillmentType::Delivery)
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Delivery Address</dt>
                            <dd class="mt-0.5 text-gray-800">{{ $delivery->delivery_address }}</dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Assigned Rider</dt>
                        <dd class="mt-0.5 text-gray-800">{{ $delivery->assignedUser?->name ?: 'Unassigned' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Delivery Attempts</dt>
                        <dd class="mt-0.5 text-gray-800">{{ $delivery->attempt_count }}</dd>
                    </div>
                    @if ($delivery->confirmed_at)
                        <div class="sm:col-span-2 rounded-lg bg-emerald-50 p-3 text-emerald-900">
                            <strong>Confirmed {{ $delivery->status->label() }}</strong> by {{ $delivery->confirmedBy?->name ?? 'Staff' }} on {{ $delivery->confirmed_at->format('M d, Y H:i') }}.
                        </div>
                    @endif
                    @if ($delivery->remarks)
                        <div class="sm:col-span-2">
                            <dt class="text-xs font-medium uppercase tracking-wider text-gray-500">Remarks</dt>
                            <dd class="mt-0.5 whitespace-pre-line text-gray-700">{{ $delivery->remarks }}</dd>
                        </div>
                    @endif
                </dl>
            </x-card>

            {{-- Status Action Controls --}}
            @can('updateStatus', $delivery)
                @if (! $isFinished && $isFulfillmentReady)
                    <x-card title="Update {{ $delivery->method->label() }} Status">
                        <div class="space-y-4">
                            @if ($delivery->method === \App\Enums\FulfillmentType::Pickup)
                                <form method="POST" action="{{ route('deliveries.status', $delivery) }}" class="space-y-3">
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="status" value="{{ \App\Enums\DeliveryStatus::PickedUp->value }}">
                                    <input type="text" name="remarks" placeholder="Pickup remarks (optional)..." class="block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm">
                                    <button type="submit" class="rounded-lg bg-forest px-5 py-2.5 text-sm font-semibold text-white hover:bg-forest-dark">
                                        Confirm Picked Up
                                    </button>
                                </form>
                            @else
                                @if ($delivery->status === \App\Enums\DeliveryStatus::ReadyForDelivery)
                                    <form method="POST" action="{{ route('deliveries.status', $delivery) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ \App\Enums\DeliveryStatus::OutForDelivery->value }}">
                                        <button type="submit" class="rounded-lg bg-forest px-5 py-2.5 text-sm font-semibold text-white hover:bg-forest-dark">
                                            Mark Out for Delivery
                                        </button>
                                    </form>
                                @endif

                                @if ($delivery->status === \App\Enums\DeliveryStatus::OutForDelivery)
                                    <form method="POST" action="{{ route('deliveries.status', $delivery) }}" class="space-y-3">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ \App\Enums\DeliveryStatus::Delivered->value }}">
                                        <input type="text" name="remarks" placeholder="Delivery confirmation notes (optional)..." class="block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm">
                                        <button type="submit" class="rounded-lg bg-emerald-700 px-5 py-2.5 text-sm font-semibold text-white hover:bg-emerald-800">
                                            Confirm Delivered
                                        </button>
                                    </form>

                                    <form method="POST" action="{{ route('deliveries.status', $delivery) }}" class="border-t border-warm-border pt-4 space-y-3">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="status" value="{{ \App\Enums\DeliveryStatus::FailedDelivery->value }}">
                                        <label class="block text-xs font-medium uppercase tracking-wider text-rose-700">Report Failed Delivery</label>
                                        <input type="text" name="remarks" required placeholder="Reason (required, e.g., recipient unreachable)..." class="block w-full rounded-lg border border-rose-200 px-3.5 py-2 text-sm">
                                        <button type="submit" class="rounded-lg border border-rose-200 px-4 py-2 text-sm font-medium text-rose-700 hover:bg-rose-50">
                                            Mark Failed Delivery
                                        </button>
                                    </form>
                                @endif
                            @endif
                        </div>
                    </x-card>
                @endif
            @endcan
        </div>

        <div class="space-y-6">
            {{-- Items Checklist --}}
            <x-card title="Order Items">
                <ul class="space-y-2 text-sm">
                    @foreach ($order->items as $item)
                        <li class="flex justify-between gap-2">
                            <span>{{ $item->product_name_snapshot }} <span class="text-xs text-gray-500">({{ $item->variant_name_snapshot }})</span></span>
                            <span class="font-semibold text-gray-900">×{{ $item->quantity }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-card>

            {{-- Admin / Order Staff Rider Assignment --}}
            @can('assign', $delivery)
                <x-card title="Schedule & Rider Assignment">
                    <form method="POST" action="{{ route('deliveries.assign', $delivery) }}" class="space-y-3">
                        @csrf
                        @method('PATCH')

                        @if ($delivery->method === \App\Enums\FulfillmentType::Delivery)
                            <div>
                                <label class="block text-xs font-medium text-gray-600">Assigned Rider</label>
                                <select name="assigned_to" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm">
                                    <option value="">Unassigned</option>
                                    @foreach ($riders as $rider)
                                        <option value="{{ $rider->id }}" @selected($delivery->assigned_to === $rider->id)>{{ $rider->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <div>
                            <label class="block text-xs font-medium text-gray-600">Scheduled Date</label>
                            <input type="date" name="scheduled_date" value="{{ $delivery->scheduled_date->toDateString() }}" required class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm">
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-gray-600">Scheduled Time</label>
                            <input type="time" name="scheduled_time" value="{{ $delivery->scheduled_time ? substr($delivery->scheduled_time, 0, 5) : '' }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-2 text-sm">
                        </div>

                        <button type="submit" class="w-full rounded-lg bg-forest-soft px-4 py-2 text-sm font-semibold text-forest hover:bg-forest hover:text-white">
                            Save Assignment
                        </button>
                    </form>
                </x-card>
            @endcan
        </div>
    </div>
</x-app-layout>
