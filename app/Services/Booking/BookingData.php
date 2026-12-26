<?php

declare(strict_types=1);

namespace App\Services\Booking;

final readonly class BookingData
{
    /**
     * Com source "staff" valem as regras da recepção: sem o máximo do link, sem antecedência mínima e sem limite
     * por contato. Só ela escolhe a mesa.
     *
     * @param  list<int>|null  $tableIds
     */
    public function __construct(
        public string $businessDate,
        public int $startSlot,
        public int $partySize,
        public string $guestName,
        public ?string $guestEmail = null,
        public ?string $guestPhone = null,
        public ?string $idempotencyKey = null,
        public string $source = 'public',
        public ?array $tableIds = null,
        public ?string $notes = null,
    ) {}
}
