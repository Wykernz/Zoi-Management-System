<?php

namespace App\Enums;

enum PaymentType: string
{
    case DownPayment = 'down_payment';
    case Payment = 'payment';
    case Refund = 'refund';

    public function label(): string
    {
        return match ($this) {
            self::DownPayment => 'Down Payment',
            self::Payment => 'Payment',
            self::Refund => 'Refund',
        };
    }
}
