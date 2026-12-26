<?php

declare(strict_types=1);

namespace App\Domain;

enum WaitlistStatus: string
{
    case Waiting = 'waiting';
    case Called = 'called';
    case Seated = 'seated';
    case Left = 'left';
    case Removed = 'removed';
    case NoShow = 'no_show';

    public function canBecome(self $next): bool
    {
        return match ($this) {
            self::Waiting => in_array($next, [self::Called, self::Seated, self::Left, self::Removed], true),
            self::Called => $next !== self::Called,
            self::Seated, self::Left, self::Removed, self::NoShow => false,
        };
    }
}
