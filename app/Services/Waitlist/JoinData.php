<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

final readonly class JoinData
{
    public function __construct(
        public string $guestName,
        public int $partySize,
        public ?string $guestEmail = null,
        public ?string $guestPhone = null,
        public string $source = 'door',
    ) {}
}
