<?php

namespace App\Http\Controllers\Api;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $startedAt = microtime(true);
        $now = now();
        $todayStart = $now->copy()->startOfDay()->format('Y-m-d H:i:s');
        $todayEnd = $now->copy()->endOfDay()->format('Y-m-d H:i:s');
        $todayDate = $now->toDateString();
        $weekStart = $now->copy()->startOfWeek()->format('Y-m-d H:i:s');
        $weekEnd = $now->copy()->endOfWeek()->format('Y-m-d H:i:s');
        $weekStartDate = $now->copy()->startOfWeek()->toDateString();
        $weekEndDate = $now->copy()->endOfWeek()->toDateString();
        $monthStart = $now->copy()->startOfMonth()->format('Y-m-d H:i:s');
        $monthEnd = $now->copy()->endOfMonth()->format('Y-m-d H:i:s');
        $monthStartDate = $now->copy()->startOfMonth()->toDateString();
        $monthEndDate = $now->copy()->endOfMonth()->toDateString();

        // 1. Single aggregate query for all Order KPIs (today, this week, this month, and all-time)
        $orderStats = DB::table('orders')
            ->whereNull('deleted_at')
            ->selectRaw(
                "
                COALESCE(SUM(CASE WHEN status != ? AND created_at BETWEEN ? AND ? THEN total_amount ELSE 0 END), 0) AS sales_today,
                COALESCE(SUM(CASE WHEN status != ? AND created_at BETWEEN ? AND ? THEN total_amount ELSE 0 END), 0) AS sales_this_week,
                SUM(CASE WHEN status != ? AND created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) AS orders_this_week,
                COALESCE(SUM(CASE WHEN status != ? AND created_at BETWEEN ? AND ? THEN total_amount ELSE 0 END), 0) AS sales_this_month,
                COALESCE(SUM(CASE WHEN status != ? THEN total_amount ELSE 0 END), 0) AS sales_all_time,
                SUM(CASE WHEN status != ? THEN 1 ELSE 0 END) AS total_orders,
                SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS pending_orders,
                SUM(CASE WHEN status IN (?, ?) THEN 1 ELSE 0 END) AS in_progress_orders,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed_orders,
                SUM(CASE WHEN status != ? AND total_amount > 0 AND payment_status IN (?, ?) AND NOT EXISTS (
                    SELECT 1 FROM order_fulfillment_steps s
                    WHERE s.order_id = orders.id AND s.step_key = 'payment_verified' AND s.is_completed = ? AND s.deleted_at IS NULL
                ) THEN 1 ELSE 0 END) AS unpaid_orders_count,
                COALESCE(SUM(CASE WHEN status != ? AND total_amount > 0 AND payment_status IN (?, ?) AND total_amount > amount_paid AND NOT EXISTS (
                    SELECT 1 FROM order_fulfillment_steps s
                    WHERE s.order_id = orders.id AND s.step_key = 'payment_verified' AND s.is_completed = ? AND s.deleted_at IS NULL
                ) THEN (total_amount - amount_paid) ELSE 0 END), 0) AS unpaid_balance_total
                ",
                [
                    OrderStatus::Cancelled->value, $todayStart, $todayEnd,
                    OrderStatus::Cancelled->value, $weekStart, $weekEnd,
                    OrderStatus::Cancelled->value, $weekStart, $weekEnd,
                    OrderStatus::Cancelled->value, $monthStart, $monthEnd,
                    OrderStatus::Cancelled->value,
                    OrderStatus::Cancelled->value,
                    OrderStatus::Draft->value, OrderStatus::Pending->value,
                    OrderStatus::Confirmed->value, OrderStatus::InProgress->value,
                    OrderStatus::Completed->value,
                    OrderStatus::Cancelled->value, PaymentStatus::Unpaid->value, PaymentStatus::PartiallyPaid->value, true,
                    OrderStatus::Cancelled->value, PaymentStatus::Unpaid->value, PaymentStatus::PartiallyPaid->value, true,
                ]
            )
            ->first();

        // 2. Single aggregate query for Expenses today, this week, this month, and all time
        $expenseStats = DB::table('expenses')
            ->whereNull('deleted_at')
            ->selectRaw(
                '
                COALESCE(SUM(CASE WHEN expense_date = ? THEN amount ELSE 0 END), 0) AS expenses_today,
                COALESCE(SUM(CASE WHEN expense_date BETWEEN ? AND ? THEN amount ELSE 0 END), 0) AS expenses_this_week,
                COALESCE(SUM(CASE WHEN expense_date BETWEEN ? AND ? THEN amount ELSE 0 END), 0) AS expenses_this_month,
                COALESCE(SUM(amount), 0) AS expenses_all_time
                ',
                [$todayDate, $weekStartDate, $weekEndDate, $monthStartDate, $monthEndDate]
            )
            ->first();

        // 3. Low-stock count directly in SQL (zero full-table PHP hydration)
        $lowStockCount = InventoryItem::whereColumn('current_stock', '<=', 'reorder_level')->count();

        // 4. 14-day sales trend aggregated directly in SQL (index-friendly range predicate)
        $trendStart = $now->copy()->subDays(13)->startOfDay()->format('Y-m-d H:i:s');
        $dayExpr = DB::connection()->getDriverName() === 'pgsql' ? 'created_at::date' : 'DATE(created_at)';
        $trendRows = DB::table('orders')
            ->whereNull('deleted_at')
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where('created_at', '>=', $trendStart)
            ->selectRaw("{$dayExpr} AS day_key, COALESCE(SUM(total_amount), 0) AS sales, COUNT(*) AS orders")
            ->groupByRaw($dayExpr)
            ->get()
            ->keyBy('day_key');

        $trend = [];
        for ($i = 13; $i >= 0; $i--) {
            $day = $now->copy()->subDays($i);
            $key = $day->toDateString();
            $row = $trendRows->get($key);
            $trend[] = [
                'date' => $key,
                'label' => $day->format('M j'),
                'sales' => round((float) ($row->sales ?? 0), 2),
                'orders' => (int) ($row->orders ?? 0),
            ];
        }

        $salesWeek = round((float) ($orderStats->sales_this_week ?? 0), 2);
        $salesMonth = round((float) ($orderStats->sales_this_month ?? 0), 2);
        $salesAll = round((float) ($orderStats->sales_all_time ?? 0), 2);
        $expensesWeek = round((float) ($expenseStats->expenses_this_week ?? 0), 2);
        $expensesMonth = round((float) ($expenseStats->expenses_this_month ?? 0), 2);
        $expensesAll = round((float) ($expenseStats->expenses_all_time ?? 0), 2);

        $response = response()->json([
            'kpis' => [
                'sales_today' => round((float) ($orderStats->sales_today ?? 0), 2),
                'sales_this_week' => $salesWeek,
                'sales_this_month' => $salesMonth,
                'sales_all_time' => $salesAll,
                'orders_this_week' => (int) ($orderStats->orders_this_week ?? 0),
                'expenses_today' => round((float) ($expenseStats->expenses_today ?? 0), 2),
                'expenses_this_week' => $expensesWeek,
                'expenses_this_month' => $expensesMonth,
                'expenses_all_time' => $expensesAll,
                'net_profit_this_week' => round($salesWeek - $expensesWeek, 2),
                'net_profit_this_month' => round($salesMonth - $expensesMonth, 2),
                'net_profit_all_time' => round($salesAll - $expensesAll, 2),
                'total_orders' => (int) ($orderStats->total_orders ?? 0),
                'pending_orders' => (int) ($orderStats->pending_orders ?? 0),
                'in_progress_orders' => (int) ($orderStats->in_progress_orders ?? 0),
                'completed_orders' => (int) ($orderStats->completed_orders ?? 0),
                'unpaid_orders_count' => (int) ($orderStats->unpaid_orders_count ?? 0),
                'unpaid_balance_total' => round((float) ($orderStats->unpaid_balance_total ?? 0), 2),
                'low_stock_count' => $lowStockCount,
            ],
            'sales_trend_14d' => $trend,
            'recent_orders' => Order::with([
                'customer:id,name,phone',
                'fulfillmentSteps:id,order_id,step_key,label,sort_order,is_completed,completed_at',
            ])
                ->latest()
                ->limit(6)
                ->get(),
        ]);

        $etag = '"'.md5((string) $response->getContent()).'"';
        $dbMs = (int) round((microtime(true) - $startedAt) * 1000);
        $response->setEtag($etag);
        $response->header('Cache-Control', 'private, max-age=5');
        $response->header('X-Server-Db-Ms', (string) $dbMs);
        $response->header('Server-Timing', "db;dur={$dbMs}, total;dur={$dbMs}");
        if ($request->headers->get('If-None-Match') === $etag) {
            $response->setNotModified();
        }

        return $response;
    }
}
