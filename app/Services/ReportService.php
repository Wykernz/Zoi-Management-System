<?php

namespace App\Services;

use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReportService
{
    /**
     * Resolve a date range and human-readable label for a report period.
     *
     * @return array{period: string, from: Carbon, to: Carbon, label: string}
     */
    public function resolveDateRange(string $period, ?string $dateFrom = null, ?string $dateTo = null): array
    {
        $now = now();

        return match ($period) {
            'daily' => [
                'period' => 'daily',
                'from' => $now->copy()->startOfDay(),
                'to' => $now->copy()->endOfDay(),
                'label' => 'Today ('.$now->format('M d, Y').')',
            ],
            'weekly' => [
                'period' => 'weekly',
                'from' => $now->copy()->startOfWeek(),
                'to' => $now->copy()->endOfWeek(),
                'label' => 'This Week ('.$now->copy()->startOfWeek()->format('M d').' – '.$now->copy()->endOfWeek()->format('M d, Y').')',
            ],
            'annual' => [
                'period' => 'annual',
                'from' => $now->copy()->startOfYear(),
                'to' => $now->copy()->endOfYear(),
                'label' => 'Year '.$now->format('Y'),
            ],
            'custom' => (function () use ($dateFrom, $dateTo, $now): array {
                $from = $dateFrom ? Carbon::parse($dateFrom)->startOfDay() : $now->copy()->subDays(29)->startOfDay();
                $to = $dateTo ? Carbon::parse($dateTo)->endOfDay() : $now->copy()->endOfDay();
                if ($from->greaterThan($to)) {
                    [$from, $to] = [$to->copy()->startOfDay(), $from->copy()->endOfDay()];
                }

                return [
                    'period' => 'custom',
                    'from' => $from,
                    'to' => $to,
                    'label' => $from->format('M d, Y').' – '.$to->format('M d, Y'),
                ];
            })(),
            default => [
                'period' => 'monthly',
                'from' => $now->copy()->startOfMonth(),
                'to' => $now->copy()->endOfMonth(),
                'label' => $now->format('F Y'),
            ],
        };
    }

    /**
     * Sales summary, cash collection, and chart-ready trend series for a date range.
     * Grouping is done with Carbon in PHP so queries behave identically on MySQL and SQLite.
     *
     * @return array<string, mixed>
     */
    public function salesSummary(Carbon $from, Carbon $to): array
    {
        $orders = Order::whereBetween('created_at', [$from, $to])
            ->get(['id', 'status', 'subtotal_amount', 'discount_amount', 'delivery_fee', 'total_amount', 'amount_paid', 'created_at']);

        $activeOrders = $orders->where('status', '!=', OrderStatus::Cancelled);

        $totalBilled = round((float) $activeOrders->sum('total_amount'), 2);
        $totalDiscounts = round((float) $activeOrders->sum('discount_amount'), 2);

        $payments = Payment::where('status', PaymentRecordStatus::Posted->value)
            ->whereBetween('paid_at', [$from, $to])
            ->get(['payment_type', 'amount']);

        $cashCollected = round((float) $payments
            ->whereIn('payment_type', [PaymentType::DownPayment, PaymentType::Payment])
            ->sum('amount'), 2);

        $totalRefunded = round((float) $payments
            ->where('payment_type', PaymentType::Refund)
            ->sum('amount'), 2);

        $groupMonthly = $from->diffInDays($to) > 62;
        $buckets = [];

        if ($groupMonthly) {
            $cursor = $from->copy()->startOfMonth();
            while ($cursor->lessThanOrEqualTo($to)) {
                $key = $cursor->format('Y-m');
                $buckets[$key] = ['key' => $key, 'label' => $cursor->format('M'), 'billed' => 0.0, 'orders' => 0];
                $cursor->addMonth();
            }
        } else {
            $cursor = $from->copy()->startOfDay();
            while ($cursor->lessThanOrEqualTo($to)) {
                $key = $cursor->format('Y-m-d');
                $buckets[$key] = ['key' => $key, 'label' => $cursor->format('M j'), 'billed' => 0.0, 'orders' => 0];
                $cursor->addDay();
            }
        }

        foreach ($activeOrders as $order) {
            $key = $groupMonthly ? $order->created_at->format('Y-m') : $order->created_at->format('Y-m-d');
            if (isset($buckets[$key])) {
                $buckets[$key]['billed'] = round($buckets[$key]['billed'] + (float) $order->total_amount, 2);
                $buckets[$key]['orders']++;
            }
        }

        $maxBilled = max(array_column($buckets, 'billed') ?: [0.0]);

        return [
            'total_billed' => $totalBilled,
            'total_discounts' => $totalDiscounts,
            'cash_collected' => $cashCollected,
            'total_refunded' => $totalRefunded,
            'net_collected' => round($cashCollected - $totalRefunded, 2),
            'order_count' => $activeOrders->count(),
            'pending_count' => $orders->whereIn('status', [OrderStatus::Draft, OrderStatus::Pending])->count(),
            'in_progress_count' => $orders->whereIn('status', [OrderStatus::Confirmed, OrderStatus::InProgress])->count(),
            'completed_count' => $orders->where('status', OrderStatus::Completed)->count(),
            'cancelled_count' => $orders->where('status', OrderStatus::Cancelled)->count(),
            'trend' => array_values($buckets),
            'trend_max' => $maxBilled > 0 ? $maxBilled : 1.0,
        ];
    }

    /**
     * All non-cancelled orders with an unpaid remaining balance.
     *
     * @return Collection<int, Order>
     */
    public function unpaidOrders(): Collection
    {
        return Order::with('customer')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereIn('payment_status', [PaymentStatus::Unpaid->value, PaymentStatus::PartiallyPaid->value])
            ->orderBy('requested_date')
            ->get()
            ->filter(fn (Order $order) => $order->remainingBalance() > 0)
            ->values();
    }

    /**
     * Top-selling products and variants within the date range.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function productPerformance(Carbon $from, Carbon $to, int $limit = 15): Collection
    {
        $items = OrderItem::with('order:id,status,created_at')
            ->whereHas('order', function ($query) use ($from, $to) {
                $query->where('status', '!=', OrderStatus::Cancelled->value)
                    ->whereBetween('created_at', [$from, $to]);
            })
            ->get(['order_id', 'product_name_snapshot', 'variant_name_snapshot', 'quantity', 'line_total']);

        return $items
            ->groupBy(fn (OrderItem $item) => $item->product_name_snapshot.'||'.$item->variant_name_snapshot)
            ->map(function (Collection $group) {
                /** @var OrderItem $first */
                $first = $group->first();

                return [
                    'product_name' => $first->product_name_snapshot,
                    'variant_name' => $first->variant_name_snapshot,
                    'units_sold' => (int) $group->sum('quantity'),
                    'gross_revenue' => round((float) $group->sum('line_total'), 2),
                    'order_count' => $group->pluck('order_id')->unique()->count(),
                ];
            })
            ->sortByDesc('gross_revenue')
            ->take($limit)
            ->values();
    }

    /**
     * Fulfillment checklist completion metrics split by Delivery and Customer Pickup.
     *
     * @return array<string, mixed>
     */
    public function fulfillmentChecklistPerformance(Carbon $from, Carbon $to): array
    {
        $orders = Order::with('fulfillmentSteps')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->whereBetween('requested_date', [$from->toDateString(), $to->toDateString()])
            ->get();

        $total = $orders->count();
        $completed = $orders->where('status', OrderStatus::Completed)->count();
        $inProgress = $orders->whereIn('status', [OrderStatus::Confirmed, OrderStatus::InProgress])->count();
        $pending = $orders->whereIn('status', [OrderStatus::Draft, OrderStatus::Pending])->count();

        $deliveryOrders = $orders->where('fulfillment_type', FulfillmentType::Delivery);
        $pickupOrders = $orders->where('fulfillment_type', FulfillmentType::Pickup);

        $avgProgress = $total > 0
            ? round((float) $orders->avg(fn (Order $o) => $o->fulfillmentProgressPercent()), 1)
            : 0.0;

        $byMethod = [
            [
                'method' => 'Delivery',
                'total' => $deliveryOrders->count(),
                'completed' => $deliveryOrders->where('status', OrderStatus::Completed)->count(),
                'in_progress' => $deliveryOrders->whereIn('status', [OrderStatus::Confirmed, OrderStatus::InProgress])->count(),
                'pending' => $deliveryOrders->whereIn('status', [OrderStatus::Draft, OrderStatus::Pending])->count(),
                'avg_progress' => $deliveryOrders->count() > 0
                    ? round((float) $deliveryOrders->avg(fn (Order $o) => $o->fulfillmentProgressPercent()), 1)
                    : 0.0,
            ],
            [
                'method' => 'Customer Pickup',
                'total' => $pickupOrders->count(),
                'completed' => $pickupOrders->where('status', OrderStatus::Completed)->count(),
                'in_progress' => $pickupOrders->whereIn('status', [OrderStatus::Confirmed, OrderStatus::InProgress])->count(),
                'pending' => $pickupOrders->whereIn('status', [OrderStatus::Draft, OrderStatus::Pending])->count(),
                'avg_progress' => $pickupOrders->count() > 0
                    ? round((float) $pickupOrders->avg(fn (Order $o) => $o->fulfillmentProgressPercent()), 1)
                    : 0.0,
            ],
        ];

        return [
            'total_orders' => $total,
            'completed_orders' => $completed,
            'in_progress_orders' => $inProgress,
            'pending_orders' => $pending,
            'delivery_count' => $deliveryOrders->count(),
            'pickup_count' => $pickupOrders->count(),
            'average_progress_percent' => $avgProgress,
            'completion_rate_percent' => $total > 0 ? round(($completed / $total) * 100, 1) : 0.0,
            'by_method' => $byMethod,
        ];
    }

    /**
     * Build dashboard analytics, KPIs, and recent activity without role/staff/kitchen clutter.
     *
     * @return array<string, mixed>
     */
    public function dashboardData(User $user): array
    {
        $unpaidOrders = $this->unpaidOrders();
        $summary14d = $this->salesSummary(now()->copy()->subDays(13)->startOfDay(), now()->copy()->endOfDay());
        $fulfillmentMonth = $this->fulfillmentChecklistPerformance(now()->copy()->startOfMonth(), now()->copy()->endOfMonth());

        $deliveryCount = Order::where('status', '!=', OrderStatus::Cancelled->value)
            ->where('fulfillment_type', FulfillmentType::Delivery->value)
            ->count();
        $pickupCount = Order::where('status', '!=', OrderStatus::Cancelled->value)
            ->where('fulfillment_type', FulfillmentType::Pickup->value)
            ->count();

        $stats = [
            'total_orders' => Order::where('status', '!=', OrderStatus::Cancelled->value)->count(),
            'pending_orders' => Order::whereIn('status', [OrderStatus::Draft->value, OrderStatus::Pending->value])->count(),
            'in_progress_orders' => Order::whereIn('status', [OrderStatus::Confirmed->value, OrderStatus::InProgress->value])->count(),
            'completed_orders' => Order::where('status', OrderStatus::Completed->value)->count(),
            'sales_today' => round((float) Order::where('status', '!=', OrderStatus::Cancelled->value)
                ->whereDate('created_at', now()->toDateString())
                ->sum('total_amount'), 2),
            'sales_this_month' => round((float) Order::where('status', '!=', OrderStatus::Cancelled->value)
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->sum('total_amount'), 2),
            'unpaid_or_partial_orders' => $unpaidOrders->count(),
            'unpaid_balance_total' => round((float) $unpaidOrders->sum(fn (Order $o) => $o->remainingBalance()), 2),
            'delivery_orders' => $deliveryCount,
            'pickup_orders' => $pickupCount,
        ];

        return [
            'stats' => $stats,
            'salesTrend14d' => $summary14d['trend'],
            'trendMax' => $summary14d['trend_max'],
            'fulfillmentSummary' => $fulfillmentMonth,
            'recentOrders' => Order::with(['customer', 'delivery', 'fulfillmentSteps'])
                ->latest()
                ->limit(6)
                ->get(),
            'recentTransactions' => Payment::with(['order.customer'])
                ->where('status', PaymentRecordStatus::Posted->value)
                ->latest('paid_at')
                ->limit(5)
                ->get(),
            'popularProducts' => $this->productPerformance(now()->copy()->startOfMonth(), now()->copy()->endOfMonth(), 5),
        ];
    }
}
