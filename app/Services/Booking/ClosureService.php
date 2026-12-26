<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\Domain\ReservationStatus;
use App\Exceptions\BookingException;
use App\Models\Closure;
use App\Models\Reservation;
use App\Models\Venue;
use App\Services\WritesInTransaction;
use Illuminate\Database\Eloquent\Collection;

final readonly class ClosureService
{
    use WritesInTransaction;

    /**
     * Começa pela trava da casa, a mesma de book(): uma reserva no mesmo instante ou entrou antes e aparece na lista de
     * afetadas, ou encontra o bloqueio e é recusada. Nenhuma reserva é cancelada sozinha.
     *
     * @throws BookingException
     */
    public function create(string $startsOn, string $endsOn, ?int $servicePeriodId = null, ?string $reason = null, ?int $createdBy = null): Closure
    {
        if ($endsOn < $startsOn) {
            throw BookingException::invalidClosure();
        }

        return $this->transaction('create_closure', function () use ($startsOn, $endsOn, $servicePeriodId, $reason, $createdBy): Closure {
            Venue::query()->increment('booking_sequence');

            return Closure::query()->create([
                'starts_on' => $startsOn,
                'ends_on' => $endsOn,
                'service_period_id' => $servicePeriodId,
                'reason' => $reason,
                'created_by' => $createdBy,
            ]);
        });
    }

    /**
     * @throws BookingException
     */
    public function remove(int $closureId): void
    {
        $this->transaction('remove_closure', fn () => Closure::query()->whereKey($closureId)->delete());
    }

    /**
     * Reservas marcadas dentro do bloqueio, para a recepção resolver uma a uma.
     *
     * @return Collection<int, Reservation>
     */
    public function affected(Closure $closure): Collection
    {
        return Reservation::query()
            ->whereBetween('business_date', [$closure->starts_on, $closure->ends_on])
            ->where('status', ReservationStatus::Booked)
            ->when(! is_null($closure->service_period_id), fn ($query) => $query->where('service_period_id', $closure->service_period_id))
            ->orderBy('start_slot')
            ->orderBy('id')
            ->get();
    }
}
