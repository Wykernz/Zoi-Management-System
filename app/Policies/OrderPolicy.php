<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('orders.view');
    }

    public function view(User $user, Order $order): bool
    {
        if ($user->hasPermission('orders.view')) {
            return true;
        }

        // Delivery staff can inspect only orders assigned to them
        if ($user->hasPermission('deliveries.view') && $order->delivery()->where('assigned_to', $user->id)->exists()) {
            return true;
        }

        return false;
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('orders.create');
    }

    public function update(User $user, Order $order): bool
    {
        if (in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
            return false;
        }

        if (in_array($order->status, [OrderStatus::Draft, OrderStatus::Pending], true)) {
            return $user->hasPermission('orders.update_pending') || $user->hasPermission('orders.update_confirmed');
        }

        return $user->hasPermission('orders.update_confirmed');
    }

    public function confirm(User $user, Order $order): bool
    {
        return in_array($order->status, [OrderStatus::Draft, OrderStatus::Pending], true)
            && $user->hasPermission('orders.confirm');
    }

    public function applyDiscount(User $user, Order $order): bool
    {
        if (in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
            return false;
        }

        return $user->hasPermission('orders.apply_discount');
    }

    public function cancel(User $user, Order $order): bool
    {
        if (in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true)) {
            return false;
        }

        if (in_array($order->status, [OrderStatus::Draft, OrderStatus::Pending], true)) {
            return $user->hasPermission('orders.cancel_pending') || $user->hasPermission('orders.cancel_any');
        }

        return $user->hasPermission('orders.cancel_any');
    }
}
