<?php

namespace App\Policies;

use App\Enums\PaymentRecordStatus;
use App\Models\Payment;
use App\Models\User;

class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('payments.view');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('payments.record');
    }

    public function void(User $user, Payment $payment): bool
    {
        if ($payment->status !== PaymentRecordStatus::Posted) {
            return false;
        }

        return $user->hasPermission('payments.void_or_refund');
    }

    public function refund(User $user): bool
    {
        return $user->hasPermission('payments.void_or_refund');
    }
}
