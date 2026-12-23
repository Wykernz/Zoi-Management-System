<?php

namespace App\Enums;

enum ProductionStatus: string
{
    case Queued = 'queued';
    case Preparing = 'preparing';
    case CookingBaking = 'cooking_baking';
    case QualityChecking = 'quality_checking';
    case Completed = 'completed';
    case OnHold = 'on_hold';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Queued => 'Queued',
            self::Preparing => 'Preparing',
            self::CookingBaking => 'Cooking / Baking',
            self::QualityChecking => 'Quality Checking',
            self::Completed => 'Completed',
            self::OnHold => 'On Hold',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Queued => 'bg-gray-100 text-gray-700 border border-gray-200',
            self::Preparing => 'bg-sky-50 text-sky-800 border border-sky-200',
            self::CookingBaking => 'bg-amber-50 text-amber-800 border border-amber-200',
            self::QualityChecking => 'bg-indigo-50 text-indigo-800 border border-indigo-200',
            self::Completed => 'bg-emerald-50 text-emerald-800 border border-emerald-200',
            self::OnHold => 'bg-orange-50 text-orange-800 border border-orange-200',
            self::Cancelled => 'bg-rose-50 text-rose-800 border border-rose-200',
        };
    }
}
