<?php

namespace App\Enums;

enum StaffPaymentLinkStatus: string
{
    case Initiated = 'initiated';
    case Paid = 'paid';
    case Failed = 'failed';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Initiated => in_array($next, [self::Paid, self::Failed, self::Cancelled, self::Expired], true),
            self::Failed, self::Cancelled, self::Expired => $next === self::Paid,
            self::Paid => false,
        };
    }
}
