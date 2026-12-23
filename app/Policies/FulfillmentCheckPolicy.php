<?php

namespace App\Policies;

use App\Models\FulfillmentCheck;
use App\Models\User;

class FulfillmentCheckPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('fulfillment.view');
    }

    public function verify(User $user): bool
    {
        return $user->hasPermission('fulfillment.verify');
    }

    public function approveException(User $user): bool
    {
        return $user->hasPermission('fulfillment.approve_exception');
    }

    public function view(User $user, FulfillmentCheck $check): bool
    {
        return $user->hasPermission('fulfillment.view');
    }
}
