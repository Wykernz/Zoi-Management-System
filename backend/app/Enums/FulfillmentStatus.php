<?php

namespace App\Enums;

enum FulfillmentStatus: string
{
    case Pending = 'pending';
    case PartiallyFulfilled = 'partially_fulfilled';
    case Fulfilled = 'fulfilled';
    case FulfilledWithException = 'fulfilled_with_exception';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending Fulfillment',
            self::PartiallyFulfilled => 'Partially Fulfilled',
            self::Fulfilled => 'Fulfilled',
            self::FulfilledWithException => 'Fulfilled (Exception)',
        };
    }

    public function isReadyForHandoff(): bool
    {
        return $this === self::Fulfilled || $this === self::FulfilledWithException;
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Pending => 'bg-gray-100 text-gray-700 border border-gray-200',
            self::PartiallyFulfilled => 'bg-amber-50 text-amber-800 border border-amber-200',
            self::Fulfilled => 'bg-emerald-50 text-emerald-800 border border-emerald-200',
            self::FulfilledWithException => 'bg-gold-soft text-gold-dark border border-gold/40',
        };
    }
}
