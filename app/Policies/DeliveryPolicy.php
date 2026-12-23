<?php

namespace App\Policies;

use App\Enums\DeliveryStatus;
use App\Enums\FulfillmentType;
use App\Models\Delivery;
use App\Models\User;

class DeliveryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('deliveries.view');
    }

    public function view(User $user, Delivery $delivery): bool
    {
        if ($user->isAdmin() || $user->hasPermission('deliveries.assign') || $user->hasPermission('fulfillment.view')) {
            return true;
        }

        // Delivery staff can view their own assigned deliveries or ready pickups
        return $user->hasPermission('deliveries.view')
            && ($delivery->assigned_to === $user->id || $delivery->method === FulfillmentType::Pickup);
    }

    public function assign(User $user, Delivery $delivery): bool
    {
        if (in_array($delivery->status, [DeliveryStatus::Delivered, DeliveryStatus::PickedUp, DeliveryStatus::Cancelled], true)) {
            return false;
        }

        return $user->hasPermission('deliveries.assign');
    }

    public function updateStatus(User $user, Delivery $delivery): bool
    {
        if (in_array($delivery->status, [DeliveryStatus::Delivered, DeliveryStatus::PickedUp, DeliveryStatus::Cancelled], true)) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        if ($delivery->method === FulfillmentType::Pickup) {
            return $user->hasPermission('deliveries.confirm_pickup');
        }

        return $user->hasPermission('deliveries.update_status')
            && $delivery->assigned_to === $user->id;
    }
}
