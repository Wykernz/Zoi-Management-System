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
<body class="bg-white p-8 text-ink antialiased">
    <div class="mx-auto max-w-4xl">
        <div class="no-print mb-6 flex items-center justify-between border-b border-border-warm pb-4">
            <a href="{{ route('reports.index', ['period' => $range['period']]) }}" class="text-sm font-medium text-forest hover:underline">&larr; Back to Reports</a>
            <button type="button" onclick="window.print()" class="rounded-xl bg-forest px-4 py-2 text-sm font-semibold text-white">
                Print / Save as PDF
            </button>
        </div>

        <header class="mb-6 border-b-2 border-forest pb-4">
            <h1 class="text-2xl font-bold text-forest">{{ config('app.name', 'Zoi Pastry & Pasta') }}</h1>
            <p class="text-sm text-muted">Business Summary Report — {{ $range['label'] }}</p>
            <p class="mt-1 text-xs text-muted">Generated {{ now()->format('F j, Y g:i A') }} (Asia/Manila)</p>
        </header>

        <section class="mb-6 grid grid-cols-4 gap-4 text-sm">
            <div class="rounded-xl border border-border-warm p-3">
                <p class="text-xs uppercase text-muted">Total Billed</p>
                <p class="mt-1 text-lg font-bold">₱{{ number_format($sales['total_billed'], 2) }}</p>
            </div>
            <div class="rounded-xl border border-border-warm p-3">
                <p class="text-xs uppercase text-muted">Net Collected</p>
                <p class="mt-1 text-lg font-bold">₱{{ number_format($sales['net_collected'], 2) }}</p>
            </div>
            <div class="rounded-xl border border-border-warm p-3">
                <p class="text-xs uppercase text-muted">Active Orders</p>
                <p class="mt-1 text-lg font-bold">{{ $sales['order_count'] }}</p>
            </div>
            <div class="rounded-xl border border-border-warm p-3">
                <p class="text-xs uppercase text-muted">Unpaid Balances</p>
                <p class="mt-1 text-lg font-bold">₱{{ number_format($unpaidOrders->sum(fn ($o) => $o->remainingBalance()), 2) }}</p>
            </div>
        </section>

        <section class="mb-6">
            <h2 class="mb-2 text-base font-semibold text-ink">Top-Selling Products</h2>
            <table class="w-full border-collapse text-sm">
                <thead>
                    <tr class="border-b border-border-warm text-left text-xs uppercase text-muted">
                        <th class="py-2">Product</th>
                        <th class="py-2">Variant</th>
                        <th class="py-2 text-center">Units</th>
                        <th class="py-2 text-right">Revenue</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border-warm">
                    @foreach ($products as $row)
                        <tr>
                            <td class="py-2 font-medium">{{ $row['product_name'] }}</td>
                            <td class="py-2 text-muted">{{ $row['variant_name'] }}</td>
                            <td class="py-2 text-center">{{ $row['units_sold'] }}</td>
                            <td class="py-2 text-right font-semibold">₱{{ number_format($row['gross_revenue'], 2) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <section class="grid grid-cols-2 gap-4 text-xs">
            @foreach ($fulfillment['by_method'] as $row)
                <div class="rounded-xl border border-border-warm p-4">
                    <h3 class="mb-1 text-sm font-semibold text-ink">{{ $row['method'] }} Fulfillment</h3>
                    <p>Orders: {{ $row['total'] }} (Completed: {{ $row['completed'] }}, Active: {{ $row['in_progress'] }}, Pending: {{ $row['pending'] }})</p>
                    <p class="mt-1 font-semibold text-forest">Average Checklist Progress: {{ $row['avg_progress'] }}%</p>
                </div>
            @endforeach
        </section>
    </div>
</body>
</html>
