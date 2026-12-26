<?php

declare(strict_types=1);

namespace App\Services\Booking;

use App\Domain\Availability;
use App\Domain\NoticeKind;
use App\Domain\ReservationStatus;
use App\Domain\SlotClock;
use App\Exceptions\BookingException;
use App\Models\Closure as VenueClosure;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Notices\NoticeService;
use App\Services\WritesInTransaction;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Vida inteira da reserva. Ordem das travas em toda operação: linha da reserva, mesas por id, quartos.
 *
 * @phpstan-import-type Start from Availability
 *
 * @phpstan-type FreeUnit array{table_ids: list<int>, label: string, min_seats: int, max_seats: int}
 */
final readonly class ReservationService
{
    use WritesInTransaction;

    public function __construct(
        private TableHoldService $tableHoldService,
        private NoticeService $noticeService,
    ) {}

    /**
     * @return list<Start>
     */
    public function starts(Venue $venue, string $businessDate, int $partySize, bool $byStaff = false): array
    {
        $slotCount = $venue->staySlots($partySize);

        return $this->availability($venue, $businessDate, $slotCount, $byStaff)
            ->starts($businessDate, $partySize, $slotCount, now()->getTimestamp());
    }

    /**
     * Mesas e junções em uso que recebem o grupo e estão livres no período, menos as da própria reserva. O mínimo de
     * lugares não conta: quem escolhe à mão pode pôr duas pessoas numa mesa de seis.
     *
     * @return list<FreeUnit>
     */
    public function freeUnits(int $fromSlot, int $untilSlot, int $partySize, ?int $reservationId = null): array
    {
        $taken = DB::table('table_slots')
            ->where('slot', '>=', $fromSlot)
            ->where('slot', '<', $untilSlot)
            ->when(! is_null($reservationId), fn (Builder $query) => $query->where('reservation_id', '<>', $reservationId))
            ->distinct()
            ->pluck('table_id');
        if ($fromSlot <= SlotClock::slotAt(now()->getTimestamp())) {
            $taken = $taken->merge(DiningTable::query()->whereNotNull('seated_reservation_id')->where('seated_reservation_id', '<>', (int) $reservationId)->pluck('id'));
        }

        $labels = DiningTable::query()->pluck('label', 'id');
        $units = [];
        foreach (DiningTable::units() as $unit) {
            if ($partySize <= $unit['max_seats'] && $taken->intersect($unit['table_ids'])->isEmpty()) {
                $units[] = [
                    'table_ids' => $unit['table_ids'],
                    'label' => implode('+', array_map(fn (int $tableId): string => (string) $labels[$tableId], $unit['table_ids'])),
                    'min_seats' => $unit['min_seats'],
                    'max_seats' => $unit['max_seats'],
                ];
            }
        }
        usort($units, fn (array $first, array $second): int => [$first['max_seats'], count($first['table_ids'])] <=> [$second['max_seats'], count($second['table_ids'])]);

        return $units;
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
        $byStaff = $data->source === 'staff';
        if ($data->partySize < 1 || (! $byStaff && $data->partySize > $venue->max_party_online)) {
            throw $byStaff ? BookingException::emptyParty() : BookingException::invalidParty($venue->max_party_online);
        }

        $slotCount = $venue->staySlots($data->partySize);
        $availability = $this->availability($venue, $data->businessDate, $slotCount, $byStaff);
        $starts = $availability->openStarts($data->businessDate, now()->getTimestamp());
        $start = array_find($starts, fn (array $start): bool => $start['slot'] === $data->startSlot);
        if (is_null($start)) {
            throw BookingException::startNotOffered();
        }

        $chosen = $byStaff ? $data->tableIds : null;
        $candidates = is_null($chosen)
            ? $availability->freeCandidates($data->startSlot, $slotCount, $data->partySize)
            : [$this->usableUnit($chosen, $data->partySize)];

        foreach ($candidates as $tableIds) {
            $attributes = [
                ...Reservation::newToken(),
                'idempotency_key' => $data->idempotencyKey,
                'source' => $data->source,
                'guest_name' => $data->guestName,
                'guest_email' => $data->guestEmail,
                'guest_phone' => $data->guestPhone,
                'contact_hash' => Reservation::contactHash($data->guestEmail, $data->guestPhone),
                'party_size' => $data->partySize,
                'start_slot' => $data->startSlot,
                'slot_count' => $slotCount,
                'business_date' => $data->businessDate,
                'service_period_id' => $start['period_id'],
                'status' => ReservationStatus::Booked,
                'table_label' => DiningTable::labelFor($tableIds),
                'notes' => $data->notes,
            ];

            try {
                return $this->transaction('book', function () use ($attributes, $tableIds, $venue, $byStaff): Reservation {
                    Venue::query()->increment('booking_sequence');

                    $existing = $this->findByIdempotencyKey($attributes['idempotency_key']);
                    if (! is_null($existing)) {
                        return $existing;
                    }

                    $this->refuseBlocked($attributes['business_date'], $attributes['service_period_id']);
                    if (! $byStaff) {
                        $this->refuseContactOverLimit($attributes['contact_hash'], $venue->max_active_per_contact);
                    }

                    $reservation = Reservation::query()->create($attributes);
                    $this->tableHoldService->hold($reservation->id, $tableIds, $reservation->start_slot, $reservation->slot_count);
                    $this->noticeService->recordForReservation(NoticeKind::ReservationConfirmed, $reservation);

                    return $reservation;
                });
            } catch (UniqueConstraintViolationException) {
                // A chave de envio foi conferida dentro da trava da casa, então a violação é de table_slots.
                continue;
            }
        }

        // Dois envios iguais no mesmo instante: o primeiro pode ter lotado a casa entre a primeira leitura e esta.
        return $this->findByIdempotencyKey($data->idempotencyKey)
            ?? throw (is_null($chosen) ? BookingException::noTableAvailable() : BookingException::tableTaken());
    }

    /**
     * Pelo link vale o prazo da casa; a recepção cancela a qualquer hora.
     *
     * @throws BookingException
     */
    public function cancel(int $reservationId, bool $byGuest = false): void
    {
        $venue = Venue::query()->firstOrFail();
        $now = now()->getTimestamp();

        $this->transaction('cancel', function () use ($reservationId, $byGuest, $venue, $now): void {
            $reservation = $this->transition($reservationId, ReservationStatus::Booked, ReservationStatus::Cancelled, ['cancelled_at' => $now]);
            $deadline = $reservation->start_slot * SlotClock::SLOT_SECONDS - $venue->cancel_until_minutes * 60;
            if ($byGuest && $now > $deadline) {
                throw BookingException::cancelTooLate($venue->cancel_until_minutes, $venue->phone);
            }

            $this->tableHoldService->releaseFrom($reservationId, 0);
            $this->noticeService->recordForReservation(NoticeKind::ReservationCancelled, $reservation);
        });
    }

    /**
     * @throws BookingException
     */
    public function noShow(int $reservationId): void
    {
        $venue = Venue::query()->firstOrFail();
        $now = now()->getTimestamp();

        $this->transaction('no_show', function () use ($reservationId, $venue, $now): void {
            $reservation = $this->transition($reservationId, ReservationStatus::Booked, ReservationStatus::NoShow, ['no_show_at' => $now]);
            if ($now < $reservation->start_slot * SlotClock::SLOT_SECONDS) {
                throw BookingException::notLateYet($venue->clock()->timeLabel($reservation->start_slot));
            }

            $this->tableHoldService->releaseFrom($reservationId, 0);
        });
    }

    /**
     * @throws BookingException
     */
    public function seat(int $reservationId): void
    {
        $this->seatBooked($reservationId, false);
    }

    /**
     * Grupo sem reserva. Vindo da fila sem chamada, a origem é "waitlist".
     *
     * @param  list<int>  $tableIds
     *
     * @throws BookingException
     */
    public function walkIn(int $partySize, array $tableIds, ?string $guestName = null, string $source = 'walk_in'): Reservation
    {
        return $this->occupyNow($partySize, $tableIds, $guestName, $source, ReservationStatus::Seated);
    }

    /**
     * Reserva de apoio de quem foi chamado da fila. O fim dela é decidido só pela fila.
     *
     * @param  list<int>  $tableIds
     *
     * @throws BookingException
     */
    public function holdForCall(int $partySize, array $tableIds, ?string $guestName): Reservation
    {
        return $this->occupyNow($partySize, $tableIds, $guestName, 'waitlist', ReservationStatus::Booked);
    }

    /**
     * @throws BookingException
     */
    public function seatCalled(int $reservationId): void
    {
        $this->seatBooked($reservationId, true);
    }

    /**
     * @throws BookingException
     */
    public function dropCall(int $reservationId): void
    {
        $this->transaction('drop_call', function () use ($reservationId): void {
            $this->transition($reservationId, ReservationStatus::Booked, ReservationStatus::Cancelled, ['cancelled_at' => now()->getTimestamp()], true);
            $this->tableHoldService->releaseFrom($reservationId, 0);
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

            $this->leaveTables($reservationId);
            $this->tableHoldService->releaseFrom($reservationId, SlotClock::slotAt($now));
        });
    }

    /**
     * @param  list<int>  $tableIds
     *
     * @throws BookingException
     */
    public function move(int $reservationId, array $tableIds): void
    {
        $this->rearrange([$reservationId => $tableIds]);
    }

    /**
     * Leva cada reserva para as mesas pedidas, tudo ou nada. Trocar as mesas de duas reservas só funciona assim:
     * dois movimentos separados sempre esbarram um no outro. Pedir o que já é não muda nada, então duas recepções
     * fazendo a mesma troca terminam com ela feita uma vez.
     *
     * @param  array<int, list<int>>  $targets  mesas de destino por reserva
     *
     * @throws BookingException
     */
    public function rearrange(array $targets): void
    {
        ksort($targets);
        $nowSlot = SlotClock::slotAt(now()->getTimestamp());

        try {
            $this->transaction('rearrange', function () use ($targets, $nowSlot): void {
                $reservations = [];
                foreach (array_keys($targets) as $reservationId) {
                    $reservations[] = $this->lockActive($reservationId, $nowSlot);
                }

                foreach ($reservations as $reservation) {
                    $this->tableHoldService->releaseFrom($reservation->id, $nowSlot);
                    $this->leaveTables($reservation->id);
                }

                foreach ($reservations as $reservation) {
                    $tableIds = $this->usableUnit($targets[$reservation->id], $reservation->party_size);
                    if ($reservation->status === ReservationStatus::Seated) {
                        $this->takeTables($reservation->id, $tableIds);
                    } elseif ($reservation->start_slot <= $nowSlot) {
                        $this->refuseSeatedTables($tableIds);
                    }

                    $this->holdRemaining($reservation, $tableIds, $nowSlot);
                    $reservation->update(['table_label' => DiningTable::labelFor($tableIds)]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            throw BookingException::tableTaken();
        }
    }

    /**
     * Muda o número de pessoas na mesma mesa, com a permanência do tamanho novo.
     *
     * @throws BookingException
     */
    public function resize(int $reservationId, int $partySize): void
    {
        if ($partySize < 1) {
            throw BookingException::emptyParty();
        }

        $venue = Venue::query()->firstOrFail();
        $nowSlot = SlotClock::slotAt(now()->getTimestamp());

        try {
            $this->transaction('resize', function () use ($reservationId, $partySize, $venue, $nowSlot): void {
                $reservation = $this->lockActive($reservationId, $nowSlot);
                $tableIds = $reservation->status === ReservationStatus::Seated
                    ? $this->seatedTableIds($reservationId)
                    : $this->tableHoldService->tableIds($reservationId);

                $unit = array_find(DiningTable::units(false), fn (array $unit): bool => $unit['table_ids'] === $tableIds);
                if (! is_null($unit) && $partySize > $unit['max_seats']) {
                    throw BookingException::partyDoesNotFit($reservation->table_label, $unit['max_seats']);
                }

                $reservation->update(['party_size' => $partySize, 'slot_count' => $venue->staySlots($partySize)]);
                $this->tableHoldService->releaseFrom($reservationId, $nowSlot);
                $this->holdRemaining($reservation, $tableIds, $nowSlot);
            });
        } catch (UniqueConstraintViolationException) {
            throw BookingException::tableTaken();
        }
    }

    /**
     * Marca a falta de quem passou da tolerância. Reserva de apoio da fila fica de fora: dela só a fila decide.
     * Com outro grupo na mesa, quem espera é o cliente: a tolerância só corre a partir da saída desse grupo.
     */
    public function markNoShows(): int
    {
        $venue = Venue::query()->first();
        if (is_null($venue) || ! $venue->auto_no_show) {
            return 0;
        }

        $toleratedSince = now()->getTimestamp() - $venue->reservation_tolerance_minutes * 60;
        $justLeft = Reservation::query()->where('left_at', '>', $toleratedSince)->select('id');
        $busyTableIds = DiningTable::query()->whereNotNull('seated_reservation_id')->pluck('id')
            ->merge(DB::table('table_slots')->whereIn('reservation_id', $justLeft)->pluck('table_id'));

        $reservationIds = Reservation::query()
            ->where('status', ReservationStatus::Booked)
            ->where('source', '<>', 'waitlist')
            ->where('start_slot', '<=', SlotClock::slotAt($toleratedSince))
            ->whereNotExists(fn (Builder $query) => $query->from('table_slots')
                ->whereColumn('reservation_id', 'reservations.id')
                ->where('slot', DB::raw('reservations.start_slot + reservations.slot_count - 1'))
                ->whereIn('table_id', $busyTableIds))
            ->pluck('id');

        $marked = 0;
        foreach ($reservationIds as $reservationId) {
            try {
                $this->noShow($reservationId);
                $marked++;
            } catch (BookingException) {
                // Sentou, foi cancelada ou outro processo marcou antes. Falha de banco já foi para o log.
                continue;
            }
        }

        return $marked;
    }

    /**
     * Segura o quarto atual para quem está sentado e já passou do previsto. Se o quarto é de outra reserva, o grupo
     * continua na mesa pela coluna seated_reservation_id e o salão mostra o conflito.
     */
    public function extendStays(): int
    {
        $nowSlot = SlotClock::slotAt(now()->getTimestamp());
        $reservationIds = Reservation::query()
            ->where('status', ReservationStatus::Seated)
            ->whereNotExists(fn (Builder $query) => $query->from('table_slots')->whereColumn('reservation_id', 'reservations.id')->where('slot', $nowSlot))
            ->pluck('id');

        $extended = 0;
        foreach ($reservationIds as $reservationId) {
            try {
                $this->transaction('extend', function () use ($reservationId, $nowSlot): void {
                    $this->change($reservationId, [ReservationStatus::Seated], []);
                    $this->tableHoldService->hold($reservationId, $this->seatedTableIds($reservationId), $nowSlot, 1);
                });
                $extended++;
            } catch (UniqueConstraintViolationException|BookingException) {
                // O quarto já tem dono, ou o grupo saiu agora. Falha de banco já foi para o log.
                continue;
            }
        }

        return $extended;
    }

    /**
     * Chegou cedo, segura também os quartos entre agora e o início. Reserva da noite que acabou de fechar ainda senta:
     * o fim da permanência é o limite dela.
     *
     * @throws BookingException
     */
    private function seatBooked(int $reservationId, bool $isCall): void
    {
        $venue = Venue::query()->firstOrFail();
        $now = now()->getTimestamp();
        $nowSlot = SlotClock::slotAt($now);
        $today = $venue->businessDate($now);

        $this->transaction('seat', function () use ($reservationId, $isCall, $venue, $now, $nowSlot, $today): void {
            $reservation = $this->transition($reservationId, ReservationStatus::Booked, ReservationStatus::Seated, ['seated_at' => $now], $isCall);
            if ($reservation->business_date > $today) {
                throw BookingException::otherDay();
            }
            if ($reservation->start_slot + $reservation->slot_count <= $nowSlot) {
                throw BookingException::reservationOver();
            }

            $tableIds = $this->tableHoldService->tableIds($reservationId);
            $this->takeTables($reservationId, $tableIds);

            $early = $reservation->start_slot - $nowSlot;
            if ($early <= 0) {
                return;
            }

            try {
                $this->tableHoldService->hold($reservationId, $tableIds, $nowSlot, $early);
            } catch (UniqueConstraintViolationException) {
                throw BookingException::tableHeldBefore($reservation->table_label, $venue->clock()->timeLabel($reservation->start_slot));
            }
        });
    }

    /**
     * Cria a reserva que começa agora e segura a permanência inteira.
     *
     * @param  list<int>  $tableIds
     *
     * @throws BookingException
     */
    private function occupyNow(int $partySize, array $tableIds, ?string $guestName, string $source, ReservationStatus $status): Reservation
    {
        if ($partySize < 1) {
            throw BookingException::emptyParty();
        }

        $venue = Venue::query()->first() ?? throw BookingException::venueNotOpen();
        $now = now()->getTimestamp();
        $nowSlot = SlotClock::slotAt($now);
        $slotCount = $venue->staySlots($partySize);
        $tableIds = $this->usableUnit($tableIds, $partySize);
        $isSeated = $status === ReservationStatus::Seated;

        try {
            return $this->transaction('occupy', function () use ($partySize, $tableIds, $guestName, $source, $status, $isSeated, $venue, $now, $nowSlot, $slotCount): Reservation {
                $reservation = Reservation::query()->create([
                    'source' => $source,
                    'guest_name' => $guestName,
                    'party_size' => $partySize,
                    'start_slot' => $nowSlot,
                    'slot_count' => $slotCount,
                    'business_date' => $venue->businessDate($now),
                    'status' => $status,
                    'table_label' => DiningTable::labelFor($tableIds),
                    'seated_at' => $isSeated ? $now : null,
                ]);

                $isSeated ? $this->takeTables($reservation->id, $tableIds) : $this->refuseSeatedTables($tableIds);
                $this->tableHoldService->hold($reservation->id, $tableIds, $nowSlot, $slotCount);

                return $reservation;
            });
        } catch (UniqueConstraintViolationException) {
            $taken = DB::table('table_slots')
                ->whereIn('table_id', $tableIds)
                ->whereBetween('slot', [$nowSlot, $nowSlot + $slotCount - 1])
                ->orderBy('slot')
                ->first(['table_id', 'slot']);

            throw is_null($taken) || (int) $taken->slot === $nowSlot
                ? BookingException::tableTaken()
                : BookingException::tableReservedAt(DiningTable::labelFor([(int) $taken->table_id]), $venue->clock()->timeLabel((int) $taken->slot));
        }
    }

    /**
     * @param  array<string, int>  $values
     *
     * @throws BookingException
     */
    private function transition(int $reservationId, ReservationStatus $from, ReservationStatus $to, array $values, bool $isCall = false): Reservation
    {
        if (! $from->canBecome($to)) {
            throw new LogicException("Reservation cannot go from {$from->value} to {$to->value}.");
        }

        return $this->change($reservationId, [$from], [...$values, 'status' => $to], $isCall);
    }

    /**
     * Prende a reserva ativa que vai mudar de mesa ou de tamanho.
     *
     * @throws BookingException
     */
    private function lockActive(int $reservationId, int $nowSlot): Reservation
    {
        $reservation = $this->change($reservationId, [ReservationStatus::Booked, ReservationStatus::Seated], []);
        if ($reservation->status === ReservationStatus::Booked && $reservation->start_slot + $reservation->slot_count <= $nowSlot) {
            throw BookingException::reservationOver();
        }

        return $reservation;
    }

    /**
     * Primeiro comando de toda operação sobre reserva existente: prende a linha e só segue quem a achou no
     * estado esperado. A revision muda sempre porque o MySQL conta zero linhas quando nenhum valor muda. A leitura
     * vem depois da trava, senão o MySQL devolveria a fotografia de antes dela.
     *
     * @param  list<ReservationStatus>  $expected
     * @param  array<string, int|ReservationStatus>  $values
     *
     * @throws BookingException
     */
    private function change(int $reservationId, array $expected, array $values, bool $isCall = false): Reservation
    {
        $changed = Reservation::query()
            ->whereKey($reservationId)
            ->whereIn('status', $expected)
            ->where(fn (Builder $query) => $isCall
                ? $query->where('source', 'waitlist')
                : $query->where('source', '<>', 'waitlist')->orWhere('status', ReservationStatus::Seated->value))
            ->update([...$values, 'revision' => DB::raw('revision + 1')]);

        $reservation = Reservation::query()->find($reservationId);
        if ($changed === 0 || is_null($reservation)) {
            $isWaitingCall = $reservation?->source === 'waitlist' && $reservation->status === ReservationStatus::Booked;

            throw $isWaitingCall && ! $isCall ? BookingException::calledFromWaitlist() : BookingException::reservationChanged();
        }

        return $reservation;
    }

    /**
     * @param  list<int>  $tableIds
     *
     * @throws BookingException
     */
    private function takeTables(int $reservationId, array $tableIds): void
    {
        foreach ($tableIds as $tableId) {
            $taken = DiningTable::query()
                ->whereKey($tableId)
                ->whereNull('seated_reservation_id')
                ->update(['seated_reservation_id' => $reservationId]);

            if ($taken === 0) {
                throw BookingException::tableStillSeated(DiningTable::labelFor([$tableId]));
            }
        }
    }

    private function leaveTables(int $reservationId): void
    {
        DiningTable::query()->where('seated_reservation_id', $reservationId)->update(['seated_reservation_id' => null]);
    }

    /**
     * Só confere: quem ainda não sentou não toma a coluna. Sentar no mesmo instante esbarra no quarto atual.
     *
     * @param  list<int>  $tableIds
     *
     * @throws BookingException
     */
    private function refuseSeatedTables(array $tableIds): void
    {
        $seated = DiningTable::query()->whereKey($tableIds)->whereNotNull('seated_reservation_id')->orderBy('id')->first();
        if (! is_null($seated)) {
            throw BookingException::tableStillSeated($seated->label);
        }
    }

    /**
     * @return list<int>
     */
    private function seatedTableIds(int $reservationId): array
    {
        $tableIds = [];
        foreach (DiningTable::query()->where('seated_reservation_id', $reservationId)->orderBy('id')->get(['id']) as $table) {
            $tableIds[] = $table->id;
        }

        return $tableIds;
    }

    /**
     * Do quarto atual, ou do início se ainda não chegou, até o fim previsto. Quem está sentado e já passou do
     * previsto segura pelo menos o quarto atual.
     *
     * @param  list<int>  $tableIds
     *
     * @throws UniqueConstraintViolationException
     */
    private function holdRemaining(Reservation $reservation, array $tableIds, int $nowSlot): void
    {
        $from = $reservation->status === ReservationStatus::Seated ? $nowSlot : max($nowSlot, $reservation->start_slot);
        $until = max($nowSlot + 1, $reservation->start_slot + $reservation->slot_count);
        $this->tableHoldService->hold($reservation->id, $tableIds, $from, $until - $from);
    }

    /**
     * Mesa ou junção escolhida por uma pessoa: tem de estar em uso e caber o grupo. O mínimo de lugares só orienta a
     * escolha automática.
     *
     * @param  list<int>  $tableIds
     * @return list<int>
     *
     * @throws BookingException
     */
    private function usableUnit(array $tableIds, int $partySize): array
    {
        sort($tableIds);
        $unit = array_find(DiningTable::units(), fn (array $unit): bool => $unit['table_ids'] === $tableIds);
        if (is_null($unit)) {
            throw BookingException::unitUnavailable();
        }
        if ($partySize > $unit['max_seats']) {
            throw BookingException::partyDoesNotFit(DiningTable::labelFor($tableIds), $unit['max_seats']);
        }

        return $tableIds;
    }

    /**
     * Dentro da trava da casa: o bloqueio pode ter sido criado depois de a tela carregar os horários.
     *
     * @throws BookingException
     */
    private function refuseBlocked(string $businessDate, int $periodId): void
    {
        if (Availability::isBlocked(VenueClosure::forDomain($businessDate), $businessDate, $periodId)) {
            throw BookingException::startNotOffered();
        }
    }

    /**
     * Conta só o que foi reservado pelo link e ainda não acabou.
     *
     * @throws BookingException
     */
    private function refuseContactOverLimit(?string $contactHash, int $maximum): void
    {
        if (is_null($contactHash)) {
            return;
        }

        $active = Reservation::query()
            ->where('contact_hash', $contactHash)
            ->where('source', 'public')
            ->whereIn('status', [ReservationStatus::Booked, ReservationStatus::Seated])
            ->whereRaw('start_slot + slot_count > ?', [SlotClock::slotAt(now()->getTimestamp())])
            ->count();

        if ($active >= $maximum) {
            throw BookingException::contactLimit($maximum);
        }
    }

    private function availability(Venue $venue, string $businessDate, int $slotCount, bool $byStaff): Availability
    {
        $clock = $venue->clock();
        $periods = ServicePeriod::forDomain();

        $edges = [];
        foreach ($periods as $period) {
            $window = $clock->window($period, $businessDate);
            if (! is_null($window)) {
                array_push($edges, $window['opens'], $window['closes']);
            }
        }

        $busy = empty($edges) ? [] : $this->tableHoldService->busy(SlotClock::slotAt(min($edges)), SlotClock::slotAt(max($edges)) + $slotCount);

        return new Availability(
            $clock,
            $periods,
            DiningTable::units(),
            $busy,
            $venue->offer_interval_minutes,
            $byStaff ? 0 : $venue->min_notice_minutes,
            $venue->horizon_days,
            VenueClosure::forDomain($businessDate),
        );
    }

    private function findByIdempotencyKey(?string $key): ?Reservation
    {
        return is_null($key) ? null : Reservation::query()->where('idempotency_key', $key)->first();
    }
}
