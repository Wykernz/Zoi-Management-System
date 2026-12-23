<?php

namespace App\Policies;

use App\Enums\PaymentRecordStatus;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return (bool) $user->is_active;
    }

    public function create(User $user): bool
    {
        return (bool) $user->is_active;
    }

    public function void(User $user, Payment $payment): bool
    {
        return (bool) $user->is_active
            && $payment->status === PaymentRecordStatus::Posted;
    }

    public function refund(User $user): bool
    {
        return (bool) $user->is_active;
    }
}
