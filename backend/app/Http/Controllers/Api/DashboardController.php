<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\InventoryItem;
use App\Models\Order;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $today = now()->toDateString();
        $monthStart = now()->copy()->startOfMonth();
        $monthEnd = now()->copy()->endOfMonth();

        $activeOrdersQuery = Order::where('status', '!=', OrderStatus::Cancelled->value);

        $salesToday = round((float) (clone $activeOrdersQuery)->whereDate('created_at', $today)->sum('total_amount'), 2);
        $salesMonth = round((float) (clone $activeOrdersQuery)->whereBetween('created_at', [$monthStart, $monthEnd])->sum('total_amount'), 2);

        $expensesToday = round((float) Expense::whereDate('expense_date', $today)->sum('amount'), 2);
        $expensesMonth = round((float) Expense::whereBetween('expense_date', [$monthStart->toDateString(), $monthEnd->toDateString()])->sum('amount'), 2);

        $unpaidOrders = (clone $activeOrdersQuery)
            ->whereIn('payment_status', [PaymentStatus::Unpaid->value, PaymentStatus::PartiallyPaid->value])
            ->get(['total_amount', 'amount_paid']);

        $unpaidBalance = round((float) $unpaidOrders->sum(fn (Order $o) => $o->remainingBalance()), 2);

        $lowStockCount = InventoryItem::all(['current_stock', 'reorder_level'])
            ->filter(fn (InventoryItem $i) => $i->isLowStock())
            ->count();

        // 14-day sales trend
        $trendOrders = (clone $activeOrdersQuery)
            ->where('created_at', '>=', now()->copy()->subDays(13)->startOfDay())
            ->get(['total_amount', 'created_at']);

        $trend = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = now()->copy()->subDays($i);
            $key = $day->toDateString();
            $dayOrders = $trendOrders->filter(fn (Order $o) => $o->created_at->toDateString() === $key);
            $trend[] = [
                'date' => $key,
                'label' => $day->format('M j'),
                'sales' => round((float) $dayOrders->sum('total_amount'), 2),
                'orders' => $dayOrders->count(),
            ];
        }

        return response()->json([
            'kpis' => [
                'sales_today' => $salesToday,
                'sales_this_month' => $salesMonth,
                'expenses_today' => $expensesToday,
                'expenses_this_month' => $expensesMonth,
                'net_profit_this_month' => round($salesMonth - $expensesMonth, 2),
                'total_orders' => (clone $activeOrdersQuery)->count(),
                'pending_orders' => Order::whereIn('status', [OrderStatus::Draft->value, OrderStatus::Pending->value])->count(),
                'in_progress_orders' => Order::whereIn('status', [OrderStatus::Confirmed->value, OrderStatus::InProgress->value])->count(),
                'completed_orders' => Order::where('status', OrderStatus::Completed->value)->count(),
                'unpaid_orders_count' => $unpaidOrders->count(),
                'unpaid_balance_total' => $unpaidBalance,
                'low_stock_count' => $lowStockCount,
            ],
            'sales_trend_14d' => $trend,
            'recent_orders' => Order::with(['customer', 'fulfillmentSteps'])
                ->latest()
                ->limit(6)
                ->get(),
        ]);
    }
}
