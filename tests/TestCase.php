<?php

declare(strict_types=1);

namespace Tests;

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\TableCombination;
use App\Models\Venue;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Monolog\Handler\TestHandler;
use Monolog\Logger;

abstract class TestCase extends BaseTestCase
{
    public const string FRIDAY = '2026-11-13';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        date_default_timezone_set(getenv('TZ') ?: 'UTC');
        $this->travelTo($this->localTime(self::FRIDAY.' 17:00'));
    }

    public function localTime(string $time): Carbon
    {
        return Carbon::parse($time, 'America/Sao_Paulo')->utc();
    }

    public function slot(string $time): int
    {
        return intdiv((int) $this->localTime($time)->getTimestamp(), 900);
    }

    /**
     * Casa com jantar das 18:00 à 01:00 todos os dias, último início às 23:30, e mesas de 1 a 6 lugares.
     *
     * @return list<int>
     */
    public function openVenue(int $tables = 1): array
    {
        Venue::factory()->create();
        foreach (range(0, 6) as $weekday) {
            ServicePeriod::query()->create(['weekday' => $weekday, 'name' => 'Jantar', 'opens_at' => 1080, 'closes_at' => 60, 'last_seating_minutes' => 90]);
        }

        $tableIds = [];
        foreach (range(1, $tables) as $number) {
            $tableIds[] = DiningTable::factory()->create(['label' => (string) $number, 'max_seats' => 6])->id;
        }

        return $tableIds;
    }

    /**
     * @param  list<int>  $tableIds
     */
    public function combine(array $tableIds, int $minSeats, int $maxSeats): void
    {
        TableCombination::query()->create(['name' => implode('+', $tableIds), 'min_seats' => $minSeats, 'max_seats' => $maxSeats])
            ->tables()->attach($tableIds);
    }

    /**
     * Reserva da recepção na sexta dos testes, com a mesa escolhida quando informada.
     *
     * @param  list<int>|null  $tableIds
     */
    public function reserve(string $time, int $partySize = 2, ?array $tableIds = null, string $source = 'staff', ?string $email = null, ?string $phone = null): Reservation
    {
        return app(ReservationService::class)->book(new BookingData(
            businessDate: self::FRIDAY,
            startSlot: $this->slot(self::FRIDAY.' '.$time),
            partySize: $partySize,
            guestName: 'Lia Ferro',
            guestEmail: $email,
            guestPhone: $phone,
            source: $source,
            tableIds: $tableIds,
        ));
    }

    public function at(string $time): void
    {
        $this->travelTo($this->localTime(self::FRIDAY.' '.$time));
    }

    /**
     * Quartos de uma reserva, por mesa.
     *
     * @return array<int, list<int>>
     */
    public function heldSlots(int $reservationId): array
    {
        $held = [];
        foreach (DB::table('table_slots')->where('reservation_id', $reservationId)->orderBy('table_id')->orderBy('slot')->get() as $row) {
            $held[(int) $row->table_id][] = (int) $row->slot;
        }

        return $held;
    }

    public function captureLog(): TestHandler
    {
        $handler = new TestHandler;
        config(['logging.channels.seatline' => ['driver' => 'custom', 'via' => fn (): Logger => new Logger('seatline', [$handler])]]);
        Log::forgetChannel('seatline');

        return $handler;
    }
}
