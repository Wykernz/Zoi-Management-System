<x-app-layout title="Settings" heading="System Settings">
    <x-slot:actions>
        <a
            href="{{ route('settings.audit-logs') }}"
            class="rounded-lg border border-warm-border bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-cream"
        >
            View Audit Logs
        </a>
    </x-slot:actions>

    <form method="POST" action="{{ route('settings.update') }}" class="max-w-3xl space-y-6">
        @csrf
        @method('PUT')

        <x-card title="Business Profile" subtitle="Displayed across receipts, reports, and internal screens.">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="business_name" class="block text-sm font-medium text-gray-700">Business Name</label>
                    <input id="business_name" name="business_name" type="text" required value="{{ old('business_name', $values['business_name']) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none">
                </div>
                <div>
                    <label for="business_phone" class="block text-sm font-medium text-gray-700">Contact Phone</label>
                    <input id="business_phone" name="business_phone" type="text" value="{{ old('business_phone', $values['business_phone']) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none">
                </div>
                <div class="sm:col-span-2">
                    <label for="business_address" class="block text-sm font-medium text-gray-700">Business Address</label>
                    <input id="business_address" name="business_address" type="text" value="{{ old('business_address', $values['business_address']) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none">
                </div>
                <div>
                    <label for="currency_symbol" class="block text-sm font-medium text-gray-700">Currency Symbol</label>
                    <input id="currency_symbol" name="currency_symbol" type="text" required value="{{ old('currency_symbol', $values['currency_symbol']) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none">
                </div>
            </div>
        </x-card>

        <x-card title="Order & Discount Rules" subtitle="Controls order numbering, delivery fee defaults, and staff discount caps.">
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label for="order_reference_prefix" class="block text-sm font-medium text-gray-700">Order Ref Prefix</label>
                    <input id="order_reference_prefix" name="order_reference_prefix" type="text" required value="{{ old('order_reference_prefix', $values['order_reference_prefix']) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm uppercase focus:border-forest focus:outline-none">
                </div>
                <div>
                    <label for="default_delivery_fee" class="block text-sm font-medium text-gray-700">Default Delivery Fee (₱)</label>
                    <input id="default_delivery_fee" name="default_delivery_fee" type="number" step="0.01" min="0" required value="{{ old('default_delivery_fee', $values['default_delivery_fee']) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none">
                </div>
                <div>
                    <label for="order_staff_max_discount_percent" class="block text-sm font-medium text-gray-700">Order Staff Max Discount (%)</label>
                    <input id="order_staff_max_discount_percent" name="order_staff_max_discount_percent" type="number" min="0" max="100" required value="{{ old('order_staff_max_discount_percent', $values['order_staff_max_discount_percent']) }}" class="mt-1 block w-full rounded-lg border border-warm-border px-3.5 py-2 text-sm focus:border-forest focus:outline-none">
                </div>
            </div>
        </x-card>

        <x-card title="Kitchen Production & Delivery Policies" subtitle="Configure how orders enter the kitchen and leave the shop.">
            <div class="space-y-4">
                <div>
                    <label for="production_auto_queue_trigger" class="block text-sm font-medium text-gray-700">When should orders enter the Kitchen Production Queue?</label>
                    <select id="production_auto_queue_trigger" name="production_auto_queue_trigger" class="mt-1 block w-full rounded-lg border border-warm-border bg-white px-3.5 py-2 text-sm focus:border-forest focus:outline-none">
                        <option value="on_confirmation" @selected(old('production_auto_queue_trigger', $values['production_auto_queue_trigger']) === 'on_confirmation')>
                            Immediately when Order is Confirmed
                        </option>
                        <option value="on_down_payment" @selected(old('production_auto_queue_trigger', $values['production_auto_queue_trigger']) === 'on_down_payment')>
                            Only after a Down Payment / Payment is recorded
                        </option>
                    </select>
                </div>

                <label class="flex items-start gap-3 rounded-lg border border-warm-border bg-cream/40 p-3.5">
                    <input
                        type="checkbox"
                        name="delivery_require_full_payment"
                        value="1"
                        @checked(old('delivery_require_full_payment', $values['delivery_require_full_payment']))
                        class="mt-0.5 rounded border-warm-border text-forest focus:ring-forest"
                    >
                    <span class="text-sm">
                        <span class="font-medium text-gray-900">Require full payment before confirming delivery or pickup</span>
                        <span class="block text-xs text-gray-500">When unchecked, staff see a clear balance warning instead (recommended for Cash on Delivery / Pay on Pickup).</span>
                    </span>
                </label>
            </div>
        </x-card>

        <div class="flex justify-end">
            <button type="submit" class="rounded-lg bg-forest px-6 py-2.5 text-sm font-semibold text-white hover:bg-forest-dark">
                Save Settings
            </button>
        </div>
    </form>
</x-app-layout>
