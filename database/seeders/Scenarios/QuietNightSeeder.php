<?php

declare(strict_types=1);

namespace Database\Seeders\Scenarios;

use App\Models\Venue;

/**
 * Noite sem reservas, em Nova York, para rodar em 31/10/2026: o relógio volta de madrugada e há dois "01:15".
 */
final class QuietNightSeeder extends Scenario
{
    protected function build(): void
    {
        Venue::factory()->create(['timezone' => 'America/New_York', 'offer_interval_minutes' => 15, 'last_tick_at' => now()->getTimestamp()]);
        $this->openEveryNight(180, 60);

        foreach (range(1, 12) as $number) {
            $column = ($number - 1) % 4;
            $row = intdiv($number - 1, 4);
            $this->table($number, $row === 1 ? 'square' : 'round', 60 + $column * 150, 50 + $row * 150, $row === 1 ? 4 : 2);
        }
    }
}
