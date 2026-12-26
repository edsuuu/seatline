<?php

declare(strict_types=1);

namespace App\Services\Floor;

use App\Domain\FloorPlan;
use App\Domain\ReservationStatus;
use App\Domain\SlotClock;
use App\Exceptions\BookingException;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\TableCombination;
use App\Models\Venue;
use App\Services\WritesInTransaction;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A planta do gerente: mesas, junções e elementos fixos. Nada aqui cancela nem move reserva.
 *
 * @phpstan-type Fixture array{label: string, x: int, y: int, width: int, height: int}
 */
final readonly class FloorService
{
    use WritesInTransaction;

    private const int LARGEST_JOIN = 4;

    /**
     * @throws BookingException
     */
    public function saveTable(?int $tableId, string $label, string $shape, int $minSeats, int $maxSeats, bool $isUpright = false): DiningTable
    {
        [$width, $height] = FloorPlan::size($shape, $maxSeats, $isUpright);
        $values = ['label' => $label, 'shape' => $shape, 'min_seats' => $minSeats, 'max_seats' => $maxSeats, 'width' => $width, 'height' => $height];

        try {
            return $this->transaction('save_table', function () use ($tableId, $values): DiningTable {
                if (is_null($tableId)) {
                    return DiningTable::query()->create([...$values, ...$this->freePlace()]);
                }

                $table = DiningTable::query()->findOrFail($tableId);
                $table->update($values);

                return $table;
            });
        } catch (UniqueConstraintViolationException) {
            throw BookingException::tableLabelTaken($label);
        }
    }

    /**
     * @throws BookingException
     */
    public function moveTable(int $tableId, int $x, int $y): void
    {
        $this->transaction('move_table', fn (): int => DiningTable::query()->whereKey($tableId)->update(['x' => FloorPlan::snap($x), 'y' => FloorPlan::snap($y)]));
    }

    /**
     * @throws BookingException
     */
    public function setTableActive(int $tableId, bool $isActive): void
    {
        $this->transaction('set_table_active', fn (): int => DiningTable::query()->whereKey($tableId)->update(['is_active' => $isActive]));
    }

    /**
     * Só some a mesa que ninguém usa: sem grupo sentado, sem quarto segurado e fora de qualquer junção.
     *
     * @throws BookingException
     */
    public function removeTable(int $tableId): void
    {
        $this->transaction('remove_table', function () use ($tableId): void {
            $isUsed = DB::table('table_slots')->where('table_id', $tableId)->exists()
                || DB::table('combination_table')->where('dining_table_id', $tableId)->exists();
            if ($isUsed || DiningTable::query()->whereKey($tableId)->whereNull('seated_reservation_id')->delete() === 0) {
                throw BookingException::tableInUse();
            }
        });
    }

    /**
     * Juntar de novo as mesmas mesas troca a capacidade e volta a usar a junção.
     *
     * @param  list<int>  $tableIds
     *
     * @throws BookingException
     */
    public function combine(array $tableIds, int $minSeats, int $maxSeats): TableCombination
    {
        $tableIds = array_values(array_unique($tableIds));
        sort($tableIds);
        if (count($tableIds) < 2 || count($tableIds) > self::LARGEST_JOIN) {
            throw BookingException::joinSize(self::LARGEST_JOIN);
        }

        return $this->transaction('combine', function () use ($tableIds, $minSeats, $maxSeats): TableCombination {
            if (DiningTable::query()->whereKey($tableIds)->where('is_active', true)->count() !== count($tableIds)) {
                throw BookingException::unitUnavailable();
            }

            $values = ['name' => DiningTable::labelFor($tableIds), 'min_seats' => $minSeats, 'max_seats' => $maxSeats, 'is_active' => true];
            $existing = TableCombination::query()->with('tables:id')->get()
                ->first(fn (TableCombination $combination): bool => $combination->tables->sortBy('id')->modelKeys() === $tableIds);
            if (! is_null($existing)) {
                $existing->update($values);

                return $existing;
            }

            $combination = TableCombination::query()->create($values);
            $combination->tables()->attach($tableIds);

            return $combination;
        });
    }

    /**
     * @throws BookingException
     */
    public function setCombinationActive(int $combinationId, bool $isActive): void
    {
        $this->transaction('set_combination_active', fn (): int => TableCombination::query()->whereKey($combinationId)->update(['is_active' => $isActive]));
    }

    /**
     * Reservas por chegar que seguram todas estas mesas. Para uma mesa só, também as que a usam numa junção.
     *
     * @param  list<int>  $tableIds
     * @return Collection<int, Reservation>
     */
    public function affected(array $tableIds): Collection
    {
        $reservationIds = DB::table('table_slots')
            ->whereIn('table_id', $tableIds)
            ->where('slot', '>=', SlotClock::slotAt(now()->getTimestamp()))
            ->groupBy('reservation_id')
            ->havingRaw('count(distinct table_id) = ?', [count($tableIds)])
            ->pluck('reservation_id');

        return Reservation::query()
            ->whereKey($reservationIds)
            ->where('status', ReservationStatus::Booked)
            ->orderBy('start_slot')
            ->orderBy('id')
            ->get();
    }

    /**
     * Cria o elemento, ou muda o que está nesta posição da lista.
     *
     * @throws BookingException
     */
    public function saveFixture(?int $index, string $label, int $width, int $height): int
    {
        return $this->changeFixtures(function (array $fixtures) use ($index, $label, $width, $height): array {
            $place = is_null($index) ? $this->freePlace() : ['x' => $fixtures[$index]['x'], 'y' => $fixtures[$index]['y']];
            $index ??= count($fixtures);
            $fixtures[$index] = ['label' => $label, ...$place, 'width' => $width, 'height' => $height];

            return [$fixtures, $index];
        }, $index);
    }

    /**
     * @throws BookingException
     */
    public function moveFixture(int $index, int $x, int $y): void
    {
        $this->changeFixtures(function (array $fixtures) use ($index, $x, $y): array {
            $fixtures[$index] = [...$fixtures[$index], 'x' => FloorPlan::snap($x), 'y' => FloorPlan::snap($y)];

            return [$fixtures, $index];
        }, $index);
    }

    /**
     * @throws BookingException
     */
    public function removeFixture(int $index): void
    {
        $this->changeFixtures(function (array $fixtures) use ($index): array {
            unset($fixtures[$index]);

            return [array_values($fixtures), $index];
        }, $index);
    }

    /**
     * Os elementos moram numa coluna JSON da casa; a trava da casa evita que dois gerentes gravem um por cima do outro.
     *
     * @param  callable(list<Fixture>): array{list<Fixture>, int}  $change
     *
     * @throws BookingException
     */
    private function changeFixtures(callable $change, ?int $expectedIndex): int
    {
        return $this->transaction('change_fixtures', function () use ($change, $expectedIndex): int {
            Venue::query()->increment('booking_sequence');
            $venue = Venue::query()->firstOrFail();
            $fixtures = $venue->fixtures ?? [];
            if (! is_null($expectedIndex) && ! isset($fixtures[$expectedIndex])) {
                throw BookingException::floorChanged();
            }

            [$changed, $index] = $change($fixtures);
            $venue->update(['fixtures' => $changed]);

            return $index;
        });
    }

    /**
     * Peça nova nasce embaixo de tudo, à esquerda, para não cair em cima de outra.
     *
     * @return array{x: int, y: int}
     */
    private function freePlace(): array
    {
        $bottom = (int) DiningTable::query()->max(DB::raw('y + height'));
        foreach (Venue::query()->first()->fixtures ?? [] as $fixture) {
            $bottom = max($bottom, $fixture['y'] + $fixture['height']);
        }

        return ['x' => 40, 'y' => FloorPlan::snap($bottom + 40)];
    }
}
