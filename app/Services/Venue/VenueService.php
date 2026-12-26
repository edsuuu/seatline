<?php

declare(strict_types=1);

namespace App\Services\Venue;

use App\Exceptions\BookingException;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\WritesInTransaction;

/**
 * Ajustes da casa e turnos. Nada aqui cancela nem move reserva já marcada.
 */
final readonly class VenueService
{
    use WritesInTransaction;

    private const int DAY_MINUTES = 1440;

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws BookingException
     */
    public function update(array $values): void
    {
        $this->transaction('update_venue', fn () => Venue::query()->firstOrFail()->update($values));
    }

    /**
     * Um turno na tela é uma linha por dia da semana no banco. As linhas que continuam são mudadas, não recriadas, porque
     * reservas e bloqueios apontam para elas.
     *
     * @param  list<int>  $periodIds  linhas do turno que está sendo editado; vazio para turno novo
     * @param  list<int>  $weekdays
     *
     * @throws BookingException
     */
    public function savePeriod(array $periodIds, string $name, int $opensAt, int $closesAt, int $lastSeatingMinutes, array $weekdays): void
    {
        $length = $this->length($opensAt, $closesAt);
        if ($lastSeatingMinutes >= $length) {
            throw BookingException::periodTooShort();
        }

        $this->transaction('save_period', function () use ($periodIds, $name, $opensAt, $closesAt, $lastSeatingMinutes, $weekdays, $length): void {
            foreach (ServicePeriod::query()->whereKeyNot($periodIds)->orderBy('id')->get() as $other) {
                foreach ($weekdays as $weekday) {
                    $gap = ($other->weekday - $weekday) * self::DAY_MINUTES + $other->opens_at - $opensAt;
                    if ($this->inWeek($gap) < $length || $this->inWeek(-$gap) < $this->length($other->opens_at, $other->closes_at)) {
                        throw BookingException::periodOverlaps($other->name, ServicePeriod::WEEKDAYS[$other->weekday]);
                    }
                }
            }

            ServicePeriod::query()->whereKey($periodIds)->whereNotIn('weekday', $weekdays)->delete();
            $kept = ServicePeriod::query()->whereKey($periodIds)->get()->keyBy('weekday');
            foreach ($weekdays as $weekday) {
                ($kept[$weekday] ?? new ServicePeriod(['weekday' => $weekday]))
                    ->fill(['name' => $name, 'opens_at' => $opensAt, 'closes_at' => $closesAt, 'last_seating_minutes' => $lastSeatingMinutes])
                    ->save();
            }
        });
    }

    /**
     * @param  list<int>  $periodIds
     *
     * @throws BookingException
     */
    public function removePeriod(array $periodIds): void
    {
        $this->transaction('remove_period', fn () => ServicePeriod::query()->whereKey($periodIds)->delete());
    }

    // Fechar na mesma hora em que abre, ou antes, quer dizer dia seguinte.
    private function length(int $opensAt, int $closesAt): int
    {
        return $closesAt > $opensAt ? $closesAt - $opensAt : $closesAt + self::DAY_MINUTES - $opensAt;
    }

    private function inWeek(int $minutes): int
    {
        $week = 7 * self::DAY_MINUTES;

        return (($minutes % $week) + $week) % $week;
    }
}
