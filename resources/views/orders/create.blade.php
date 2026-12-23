@php
    $initialItems = old('items', [
        ['product_variant_id' => '', 'quantity' => 1, 'special_instructions' => ''],
    ]);
    $initialCustomerMode = old('customer_mode', 'existing');
    $initialType = old('fulfillment_type', 'pickup');
    $initialDeliveryFee = old('delivery_fee', $initialType === 'delivery' ? $defaultDeliveryFee : 0);
@endphp
<x-app-layout title="New Order" heading="Create New Order">
    <form
        method="POST"
        action="{{ route('orders.store') }}"
        class="grid gap-6 lg:grid-cols-3"
        x-data="{
            customerMode: @js($initialCustomerMode),
            fulfillmentType: @js($initialType),
            defaultDeliveryFee: {{ json_encode($defaultDeliveryFee) }},
            deliveryFee: {{ json_encode((float) $initialDeliveryFee) }},
            discountAmount: {{ json_encode((float) old('discount_amount', 0)) }},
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
            setFulfillmentType(type) {
                this.fulfillmentType = type;
                if (type === 'delivery' && Number(this.deliveryFee) === 0) {
                    this.deliveryFee = this.defaultDeliveryFee;
                }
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

        <div class="space-y-6 lg:col-span-2">
            {{-- Customer Selection --}}
            <x-card title="1. Customer">
                <input type="hidden" name="customer_mode" :value="customerMode">
                <div class="mb-4 inline-flex rounded-lg border border-warm-border bg-cream/60 p-1 text-xs font-medium">
                    <button
                        type="button"
                        @click="customerMode = 'existing'"
                        :class="customerMode === 'existing' ? 'bg-forest text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                        class="rounded-md px-3.5 py-1.5 transition"
                    >
                        Existing Customer
                    </button>
                    <button
                        type="button"
                        @click="customerMode = 'new'"
                        :class="customerMode === 'new' ? 'bg-forest text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                        class="rounded-md px-3.5 py-1.5 transition"
                    >
                        + Register New Customer
                    </button>
                </div>

                <div x-show="customerMode === 'existing'">
                    <label for="customer_id" class="block text-sm font-medium text-gray-700">Select Customer</label>
                    <select
                        id="customer_id"
                        name="customer_id"
                        class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3.5 py-2 text-sm focus:border-forest focus:outline-none focus:ring-2 focus:ring-forest/20"
                    >
                        <option value="">Choose a customer...</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected(old('customer_id', $selectedCustomerId) == $customer->id)>
                                {{ $customer->name }} ({{ $customer->phone }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div x-show="customerMode === 'new'" x-cloak class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Customer Name</label>
                        <input
                            type="text"
                            name="new_customer_name"
                            value="{{ old('new_customer_name') }}"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Contact Number</label>
                        <input
                            type="text"
                            name="new_customer_phone"
                            value="{{ old('new_customer_phone') }}"
                            placeholder="09171234567"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Email (optional)</label>
                        <input
                            type="email"
                            name="new_customer_email"
                            value="{{ old('new_customer_email') }}"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700">Default Address (optional)</label>
                        <input
                            type="text"
                            name="new_customer_address"
                            value="{{ old('new_customer_address') }}"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>
                </div>
            </x-card>

            {{-- Order Items --}}
            <x-card title="2. Order Items" subtitle="Prices are verified securely on the server when saving.">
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
                                    <button
                                        type="button"
                                        @click="removeItem(index)"
                                        x-show="items.length > 1"
                                        class="text-xs font-medium text-rose-600 hover:text-rose-800"
                                    >
                                        Remove
                                    </button>
                                </div>
                            </div>

                            <div class="mt-2">
                                <input
                                    type="text"
                                    :name="`items[${index}][special_instructions]`"
                                    x-model="item.special_instructions"
                                    placeholder="Item note / cake dedication (optional)..."
                                    class="block w-full rounded-lg border border-warm-border bg-white px-3 py-1.5 text-xs focus:border-forest focus:outline-none"
                                >
                            </div>
                        </div>
                    </template>
                </div>
            </x-card>

            {{-- Fulfillment & Schedule --}}
            <x-card title="3. Pickup / Delivery & Instructions">
                <input type="hidden" name="fulfillment_type" :value="fulfillmentType">
                <div class="mb-4 inline-flex rounded-lg border border-warm-border bg-cream/60 p-1 text-xs font-medium">
                    <button
                        type="button"
                        @click="setFulfillmentType('pickup')"
                        :class="fulfillmentType === 'pickup' ? 'bg-forest text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                        class="rounded-md px-3.5 py-1.5 transition"
                    >
                        Customer Pickup
                    </button>
                    <button
                        type="button"
                        @click="setFulfillmentType('delivery')"
                        :class="fulfillmentType === 'delivery' ? 'bg-forest text-white shadow-xs' : 'text-gray-600 hover:text-gray-900'"
                        class="rounded-md px-3.5 py-1.5 transition"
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
                            value="{{ old('requested_date', now()->toDateString()) }}"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>
                    <div>
                        <label for="requested_time" class="block text-sm font-medium text-gray-700">Requested Time (optional)</label>
                        <input
                            id="requested_time"
                            name="requested_time"
                            type="time"
                            value="{{ old('requested_time') }}"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>
                </div>

                <div x-show="fulfillmentType === 'delivery'" x-cloak class="mt-4 grid gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="delivery_address" class="block text-sm font-medium text-gray-700">Delivery Address</label>
                        <textarea
                            id="delivery_address"
                            name="delivery_address"
                            rows="2"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >{{ old('delivery_address') }}</textarea>
                    </div>
                    <div>
                        <label for="recipient_name" class="block text-sm font-medium text-gray-700">Recipient Name (optional)</label>
                        <input
                            id="recipient_name"
                            name="recipient_name"
                            type="text"
                            value="{{ old('recipient_name') }}"
                            placeholder="Defaults to customer"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>
                    <div>
                        <label for="recipient_phone" class="block text-sm font-medium text-gray-700">Recipient Phone (optional)</label>
                        <input
                            id="recipient_phone"
                            name="recipient_phone"
                            type="text"
                            value="{{ old('recipient_phone') }}"
                            placeholder="Defaults to customer"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>
                </div>

                <div class="mt-4">
                    <label for="special_instructions" class="block text-sm font-medium text-gray-700">Order Special Instructions (optional)</label>
                    <textarea
                        id="special_instructions"
                        name="special_instructions"
                        rows="2"
                        placeholder="Packaging notes, allergen reminders, gate instructions..."
                        class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none"
                    >{{ old('special_instructions') }}</textarea>
                </div>
            </x-card>
        </div>

        {{-- Live Summary Sidebar --}}
        <div class="space-y-6">
            <x-card title="Order Summary" class="sticky top-20">
                <div class="space-y-3 text-sm">
                    <div class="flex items-center justify-between text-gray-600">
                        <span>Subtotal</span>
                        <span class="font-medium text-gray-900" x-text="formatMoney(subtotal)"></span>
                    </div>

                    @can('orders.apply_discount')
                        <div class="border-t border-warm-border pt-3">
                            <label for="discount_amount" class="block text-xs font-medium text-gray-600">
                                Discount (₱)
                                @unless (auth()->user()->isAdmin())
                                    <span class="text-gray-400">· Max {{ $maxDiscountPercent }}%</span>
                                @endunless
                            </label>
                            <input
                                id="discount_amount"
                                name="discount_amount"
                                type="number"
                                step="0.01"
                                min="0"
                                x-model="discountAmount"
                                class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-1.5 text-sm focus:border-forest focus:outline-none"
                            >
                            <input
                                name="discount_reason"
                                type="text"
                                value="{{ old('discount_reason') }}"
                                placeholder="Reason (required if discount > 0)"
                                class="mt-2 block w-full rounded-lg border border-warm-border px-3 py-1.5 text-xs focus:border-forest focus:outline-none"
                            >
                        </div>
                    @endcan

                    <div x-show="fulfillmentType === 'delivery'" x-cloak class="border-t border-warm-border pt-3">
                        <label for="delivery_fee" class="block text-xs font-medium text-gray-600">Delivery Fee (₱)</label>
                        <input
                            id="delivery_fee"
                            name="delivery_fee"
                            type="number"
                            step="0.01"
                            min="0"
                            x-model="deliveryFee"
                            class="mt-1 block w-full rounded-lg border border-warm-border px-3 py-1.5 text-sm focus:border-forest focus:outline-none"
                        >
                    </div>

                    <div class="flex items-center justify-between border-t border-warm-border pt-3 text-base font-semibold text-forest">
                        <span>Estimated Total</span>
                        <span x-text="formatMoney(grandTotal)"></span>
                    </div>
                </div>

                @can('orders.confirm')
                    <label class="mt-4 flex items-center gap-2 rounded-lg border border-warm-border bg-cream/60 p-3 text-xs text-gray-700">
                        <input
                            type="checkbox"
                            name="confirm_immediately"
                            value="1"
                            @checked(old('confirm_immediately', false))
                            class="rounded border-warm-border text-forest focus:ring-forest"
                        >
                        <span>Confirm immediately &amp; send to Kitchen queue (per Settings)</span>
                    </label>
                @endcan

                <div class="mt-5 space-y-2">
                    <button
                        type="submit"
                        class="w-full rounded-lg bg-forest px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-forest-dark"
                    >
                        Save Order
                    </button>
                    <a
                        href="{{ route('orders.index') }}"
                        class="block w-full rounded-lg border border-warm-border px-4 py-2 text-center text-sm font-medium text-gray-700 hover:bg-cream"
                    >
                        Cancel
                    </a>
                </div>
            </x-card>
        </div>
    </form>
</x-app-layout>
