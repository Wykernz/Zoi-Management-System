<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ProductionStatus;
use App\Models\Delivery;
use App\Models\Order;
use App\Models\ProductionTask;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user()->load('roles.permissions');

        $stats = [];

        if ($user->hasPermission('orders.view')) {
            $stats['total_orders'] = Order::where('status', '!=', OrderStatus::Cancelled->value)->count();
            $stats['pending_orders'] = Order::whereIn('status', [OrderStatus::Draft->value, OrderStatus::Pending->value])->count();
            $stats['in_progress_orders'] = Order::whereIn('status', [OrderStatus::Confirmed->value, OrderStatus::InProgress->value])->count();
            $stats['completed_orders'] = Order::where('status', OrderStatus::Completed->value)->count();
        }

        if ($user->hasPermission('payments.view')) {
            $stats['unpaid_or_partial_orders'] = Order::where('status', '!=', OrderStatus::Cancelled->value)
                ->whereIn('payment_status', [PaymentStatus::Unpaid->value, PaymentStatus::PartiallyPaid->value])
                ->count();
            $stats['sales_this_month'] = (float) Order::where('status', '!=', OrderStatus::Cancelled->value)
                ->whereMonth('created_at', now()->month)
                ->whereYear('created_at', now()->year)
                ->sum('total_amount');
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

        $recentOrders = $user->hasPermission('orders.view')
            ? Order::with(['customer', 'delivery'])->latest()->limit(5)->get()
            : collect();

        $kitchenQueue = $user->hasPermission('production.view')
            ? ProductionTask::with(['order', 'orderItem', 'assignedUser'])
                ->whereNotIn('status', [ProductionStatus::Completed->value, ProductionStatus::Cancelled->value])
                ->orderBy('due_date')
                ->limit(5)
                ->get()
            : collect();

        return view('dashboard.index', [
            'user' => $user,
            'stats' => $stats,
            'recentOrders' => $recentOrders,
            'kitchenQueue' => $kitchenQueue,
        ]);
    }
}
