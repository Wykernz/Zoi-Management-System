<?php

namespace App\Enums;

enum DeliveryStatus: string
{
    case AwaitingFulfillment = 'awaiting_fulfillment';
    case ReadyForPickup = 'ready_for_pickup';
    case ReadyForDelivery = 'ready_for_delivery';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case PickedUp = 'picked_up';
    case FailedDelivery = 'failed_delivery';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::AwaitingFulfillment => 'Awaiting Fulfillment',
            self::ReadyForPickup => 'Ready for Pickup',
            self::ReadyForDelivery => 'Ready for Delivery',
            self::OutForDelivery => 'Out for Delivery',
            self::Delivered => 'Delivered',
            self::PickedUp => 'Picked Up',
            self::FailedDelivery => 'Failed Delivery',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::AwaitingFulfillment => 'bg-gray-100 text-gray-700 border border-gray-200',
            self::ReadyForPickup, self::ReadyForDelivery => 'bg-sky-50 text-sky-800 border border-sky-200',
            self::OutForDelivery => 'bg-amber-50 text-amber-800 border border-amber-200',
            self::Delivered, self::PickedUp => 'bg-emerald-50 text-emerald-800 border border-emerald-200',
            self::FailedDelivery => 'bg-orange-50 text-orange-800 border border-orange-200',
            self::Cancelled => 'bg-rose-50 text-rose-800 border border-rose-200',
        };
    }
}
