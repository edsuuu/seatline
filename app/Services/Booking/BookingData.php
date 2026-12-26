<?php

declare(strict_types=1);

namespace App\Services\Booking;

final readonly class BookingData
{
    public function __construct(
        public string $businessDate,
        public int $startSlot,
        public int $partySize,
        public string $guestName,
        public ?string $guestEmail = null,
        public ?string $guestPhone = null,
        public ?string $idempotencyKey = null,
        public string $source = 'public',
    ) {}
}
