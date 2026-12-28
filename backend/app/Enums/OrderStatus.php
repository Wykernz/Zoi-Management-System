<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Pending => 'Pending',
            self::Confirmed => 'Confirmed',
            self::InProgress => 'In Progress',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-gray-100 text-gray-700',
            self::Pending => 'bg-amber-50 text-amber-800 border border-amber-200',
            self::Confirmed => 'bg-sky-50 text-sky-800 border border-sky-200',
            self::InProgress => 'bg-indigo-50 text-indigo-800 border border-indigo-200',
            self::Completed => 'bg-emerald-50 text-emerald-800 border border-emerald-200',
            self::Cancelled => 'bg-rose-50 text-rose-800 border border-rose-200',
        };
    }
}
