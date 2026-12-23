<?php

namespace App\Enums;

enum FulfillmentCheckStatus: string
{
    case Verified = 'verified';
    case Partial = 'partial';
    case Discrepancy = 'discrepancy';
    case ExceptionApproved = 'exception_approved';

    public function label(): string
    {
        return match ($this) {
            self::Verified => 'Verified',
            self::Partial => 'Partial Verification',
            self::Discrepancy => 'Discrepancy Found',
            self::ExceptionApproved => 'Exception Approved',
        };
    }
}
