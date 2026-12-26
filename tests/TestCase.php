<?php

declare(strict_types=1);

namespace Tests;

use App\Models\DiningTable;
use App\Models\ServicePeriod;
use App\Models\Venue;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Carbon;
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

    public function captureLog(): TestHandler
    {
        $handler = new TestHandler;
        config(['logging.channels.seatline' => ['driver' => 'custom', 'via' => fn (): Logger => new Logger('seatline', [$handler])]]);
        Log::forgetChannel('seatline');

        return $handler;
    }
}
