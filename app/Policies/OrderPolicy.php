<?php

namespace App\Policies;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->is_active;
    }

    public function view(User $user, Order $order): bool
    {
        return (bool) $user->is_active;
    }

    public function create(User $user): bool
    {
        return (bool) $user->is_active;
    }

    public function update(User $user, Order $order): bool
    {
        return (bool) $user->is_active
            && ! in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true);
    }

    public function confirm(User $user, Order $order): bool
    {
        return (bool) $user->is_active
            && in_array($order->status, [OrderStatus::Draft, OrderStatus::Pending], true);
    }

    public function applyDiscount(User $user, Order $order): bool
    {
        return (bool) $user->is_active
            && ! in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true);
    }

    public function cancel(User $user, Order $order): bool
    {
        return (bool) $user->is_active
            && ! in_array($order->status, [OrderStatus::Completed, OrderStatus::Cancelled], true);
    }
}
