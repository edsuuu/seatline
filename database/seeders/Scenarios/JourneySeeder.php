<?php

declare(strict_types=1);

namespace Database\Seeders\Scenarios;

use App\Domain\SlotClock;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Booking\TableHoldService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Seeder;

/**
 * A casa de exemplo às 19:00, com uma reserva das 18:30 na mesa 7 que não veio: é a falta que o teste marca.
 */
final class JourneySeeder extends Seeder
{
    public function run(TableHoldService $tableHoldService): void
    {
        $this->call(DatabaseSeeder::class);

        $venue = Venue::query()->firstOrFail();
        $table = DiningTable::query()->where('label', '7')->firstOrFail();
        $date = $venue->businessDate(now()->getTimestamp());
        $start = SlotClock::slotAt($venue->clock()->startOfDay($date)) + 74;
        $reservation = Reservation::factory()->create([
            ...Reservation::newToken(),
            'guest_name' => 'Grupo que não veio',
            'status' => 'booked',
            'party_size' => 4,
            'start_slot' => $start,
            'slot_count' => $venue->staySlots(4),
            'business_date' => $date,
            'service_period_id' => ServicePeriod::query()->where('name', 'Jantar')->where('weekday', 5)->firstOrFail()->id,
            'table_label' => $table->label,
        ]);
        $tableHoldService->hold($reservation->id, [$table->id], $start, $reservation->slot_count);
    }
}
