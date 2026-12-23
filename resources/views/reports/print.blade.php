<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>Zoi Report — {{ $range['label'] }}</title>
    @vite(['resources/css/app.css'])
    <style>
        @media print { .no-print { display: none !important; } body { background: #fff !important; } }
    </style>
</head>
<body class="bg-white p-8 text-gray-900 antialiased">
    <div class="mx-auto max-w-4xl">
        <div class="no-print mb-6 flex items-center justify-between border-b border-gray-200 pb-4">
            <a href="{{ route('reports.index', ['period' => $range['period']]) }}" class="text-sm text-forest hover:underline">← Back to Reports</a>
            <button type="button" onclick="window.print()" class="rounded-lg bg-forest px-4 py-2 text-sm font-semibold text-white">
                Print / Save as PDF
            </button>
        </div>

        <header class="mb-6 border-b-2 border-forest pb-4">
            <h1 class="text-2xl font-bold text-forest">{{ config('app.name') }}</h1>
            <p class="text-sm text-gray-600">Business Summary Report — {{ $range['label'] }}</p>
            <p class="mt-1 text-xs text-gray-400">Generated {{ now()->format('F j, Y g:i A') }} (Asia/Manila)</p>
        </header>

        <section class="mb-6 grid grid-cols-4 gap-4 text-sm">
            <div class="rounded border border-gray-200 p-3">
                <p class="text-xs uppercase text-gray-500">Total Billed</p>
                <p class="mt-1 text-lg font-bold">₱{{ number_format($sales['total_billed'], 2) }}</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-xs uppercase text-gray-500">Net Collected</p>
                <p class="mt-1 text-lg font-bold">₱{{ number_format($sales['net_collected'], 2) }}</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-xs uppercase text-gray-500">Active Orders</p>
                <p class="mt-1 text-lg font-bold">{{ $sales['order_count'] }}</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <p class="text-xs uppercase text-gray-500">Unpaid Balances</p>
                <p class="mt-1 text-lg font-bold">₱{{ number_format($unpaidOrders->sum(fn ($o) => $o->remainingBalance()), 2) }}</p>
            </div>
        </section>

        <section class="mb-6">
            <h2 class="mb-2 text-base font-semibold text-gray-900">Top-Selling Products</h2>
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-gray-300 text-left text-xs uppercase text-gray-500">
                        <th class="py-2">Product</th>
                        <th class="py-2">Variant</th>
                        <th class="py-2 text-center">Units</th>
                        <th class="py-2 text-right">Revenue</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @foreach ($products as $row)
                        <tr>
                            <td class="py-2 font-medium">{{ $row['product_name'] }}</td>
                            <td class="py-2 text-gray-600">{{ $row['variant_name'] }}</td>
                            <td class="py-2 text-center">{{ $row['units_sold'] }}</td>
                            <td class="py-2 text-right font-semibold">₱{{ number_format($row['gross_revenue'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="grid grid-cols-3 gap-4 text-xs">
            <div class="rounded border border-gray-200 p-3">
                <h3 class="mb-1 font-semibold uppercase text-gray-700">Kitchen</h3>
                <p>Tasks Completed: {{ $production['completed_tasks'] }} / {{ $production['total_tasks'] }}</p>
                <p>Units Done: {{ $production['total_completed'] }}</p>
                <p>Rejected: {{ $production['total_rejected'] }} ({{ $production['rejection_rate_percent'] }}%)</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <h3 class="mb-1 font-semibold uppercase text-gray-700">Fulfillment QC</h3>
                <p>Checks: {{ $fulfillment['total_checks'] }}</p>
                <p>Verified Good: {{ $fulfillment['total_verified'] }}</p>
                <p>Pass Rate: {{ $fulfillment['pass_rate_percent'] }}%</p>
            </div>
            <div class="rounded border border-gray-200 p-3">
                <h3 class="mb-1 font-semibold uppercase text-gray-700">Delivery &amp; Pickup</h3>
                <p>Delivered: {{ $deliveries['delivered'] }} · Picked Up: {{ $deliveries['picked_up'] }}</p>
                <p>Failed: {{ $deliveries['failed'] }}</p>
                <p>Success Rate: {{ $deliveries['success_rate_percent'] }}%</p>
            </div>
        </section>
    </div>
</body>
</html>
