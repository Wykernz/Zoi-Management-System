<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;

class CustomerPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->is_active;
    }

    public function view(User $user, Customer $customer): bool
    {
        return (bool) $user->is_active;
    }

    public function create(User $user): bool
    {
        return (bool) $user->is_active;
    }

    public function update(User $user, Customer $customer): bool
    {
        return (bool) $user->is_active;
    }

    public function archive(User $user, Customer $customer): bool
    {
        return (bool) $user->is_active;
    }
}
