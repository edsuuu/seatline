<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\Domain\Availability;
use App\Domain\ReservationStatus;
use App\Domain\SlotClock;
use App\Exceptions\BookingException;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use LogicException;
use Throwable;

final readonly class ReservationService
{
    private const int ATTEMPTS = 3;

    public function __construct(private TableHoldService $tableHoldService) {}

    /**
     * @return list<array{slot: int, label: string, period_id: int, period_name: string}>
     */
    public function starts(Venue $venue, string $businessDate, int $partySize): array
    {
        $slotCount = $venue->staySlots($partySize);

        return $this->availability($venue, $businessDate, $slotCount)
            ->starts($businessDate, $partySize, $slotCount, now()->getTimestamp());
    }

    /**
     * O mesmo envio, em sequência ou no mesmo instante, devolve a reserva que já existe.
     *
     * @throws BookingException
     */
    public function book(BookingData $data): Reservation
    {
        $existing = $this->findByIdempotencyKey($data->idempotencyKey);
        if (! is_null($existing)) {
            return $existing;
        }

        $venue = Venue::query()->first() ?? throw BookingException::venueNotOpen();
        if ($data->partySize < 1 || $data->partySize > $venue->max_party_online) {
            throw BookingException::invalidParty($venue->max_party_online);
        }

        $slotCount = $venue->staySlots($data->partySize);
        $availability = $this->availability($venue, $data->businessDate, $slotCount);
        $starts = $availability->starts($data->businessDate, $data->partySize, $slotCount, now()->getTimestamp());
        $start = array_find($starts, fn (array $start): bool => $start['slot'] === $data->startSlot);
        if (is_null($start)) {
            // Dois envios iguais no mesmo instante: o primeiro pode ter gravado entre a primeira leitura e esta.
            return $this->findByIdempotencyKey($data->idempotencyKey) ?? throw BookingException::startNotOffered();
        }

        $labels = DiningTable::query()->pluck('label', 'id');

        foreach ($availability->freeCandidates($data->startSlot, $slotCount, $data->partySize) as $tableIds) {
            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $attributes = [
                'token_hash' => hash('sha256', $token),
                'token_encrypted' => $token,
                'idempotency_key' => $data->idempotencyKey,
                'source' => $data->source,
                'guest_name' => $data->guestName,
                'guest_email' => $data->guestEmail,
                'guest_phone' => $data->guestPhone,
                'contact_hash' => $this->contactHash($data),
                'party_size' => $data->partySize,
                'start_slot' => $data->startSlot,
                'slot_count' => $slotCount,
                'business_date' => $data->businessDate,
                'service_period_id' => $start['period_id'],
                'status' => ReservationStatus::Booked,
                'table_label' => implode('+', array_map(fn (int $tableId): string => (string) $labels[$tableId], $tableIds)),
            ];

            try {
                return $this->transaction('book', function () use ($attributes, $tableIds): Reservation {
                    Venue::query()->increment('booking_sequence');
                    $reservation = Reservation::query()->create($attributes);
                    $this->tableHoldService->hold($reservation->id, $tableIds, $reservation->start_slot, $reservation->slot_count);

                    return $reservation;
                });
            } catch (UniqueConstraintViolationException) {
                // Violação sem reserva com a mesma chave de envio só pode ser de table_slots: tenta a próxima mesa.
                $existing = $this->findByIdempotencyKey($data->idempotencyKey);
                if (! is_null($existing)) {
                    return $existing;
                }
            }
        }

        throw BookingException::noTableAvailable();
    }

    /**
     * @throws BookingException
     */
    public function seat(int $reservationId): void
    {
        $venue = Venue::query()->firstOrFail();
        $clock = $venue->clock();
        $now = now()->getTimestamp();
        $today = $clock->businessDate($now, ServicePeriod::forDomain());

        $this->transaction('seat', function () use ($reservationId, $clock, $now, $today): void {
            $this->transition($reservationId, ReservationStatus::Booked, ReservationStatus::Seated, ['seated_at' => $now]);

            $reservation = Reservation::query()->findOrFail($reservationId);
            if ($reservation->business_date !== $today) {
                throw BookingException::otherDay();
            }

            $tableIds = $this->tableHoldService->tableIds($reservationId);
            foreach ($tableIds as $tableId) {
                $taken = DiningTable::query()
                    ->whereKey($tableId)
                    ->whereNull('seated_reservation_id')
                    ->update(['seated_reservation_id' => $reservationId]);

                if ($taken === 0) {
                    throw BookingException::tableStillSeated(DiningTable::query()->findOrFail($tableId)->label);
                }
            }

            $early = $reservation->start_slot - SlotClock::slotAt($now);
            if ($early <= 0) {
                return;
            }

            try {
                $this->tableHoldService->hold($reservationId, $tableIds, SlotClock::slotAt($now), $early);
            } catch (UniqueConstraintViolationException) {
                throw BookingException::tableHeldBefore($reservation->table_label, $clock->timeLabel($reservation->start_slot));
            }
        });
    }

    /**
     * @throws BookingException
     */
    public function release(int $reservationId): void
    {
        $now = now()->getTimestamp();

        $this->transaction('release', function () use ($reservationId, $now): void {
            $this->transition($reservationId, ReservationStatus::Seated, ReservationStatus::Completed, ['left_at' => $now]);

            DiningTable::query()->where('seated_reservation_id', $reservationId)->update(['seated_reservation_id' => null]);
            $this->tableHoldService->releaseFrom($reservationId, SlotClock::slotAt($now));
        });
    }

    /**
     * Primeiro comando de toda operação sobre reserva existente: prende a linha e só segue quem a achou no
     * estado esperado. A revision muda sempre porque o MySQL conta zero linhas quando nenhum valor muda.
     *
     * @param  array<string, int>  $values
     *
     * @throws BookingException
     */
    private function transition(int $reservationId, ReservationStatus $from, ReservationStatus $to, array $values): void
    {
        if (! $from->canBecome($to)) {
            throw new LogicException("Reservation cannot go from {$from->value} to {$to->value}.");
        }

        $changed = Reservation::query()
            ->whereKey($reservationId)
            ->where('status', $from)
            ->update([...$values, 'status' => $to, 'revision' => DB::raw('revision + 1')]);

        if ($changed === 0) {
            throw BookingException::reservationChanged();
        }
    }

    /**
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws BookingException
     * @throws UniqueConstraintViolationException
     */
    private function transaction(string $operation, Closure $callback): mixed
    {
        try {
            return DB::transaction($callback, self::ATTEMPTS);
        } catch (BookingException|UniqueConstraintViolationException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // Sem a mensagem: a de banco traz os valores gravados, que são dado pessoal.
            Log::channel('seatline')->error('[ERROR] reservation write failed', [
                'operation' => $operation,
                'exception' => $exception::class,
                'code' => $exception->getCode(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            throw BookingException::failed();
        }
    }

    private function availability(Venue $venue, string $businessDate, int $slotCount): Availability
    {
        $clock = $venue->clock();
        $periods = ServicePeriod::forDomain();

        $tables = [];
        foreach (DiningTable::query()->where('is_active', true)->get() as $table) {
            $tables[] = ['id' => $table->id, 'min_seats' => $table->min_seats, 'max_seats' => $table->max_seats];
        }

        $edges = [];
        foreach ($periods as $period) {
            $window = $clock->window($period, $businessDate);
            if (! is_null($window)) {
                array_push($edges, $window['opens'], $window['closes']);
            }
        }

        $busy = [];
        if (! empty($edges)) {
            $lastSlot = SlotClock::slotAt(max($edges)) + $slotCount;
            $rows = DB::table('table_slots')
                ->whereBetween('slot', [SlotClock::slotAt(min($edges)), $lastSlot])
                ->get(['table_id', 'slot']);
            foreach ($rows as $row) {
                $busy[(int) $row->table_id][(int) $row->slot] = true;
            }
        }

        return new Availability(
            $clock,
            $periods,
            $tables,
            $busy,
            $venue->offer_interval_minutes,
            $venue->min_notice_minutes,
            $venue->horizon_days,
        );
    }

    private function findByIdempotencyKey(?string $key): ?Reservation
    {
        return is_null($key) ? null : Reservation::query()->where('idempotency_key', $key)->first();
    }

    private function contactHash(BookingData $data): ?string
    {
        $email = mb_strtolower(mb_trim((string) $data->guestEmail));
        $contact = $email !== '' ? $email : (string) preg_replace('/\D/', '', (string) $data->guestPhone);

        return $contact === '' ? null : hash_hmac('sha256', $contact, (string) config('app.key'));
    }
}
