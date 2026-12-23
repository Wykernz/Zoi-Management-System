<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\FulfillmentType;
use App\Enums\OrderStatus;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentType;
use App\Enums\ProductionStatus;
use App\Models\Delivery;
use App\Models\FulfillmentCheck;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ProductionTask;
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
     * Kitchen production metrics for the date range.
     *
     * @return array<string, mixed>
     */
    public function productionPerformance(Carbon $from, Carbon $to): array
    {
        $tasks = ProductionTask::with('assignedUser:id,name')
            ->where('status', '!=', ProductionStatus::Cancelled->value)
            ->whereBetween('due_date', [$from->toDateString(), $to->toDateString()])
            ->get();

        $totalRequired = (int) $tasks->sum('quantity_required');
        $totalCompleted = (int) $tasks->sum('quantity_completed');
        $totalRejected = (int) $tasks->sum('quantity_rejected');
        $attempted = $totalCompleted + $totalRejected;

        $byStaff = $tasks
            ->groupBy(fn (ProductionTask $t) => $t->assignedUser?->name ?? 'Unassigned')
            ->map(fn (Collection $group, string $name) => [
                'staff_name' => $name,
                'tasks' => $group->count(),
                'completed_tasks' => $group->where('status', ProductionStatus::Completed)->count(),
                'units_completed' => (int) $group->sum('quantity_completed'),
                'units_rejected' => (int) $group->sum('quantity_rejected'),
            ])
            ->sortByDesc('units_completed')
            ->values()
            ->all();

        return [
            'total_tasks' => $tasks->count(),
            'completed_tasks' => $tasks->where('status', ProductionStatus::Completed)->count(),
            'open_tasks' => $tasks->where('status', '!=', ProductionStatus::Completed)->count(),
            'total_required' => $totalRequired,
            'total_completed' => $totalCompleted,
            'total_rejected' => $totalRejected,
            'rejection_rate_percent' => $attempted > 0 ? round(($totalRejected / $attempted) * 100, 1) : 0.0,
            'by_staff' => $byStaff,
        ];
    }

    /**
     * Independent fulfillment QC metrics for the date range.
     *
     * @return array<string, mixed>
     */
    public function fulfillmentPerformance(Carbon $from, Carbon $to): array
    {
        $checks = FulfillmentCheck::with('checker:id,name')
            ->whereBetween('checked_at', [$from, $to])
            ->get();

        $verified = (int) $checks->sum('quantity_verified');
        $missing = (int) $checks->sum('quantity_missing');
        $damaged = (int) $checks->sum('quantity_damaged');
        $rejected = (int) $checks->sum('quantity_rejected');
        $inspectedTotal = $verified + $missing + $damaged + $rejected;

        $byStaff = $checks
            ->groupBy(fn (FulfillmentCheck $c) => $c->checker?->name ?? 'Unknown')
            ->map(fn (Collection $group, string $name) => [
                'staff_name' => $name,
                'checks' => $group->count(),
                'verified' => (int) $group->sum('quantity_verified'),
                'discrepancies' => (int) $group->sum(fn (FulfillmentCheck $c) => $c->quantity_missing + $c->quantity_damaged + $c->quantity_rejected),
                'exceptions' => $group->where('is_exception', true)->count(),
            ])
            ->sortByDesc('verified')
            ->values()
            ->all();

        return [
            'total_checks' => $checks->count(),
            'total_verified' => $verified,
            'total_missing' => $missing,
            'total_damaged' => $damaged,
            'total_rejected' => $rejected,
            'exceptions_approved' => $checks->where('is_exception', true)->count(),
            'discrepancy_checks' => $checks->filter(fn (FulfillmentCheck $c) => ($c->quantity_missing + $c->quantity_damaged + $c->quantity_rejected) > 0)->count(),
            'pass_rate_percent' => $inspectedTotal > 0 ? round(($verified / $inspectedTotal) * 100, 1) : 100.0,
            'by_staff' => $byStaff,
        ];
    }

    /**
     * Delivery & pickup completion metrics for the date range.
     *
     * @return array<string, mixed>
     */
    public function deliveryPerformance(Carbon $from, Carbon $to): array
    {
        $deliveries = Delivery::with(['assignedUser:id,name', 'confirmedBy:id,name'])
            ->whereBetween('scheduled_date', [$from->toDateString(), $to->toDateString()])
            ->where('status', '!=', DeliveryStatus::Cancelled->value)
            ->get();

        $delivered = $deliveries->where('status', DeliveryStatus::Delivered)->count();
        $pickedUp = $deliveries->where('status', DeliveryStatus::PickedUp)->count();
        $failed = $deliveries->where('status', DeliveryStatus::FailedDelivery)->count();
        $completedTotal = $delivered + $pickedUp;
        $attemptedOutcomes = $completedTotal + $failed;

        $byRider = $deliveries
            ->where('method', FulfillmentType::Delivery)
            ->groupBy(fn (Delivery $d) => $d->assignedUser?->name ?? 'Unassigned')
            ->map(fn (Collection $group, string $name) => [
                'rider_name' => $name,
                'assigned' => $group->count(),
                'delivered' => $group->where('status', DeliveryStatus::Delivered)->count(),
                'failed' => $group->where('status', DeliveryStatus::FailedDelivery)->count(),
                'pending' => $group->whereNotIn('status', [DeliveryStatus::Delivered, DeliveryStatus::FailedDelivery])->count(),
            ])
            ->sortByDesc('delivered')
            ->values()
            ->all();

        return [
            'total' => $deliveries->count(),
            'delivered' => $delivered,
            'picked_up' => $pickedUp,
            'failed' => $failed,
            'in_progress' => $deliveries->whereNotIn('status', [DeliveryStatus::Delivered, DeliveryStatus::PickedUp, DeliveryStatus::FailedDelivery])->count(),
            'pickup_count' => $deliveries->where('method', FulfillmentType::Pickup)->count(),
            'delivery_count' => $deliveries->where('method', FulfillmentType::Delivery)->count(),
            'success_rate_percent' => $attemptedOutcomes > 0 ? round(($completedTotal / $attemptedOutcomes) * 100, 1) : 100.0,
            'by_rider' => $byRider,
        ];
    }

    /**
     * Build strictly role-filtered data for the main dashboard.
     *
     * @return array<string, mixed>
     */
    public function dashboardData(User $user): array
    {
        $stats = [];
        $salesTrend14d = [];
        $trendMax = 1.0;

        if ($user->hasPermission('orders.view')) {
            $stats['total_orders'] = Order::where('status', '!=', OrderStatus::Cancelled->value)->count();
            $stats['pending_orders'] = Order::whereIn('status', [OrderStatus::Draft->value, OrderStatus::Pending->value])->count();
            $stats['in_progress_orders'] = Order::whereIn('status', [OrderStatus::Confirmed->value, OrderStatus::InProgress->value])->count();
            $stats['completed_orders'] = Order::where('status', OrderStatus::Completed->value)->count();
        }

        if ($user->hasPermission('payments.view')) {
            $stats['sales_today'] = round((float) Order::where('status', '!=', OrderStatus::Cancelled->value)
                ->whereDate('created_at', now()->toDateString())
                ->sum('total_amount'), 2);

            $stats['sales_this_month'] = round((float) Order::where('status', '!=', OrderStatus::Cancelled->value)
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->sum('total_amount'), 2);

            $unpaidOrders = $this->unpaidOrders();
            $stats['unpaid_or_partial_orders'] = $unpaidOrders->count();
            $stats['unpaid_balance_total'] = round((float) $unpaidOrders->sum(fn (Order $o) => $o->remainingBalance()), 2);

            $summary14d = $this->salesSummary(now()->copy()->subDays(13)->startOfDay(), now()->copy()->endOfDay());
            $salesTrend14d = $summary14d['trend'];
            $trendMax = $summary14d['trend_max'];
        }

        if ($user->hasPermission('production.view')) {
            $stats['active_production_tasks'] = ProductionTask::whereNotIn('status', [
                ProductionStatus::Completed->value,
                ProductionStatus::Cancelled->value,
            ])->count();
        }

        if ($user->hasPermission('fulfillment.view')) {
            $stats['awaiting_fulfillment'] = Order::whereIn('status', [OrderStatus::Confirmed->value, OrderStatus::InProgress->value])
                ->whereIn('fulfillment_status', [FulfillmentStatus::Pending->value, FulfillmentStatus::PartiallyFulfilled->value])
                ->count();
        }

        if ($user->hasPermission('deliveries.view')) {
            $deliveryQuery = Delivery::whereNotIn('status', [
                DeliveryStatus::Delivered->value,
                DeliveryStatus::PickedUp->value,
                DeliveryStatus::Cancelled->value,
            ]);

            if (! $user->isAdmin() && ! $user->hasPermission('deliveries.assign')) {
                $deliveryQuery->where('assigned_to', $user->id);
            }

            $stats['active_deliveries'] = $deliveryQuery->count();
        }

        return [
            'stats' => $stats,
            'salesTrend14d' => $salesTrend14d,
            'trendMax' => $trendMax,
            'recentOrders' => $user->hasPermission('orders.view')
                ? Order::with(['customer', 'delivery'])->latest()->limit(6)->get()
                : collect(),
            'recentTransactions' => $user->hasPermission('payments.view')
                ? Payment::with(['order.customer', 'recordedBy'])
                    ->where('status', PaymentRecordStatus::Posted->value)
                    ->latest('paid_at')
                    ->limit(5)
                    ->get()
                : collect(),
            'popularProducts' => $user->hasPermission('orders.view')
                ? $this->productPerformance(now()->copy()->startOfMonth(), now()->copy()->endOfMonth(), 5)
                : collect(),
            'kitchenQueue' => $user->hasPermission('production.view')
                ? ProductionTask::with(['order', 'orderItem', 'assignedUser'])
                    ->whereNotIn('status', [ProductionStatus::Completed->value, ProductionStatus::Cancelled->value])
                    ->orderBy('due_date')
                    ->limit(5)
                    ->get()
                : collect(),
        ];
    }
}
