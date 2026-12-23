<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';
    case PartiallyPaid = 'partially_paid';
    case FullyPaid = 'fully_paid';
    case PartiallyRefunded = 'partially_refunded';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::PartiallyPaid => 'Partially Paid',
            self::FullyPaid => 'Fully Paid',
            self::PartiallyRefunded => 'Partially Refunded',
            self::Refunded => 'Refunded',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Unpaid => 'bg-rose-50 text-rose-800 border border-rose-200',
            self::PartiallyPaid => 'bg-amber-50 text-amber-800 border border-amber-200',
            self::FullyPaid => 'bg-emerald-50 text-emerald-800 border border-emerald-200',
            self::PartiallyRefunded => 'bg-purple-50 text-purple-800 border border-purple-200',
            self::Refunded => 'bg-gray-100 text-gray-700 border border-gray-200',
        };
    }
}
