<?php

declare(strict_types=1);

namespace App\Domain;

enum NoticeKind: string
{
    case ReservationConfirmed = 'reservation_confirmed';
    case ReservationCancelled = 'reservation_cancelled';
    case WaitlistJoined = 'waitlist_joined';
    case WaitlistCalled = 'waitlist_called';
}
