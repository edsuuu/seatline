<?php

declare(strict_types=1);

namespace App\Domain;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Noites inventadas para medir a estimativa: chegadas ao acaso, 14 mesas, duas junções e quatro mesas com reservas.
 * Minuto a minuto, a recepção senta quem chegou antes na primeira unidade livre que serve.
 *
 * @phpstan-import-type Unit from SeatingPlan
 * @phpstan-import-type Occupant from WaitEstimator
 * @phpstan-import-type Upcoming from WaitEstimator
 * @phpstan-import-type Tonight from WaitEstimator
 *
 * @phpstan-type Wait array{low: int, high: int, waited: int, position: int}
 * @phpstan-type Party array{size: int, arrived_at: int, low: int|null, high: int|null, position: int}
 * @phpstan-type Seating array{table_ids: list<int>, band: int, seated_at: int, leaves_at: int}
 */
final class NightSimulation
{
    /** Permanência configurada da casa simulada, por faixa de tamanho. */
    public const array PLANNED = [90, 105, 120, 150];

    public const int TABLES = 14;

    private const array MEDIAN_STAYS = [70, 90, 110, 130];

    private const int LAST_MINUTE = 480;

    private Randomizer $randomizer;

    /** @var list<Unit> */
    private array $units = [];

    public function __construct(int $seed)
    {
        $this->randomizer = new Randomizer(new Mt19937($seed));

        foreach ([[6, 1, 2], [6, 2, 4], [2, 4, 6]] as [$count, $minimum, $maximum]) {
            for ($index = 0; $index < $count; $index++) {
                $this->units[] = ['table_ids' => [count($this->units) + 1], 'min_seats' => $minimum, 'max_seats' => $maximum];
            }
        }
        $this->units[] = ['table_ids' => [9, 10], 'min_seats' => 5, 'max_seats' => 8];
        $this->units[] = ['table_ids' => [11, 12], 'min_seats' => 5, 'max_seats' => 8];
    }

    /**
     * @param  float  $pace  1 é o ritmo do histórico; 1,15 é uma noite 15% mais lenta
     * @param  WaitEstimator|null  $estimator  sem ele a noite só gera permanências
     * @return array{stays: array<int, list<int>>, waits: list<Wait>}
     */
    public function run(float $pace = 1.0, ?WaitEstimator $estimator = null): array
    {
        $stays = [[], [], [], []];
        $waits = [];
        /** @var array<int, Party> $queue */
        $queue = [];
        /** @var list<Seating> $seatings */
        $seatings = [];
        $upcoming = [];
        foreach ([2, 8, 9, 13] as $tableId) {
            foreach ([120, 240] as $start) {
                $upcoming[] = ['table_id' => $tableId, 'band' => $tableId > 12 ? 2 : ($tableId > 6 ? 1 : 0), 'start' => $start];
            }
        }

        for ($minute = 0; $minute <= self::LAST_MINUTE; $minute++) {
            $taken = [];
            foreach ($seatings as $seating) {
                if ($seating['leaves_at'] > $minute) {
                    $taken += array_fill_keys($seating['table_ids'], true);
                }
            }

            foreach ($upcoming as $index => $reservation) {
                if ($reservation['start'] <= $minute && ! isset($taken[$reservation['table_id']])) {
                    $seatings[] = $this->seat([$reservation['table_id']], $reservation['band'], $minute, $pace, $stays);
                    $taken[$reservation['table_id']] = true;
                    unset($upcoming[$index]);
                }
            }

            $newcomers = $this->arrivals($minute);
            foreach ($newcomers as $size) {
                $queue[] = ['size' => $size, 'arrived_at' => $minute, 'low' => null, 'high' => null, 'position' => 0];
            }

            foreach ($queue as $index => $party) {
                $tableIds = $this->freeUnit($party['size'], $minute, $taken, $upcoming);
                if (! is_null($tableIds)) {
                    $seatings[] = $this->seat($tableIds, SeatingPlan::band($party['size']), $minute, $pace, $stays);
                    $taken += array_fill_keys($tableIds, true);
                    unset($queue[$index]);
                    if (! is_null($party['low']) && ! is_null($party['high'])) {
                        $waits[] = ['low' => $party['low'], 'high' => $party['high'], 'waited' => $minute - $party['arrived_at'], 'position' => $party['position']];
                    }
                }
            }

            if (is_null($estimator) || empty($newcomers) || empty($queue)) {
                continue;
            }

            $ranges = $this->estimate($estimator, $seatings, $upcoming, $queue, $minute);
            foreach (array_keys($queue) as $position => $index) {
                if ($queue[$index]['arrived_at'] === $minute && ! is_null($ranges[$position])) {
                    $queue[$index] = ['low' => $ranges[$position]['low'], 'high' => $ranges[$position]['high'], 'position' => $position + 1] + $queue[$index];
                }
            }
        }

        return ['stays' => $stays, 'waits' => $waits];
    }

    /**
     * @param  list<Seating>  $seatings
     * @param  array<int, array{table_id: int, band: int, start: int}>  $upcoming
     * @param  array<int, Party>  $queue
     * @return list<array{low: int, high: int, is_initial: bool}|null>
     */
    private function estimate(WaitEstimator $estimator, array $seatings, array $upcoming, array $queue, int $minute): array
    {
        $occupants = [];
        $tonight = [];
        foreach ($seatings as $seating) {
            $minutes = $minute - $seating['seated_at'];
            $hasLeft = $seating['leaves_at'] <= $minute;
            $tonight[] = ['band' => $seating['band'], 'minutes' => $minutes, 'has_left' => $hasLeft];
            if (! $hasLeft) {
                $occupants[] = ['table_ids' => $seating['table_ids'], 'band' => $seating['band'], 'minutes' => $minutes];
            }
        }

        $reservations = [];
        foreach ($upcoming as $reservation) {
            $reservations[] = ['table_ids' => [$reservation['table_id']], 'band' => $reservation['band'], 'starts_in' => max(0, $reservation['start'] - $minute)];
        }

        return $estimator->ranges($this->units, $occupants, $reservations, array_column($queue, 'size'), $tonight, $this->randomizer->getInt(0, 1 << 30));
    }

    /**
     * @param  array<int, true>  $taken
     * @param  array<int, array{table_id: int, band: int, start: int}>  $upcoming
     * @return list<int>|null
     */
    private function freeUnit(int $partySize, int $minute, array $taken, array $upcoming): ?array
    {
        $blocked = $taken;
        foreach ($upcoming as $reservation) {
            if ($reservation['start'] < $minute + self::PLANNED[SeatingPlan::band($partySize)]) {
                $blocked[$reservation['table_id']] = true;
            }
        }

        return array_find(
            SeatingPlan::candidates($this->units, $partySize),
            fn (array $tableIds): bool => empty(array_intersect_key($blocked, array_flip($tableIds))),
        );
    }

    /**
     * @param  list<int>  $tableIds
     * @param  array<int, list<int>>  $stays
     * @return Seating
     */
    private function seat(array $tableIds, int $band, int $minute, float $pace, array &$stays): array
    {
        // Permanência com distribuição log-normal, o formato comum de duração de refeição.
        $normal = sqrt(-2 * log(1 - $this->randomizer->nextFloat())) * cos(2 * M_PI * $this->randomizer->nextFloat());
        $stay = max(25, (int) round(self::MEDIAN_STAYS[$band] * $pace * exp(0.3 * $normal)));
        $stays[$band][] = $stay;

        return ['table_ids' => $tableIds, 'band' => $band, 'seated_at' => $minute, 'leaves_at' => $minute + $stay];
    }

    /**
     * Tamanho de cada grupo que chega neste minuto.
     *
     * @return list<int>
     */
    private function arrivals(int $minute): array
    {
        $rate = match (true) {
            $minute < 60 => 0.10,
            $minute < 210 => 0.19,
            $minute < 300 => 0.08,
            default => 0.0,
        };

        $sizes = [];
        $limit = exp(-$rate);
        $product = $this->randomizer->nextFloat();
        while ($product > $limit) {
            $chance = $this->randomizer->getInt(1, 100);
            $sizes[] = match (true) {
                $chance <= 45 => $this->randomizer->getInt(1, 2),
                $chance <= 83 => $this->randomizer->getInt(3, 4),
                $chance <= 96 => $this->randomizer->getInt(5, 6),
                default => $this->randomizer->getInt(7, 8),
            };
            $product *= $this->randomizer->nextFloat();
        }

        return $sizes;
    }
}
