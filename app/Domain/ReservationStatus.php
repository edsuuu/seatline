<?php

declare(strict_types=1);

namespace App\Domain;

enum ReservationStatus: string
{
    case Booked = 'booked';
    case Seated = 'seated';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    public function canBecome(self $next): bool
    {
        return match ($this) {
            self::Booked => in_array($next, [self::Seated, self::Cancelled, self::NoShow], true),
            self::Seated => $next === self::Completed,
            self::Completed, self::Cancelled, self::NoShow => false,
        };
    }
}
