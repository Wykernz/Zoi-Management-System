@php
    $existingItems = $order->items->map(fn ($item) => [
        'product_variant_id' => (string) $item->product_variant_id,
        'quantity' => $item->quantity,
        'special_instructions' => $item->special_instructions ?? '',
    ])->values()->all();
    $initialItems = old('items', $existingItems);
    $initialType = old('fulfillment_type', $order->fulfillment_type->value);
@endphp
<x-app-layout title="Edit Order" :heading="'Edit ' . $order->order_reference">
    <form
        method="POST"
        action="{{ route('orders.update', $order) }}"
        class="grid gap-6 lg:grid-cols-3"
        x-data="{
            fulfillmentType: @js($initialType),
            deliveryFee: {{ json_encode((float) old('delivery_fee', $order->delivery_fee)) }},
            discountAmount: {{ json_encode((float) old('discount_amount', $order->discount_amount)) }},
            canEditItems: {{ json_encode($canEditItems) }},
            lockedSubtotal: {{ json_encode((float) $order->subtotal_amount) }},
            variants: @js($variants),
            items: @js(array_values($initialItems)),
            variantPrice(id) {
                const found = this.variants.find(v => String(v.id) === String(id));
                return found ? Number(found.price) : 0;
            },
            lineTotal(item) {
                return this.variantPrice(item.product_variant_id) * Math.max(1, Number(item.quantity || 1));
            },
            get subtotal() {
                if (!this.canEditItems) return this.lockedSubtotal;
                return this.items.reduce((sum, item) => sum + this.lineTotal(item), 0);
            },
            get activeDeliveryFee() {
                return this.fulfillmentType === 'delivery' ? Math.max(0, Number(this.deliveryFee || 0)) : 0;
            },
            get grandTotal() {
                return Math.max(0, this.subtotal - Math.max(0, Number(this.discountAmount || 0)) + this.activeDeliveryFee);
            },
            formatMoney(val) {
                return '₱' + Number(val || 0).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            },
            addItem() {
                this.items.push({ product_variant_id: '', quantity: 1, special_instructions: '' });
            },
            removeItem(index) {
                if (this.items.length > 1) {
                    this.items.splice(index, 1);
                }
            }
        }"
    >
        @csrf
        @method('PUT')

        <div class="space-y-6 lg:col-span-2">
            <x-card title="Order Items" :subtitle="$canEditItems ? 'Draft and pending orders can update line items.' : 'Items are locked after confirmation to protect kitchen production records.'">
                @if ($canEditItems)
                    <x-slot:header>
                        <button
                            type="button"
                            @click="addItem()"
                            class="rounded-lg bg-forest-soft px-3 py-1.5 text-xs font-semibold text-forest hover:bg-forest hover:text-white"
                        >
                            + Add Product
                        </button>
                    </x-slot:header>

                    <div class="space-y-3">
                        <template x-for="(item, index) in items" :key="index">
                            <div class="rounded-lg border border-warm-border bg-cream/40 p-3">
                                <div class="grid gap-3 sm:grid-cols-12 sm:items-end">
                                    <div class="sm:col-span-6">
                                        <label class="block text-xs font-medium text-gray-600">Product &amp; Variant</label>
                                        <select
                                            :name="`items[${index}][product_variant_id]`"
                                            x-model="item.product_variant_id"
                                            required
                                            class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm focus:border-forest focus:outline-none"
                                        >
                                            <option value="">Select product variant...</option>
                                            <template x-for="v in variants" :key="v.id">
                                                <option :value="v.id" x-text="v.label"></option>
                                            </template>
                                        </select>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block text-xs font-medium text-gray-600">Qty</label>
                                        <input
                                            type="number"
                                            min="1"
                                            :name="`items[${index}][quantity]`"
                                            x-model="item.quantity"
                                            required
                                            class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3 py-2 text-sm focus:border-forest focus:outline-none"
                                        >
                                    </div>
                                    <div class="sm:col-span-3">
                                        <p class="text-xs font-medium text-gray-500">Line Subtotal</p>
                                        <p class="mt-2 text-sm font-semibold text-gray-900" x-text="formatMoney(lineTotal(item))"></p>
                                    </div>
                                    <div class="sm:col-span-1 sm:text-right">
                                        <button type="button" @click="removeItem(index)" x-show="items.length > 1" class="text-xs font-medium text-rose-600">
                                            Remove
                                        </button>
                                    </div>
                                </div>
                                <input
                                    type="text"
                                    :name="`items[${index}][special_instructions]`"
                                    x-model="item.special_instructions"
                                    placeholder="Item note (optional)..."
                                    class="mt-2 block w-full rounded-lg border border-warm-border bg-white px-3 py-1.5 text-xs focus:border-forest focus:outline-none"
                                >
                            </div>
                        </template>
                    </div>
                @else
                    <div class="divide-y divide-warm-border text-sm">
                        @foreach ($order->items as $item)
                            <div class="flex items-center justify-between py-2.5">
                                <div>
                                    <p class="font-medium text-gray-900">{{ $item->product_name_snapshot }} — {{ $item->variant_name_snapshot }}</p>
                                    <p class="text-xs text-gray-500">{{ $item->quantity }} × ₱{{ number_format((float) $item->unit_price, 2) }}</p>
                                </div>
                                <p class="font-semibold text-gray-900">₱{{ number_format((float) $item->line_total, 2) }}</p>
                            </div>
                        @endforeach
                    </div>
                @endif
            </x-card>

            <x-card title="Pickup / Delivery & Schedule">
                <input type="hidden" name="fulfillment_type" :value="fulfillmentType">
                <div class="mb-4 inline-flex rounded-lg border border-warm-border bg-cream/60 p-1 text-xs font-medium">
                    <button
                        type="button"
                        @click="fulfillmentType = 'pickup'"
                        :class="fulfillmentType === 'pickup' ? 'bg-forest text-white' : 'text-gray-600'"
                        class="rounded-md px-3.5 py-1.5"
                    >
                        Pickup
                    </button>
                    <button
                        type="button"
                        @click="fulfillmentType = 'delivery'"
                        :class="fulfillmentType === 'delivery' ? 'bg-forest text-white' : 'text-gray-600'"
                        class="rounded-md px-3.5 py-1.5"
                    >
                        Delivery
                    </button>
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="requested_date" class="block text-sm font-medium text-gray-700">Requested Date</label>
                        <input
                            id="requested_date"
                            name="requested_date"
                            type="date"
                            required
                            value="{{ old('requested_date', $order->requested_date->toDateString()) }}"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>
                    <div>
                        <label for="requested_time" class="block text-sm font-medium text-gray-700">Requested Time</label>
                        <input
                            id="requested_time"
                            name="requested_time"
                            type="time"
                            value="{{ old('requested_time', $order->requested_time ? substr($order->requested_time, 0, 5) : '') }}"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>
                </div>

                <div x-show="fulfillmentType === 'delivery'" x-cloak class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="delivery_address" class="block text-sm font-medium text-gray-700">Delivery Address</label>
                        <textarea id="delivery_address" name="delivery_address" rows="2" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm">{{ old('delivery_address', $order->delivery?->delivery_address) }}</textarea>
                    </div>
                    <div>
                        <label for="recipient_name" class="block text-sm font-medium text-gray-700">Recipient Name</label>
                        <input id="recipient_name" name="recipient_name" type="text" value="{{ old('recipient_name', $order->delivery?->recipient_name) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm">
                    </div>
                    <div>
                        <label for="recipient_phone" class="block text-sm font-medium text-gray-700">Recipient Phone</label>
                        <input id="recipient_phone" name="recipient_phone" type="text" value="{{ old('recipient_phone', $order->delivery?->recipient_phone) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm">
                    </div>
                </div>

                <div class="mt-4">
                    <label for="special_instructions" class="block text-sm font-medium text-gray-700">Special Instructions</label>
                    <textarea id="special_instructions" name="special_instructions" rows="2" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm">{{ old('special_instructions', $order->special_instructions) }}</textarea>
                </div>
            </x-card>
        </div>

        <div>
            <x-card title="Updated Totals" class="sticky top-20">
                <div class="space-y-3 text-sm">
                    <div class="flex justify-between text-gray-600">
                        <span>Subtotal</span>
                        <span class="font-medium text-gray-900" x-text="formatMoney(subtotal)"></span>
                    </div>

                    @can('orders.apply_discount')
                        <div class="border-t border-warm-border pt-3">
                            <label class="block text-xs font-medium text-gray-600">Discount (₱)</label>
                            <input name="discount_amount" type="number" step="0.01" min="0" x-model="discountAmount" class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-1.5 text-sm">
                            <input name="discount_reason" type="text" value="{{ old('discount_reason', $order->discount_reason) }}" placeholder="Reason" class="mt-2 block w-full rounded-lg border border-warm-border px-3 py-1.5 text-xs">
                        </div>
                    @endcan

                    <div x-show="fulfillmentType === 'delivery'" x-cloak class="border-t border-warm-border pt-3">
                        <label class="block text-xs font-medium text-gray-600">Delivery Fee (₱)</label>
                        <input name="delivery_fee" type="number" step="0.01" min="0" x-model="deliveryFee" class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-1.5 text-sm">
                    </div>

                    <div class="flex justify-between border-t border-warm-border pt-3 text-base font-semibold text-forest">
                        <span>Total</span>
                        <span x-text="formatMoney(grandTotal)"></span>
                    </div>
                </div>

                <div class="mt-5 space-y-2">
                    <button type="submit" class="w-full rounded-lg bg-forest px-4 py-2.5 text-sm font-semibold text-white hover:bg-forest-dark">
                        Save Changes
                    </button>
                    <a href="{{ route('orders.show', $order) }}" class="block w-full rounded-lg border border-warm-border px-4 py-2 text-center text-sm font-medium text-gray-700 hover:bg-cream">
                        Cancel
                    </a>
                </div>
            </x-card>
        </div>
    </form>
</x-app-layout>
