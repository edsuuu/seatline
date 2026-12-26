<?php

declare(strict_types=1);

namespace Database\Seeders\Scenarios;

use App\Models\Venue;

/**
 * Casa recém-instalada: sem turnos, sem mesas e com o relógio do sistema parado.
 */
final class FreshHouseSeeder extends Scenario
{
    protected function build(): void
    {
        Venue::factory()->create();
    }
}
