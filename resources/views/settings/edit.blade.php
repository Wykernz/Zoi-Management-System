@extends('layouts.app')

@section('title', 'Settings')
@section('subtitle', 'Manage business details, order defaults, and fulfillment rules')

@section('content')
<div class="max-w-3xl space-y-6">
    <div class="flex justify-end">
        <a href="{{ route('settings.audit-logs') }}" class="rounded-xl border border-border-warm bg-white px-4 py-2 text-xs font-semibold text-ink transition hover:bg-cream-dark">
            View Activity Logs &rarr;
        </a>
    </div>

    <form method="POST" action="{{ route('settings.update') }}" class="space-y-6">
        @csrf
        @method('PUT')

        <x-card title="Business Profile" subtitle="Displayed across receipts, printable reports, and workspace screens.">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="business_name" class="block text-xs font-semibold text-ink">Business Name</label>
                    <input id="business_name" name="business_name" type="text" required value="{{ old('business_name', $values['business_name']) }}" class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                </div>
                <div>
                    <label for="business_phone" class="block text-xs font-semibold text-ink">Contact Phone</label>
                    <input id="business_phone" name="business_phone" type="text" value="{{ old('business_phone', $values['business_phone']) }}" class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                </div>
                <div class="sm:col-span-2">
                    <label for="business_address" class="block text-xs font-semibold text-ink">Business Address</label>
                    <input id="business_address" name="business_address" type="text" value="{{ old('business_address', $values['business_address']) }}" class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                </div>
                <div>
                    <label for="currency_symbol" class="block text-xs font-semibold text-ink">Currency Symbol</label>
                    <input id="currency_symbol" name="currency_symbol" type="text" required value="{{ old('currency_symbol', $values['currency_symbol']) }}" class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                </div>
            </div>
        </x-card>

        <x-card title="Order & Fulfillment Rules" subtitle="Controls reference numbering, delivery fees, and completion checks.">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="order_reference_prefix" class="block text-xs font-semibold text-ink">Order Ref Prefix</label>
                    <input id="order_reference_prefix" name="order_reference_prefix" type="text" required value="{{ old('order_reference_prefix', $values['order_reference_prefix']) }}" class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2 text-sm uppercase focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                </div>
                <div>
                    <label for="default_delivery_fee" class="block text-xs font-semibold text-ink">Default Delivery Fee (₱)</label>
                    <input id="default_delivery_fee" name="default_delivery_fee" type="number" step="0.01" min="0" required value="{{ old('default_delivery_fee', $values['default_delivery_fee']) }}" class="mt-1 block w-full rounded-xl border border-border-warm bg-cream/50 px-3.5 py-2 text-sm focus:border-forest focus:bg-white focus:outline-none focus:ring-2 focus:ring-forest/10">
                </div>
            </div>

            <label class="mt-4 flex cursor-pointer items-start gap-3 rounded-xl border border-border-warm bg-cream/50 p-3.5">
                <input
                    type="checkbox"
                    name="delivery_require_full_payment"
                    value="1"
                    @checked(old('delivery_require_full_payment', $values['delivery_require_full_payment']))
                    class="mt-0.5 h-4 w-4 rounded border-border-warm text-forest focus:ring-forest/20"
                >
                <span class="text-sm">
                    <span class="font-semibold text-ink">Require full payment before completing delivery or pickup</span>
                    <span class="mt-0.5 block text-xs text-muted">When unchecked, orders can be marked Delivered / Picked Up with Cash on Delivery or balance pending.</span>
                </span>
            </label>
        </x-card>

        <div class="flex justify-end">
            <button type="submit" class="rounded-xl bg-forest px-6 py-2.5 text-sm font-semibold text-white shadow-sm transition hover:bg-forest-hover active:scale-[0.99]">
                Save Settings
            </button>
        </div>
    </form>
</div>
@endsection
