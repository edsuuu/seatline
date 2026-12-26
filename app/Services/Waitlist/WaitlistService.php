<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Domain\NoticeKind;
use App\Domain\SeatingPlan;
use App\Domain\SlotClock;
use App\Domain\WaitlistStatus;
use App\Exceptions\BookingException;
use App\Models\DiningTable;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Booking\ReservationService;
use App\Services\Notices\NoticeService;
use App\Services\WritesInTransaction;
use LogicException;

/**
 * Fila da porta. Ordem das travas: linha da fila, reserva de apoio, mesas, quartos. Toda saída de "called" que não
 * seja sentar solta a reserva de apoio na mesma transação.
 *
 * @phpstan-import-type FreeUnit from ReservationService
 *
 * @phpstan-type Place array{entry: WaitlistEntry, position: int, units: list<FreeUnit>, suggestion: FreeUnit|null}
 */
final readonly class WaitlistService
{
    use WritesInTransaction;

    public function __construct(
        private ReservationService $reservationService,
        private WaitQuoteService $waitQuoteService,
        private NoticeService $noticeService,
    ) {}

    /**
     * @throws BookingException
     */
    public function join(JoinData $data): WaitlistEntry
    {
        if ($data->partySize < 1) {
            throw BookingException::emptyParty();
        }

        $venue = Venue::query()->first() ?? throw BookingException::venueNotOpen();
        if (empty(SeatingPlan::candidates(DiningTable::units(), $data->partySize))) {
            throw BookingException::noUnitForParty($data->partySize);
        }

        $quote = $this->waitQuoteService->quote($data->partySize);
        $now = now()->getTimestamp();

        return $this->transaction('join', function () use ($data, $venue, $quote, $now): WaitlistEntry {
            $entry = WaitlistEntry::query()->create([
                ...WaitlistEntry::newToken(),
                'source' => $data->source,
                'guest_name' => $data->guestName,
                'guest_email' => $data->guestEmail,
                'guest_phone' => $data->guestPhone,
                'party_size' => $data->partySize,
                'business_date' => $venue->businessDate($now),
                'status' => WaitlistStatus::Waiting,
                'joined_at' => $now,
                'quoted_low_minutes' => $quote['low'] ?? null,
                'quoted_high_minutes' => $quote['high'] ?? null,
                'quote_is_initial' => $quote['is_initial'] ?? false,
            ]);
            $this->noticeService->recordForWaitlist(NoticeKind::WaitlistJoined, $entry);

            return $entry;
        });
    }

    /**
     * Quem entrou antes e ainda espera ou foi chamado, mais um. Conta por id, então nunca aumenta. Nulo para quem já
     * saiu da fila.
     */
    public function position(WaitlistEntry $entry): ?int
    {
        if (! in_array($entry->status, [WaitlistStatus::Waiting, WaitlistStatus::Called], true)) {
            return null;
        }

        return 1 + WaitlistEntry::query()
            ->where('business_date', $entry->business_date)
            ->whereIn('status', [WaitlistStatus::Waiting, WaitlistStatus::Called])
            ->where('id', '<', $entry->id)
            ->count();
    }

    /**
     * A fila de agora, na ordem de entrada. Cada um que espera traz as mesas livres pela permanência do tamanho dele e,
     * como sugestão, a menor que ninguém na frente já levou. Sugerir não segura mesa: quem chama é a recepção.
     *
     * @return list<Place>
     */
    public function queue(): array
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            return [];
        }

        $now = now()->getTimestamp();
        $nowSlot = SlotClock::slotAt($now);
        $entries = WaitlistEntry::query()
            ->where('business_date', $venue->businessDate($now))
            ->whereIn('status', [WaitlistStatus::Waiting, WaitlistStatus::Called])
            ->orderBy('id')
            ->get();

        $unitsBySize = [];
        $suggestedIds = [];
        $places = [];
        foreach ($entries as $index => $entry) {
            $isWaiting = $entry->status === WaitlistStatus::Waiting;
            $size = $entry->party_size;
            $units = $isWaiting ? $unitsBySize[$size] ??= $this->reservationService->freeUnits($nowSlot, $nowSlot + $venue->staySlots($size), $size) : [];
            $suggestion = array_find($units, fn (array $unit): bool => $unit['min_seats'] <= $size && empty(array_intersect($unit['table_ids'], $suggestedIds)));
            $suggestedIds = [...$suggestedIds, ...$suggestion['table_ids'] ?? []];
            $places[] = ['entry' => $entry, 'position' => $index + 1, 'units' => $units, 'suggestion' => $suggestion];
        }

        return $places;
    }

    /**
     * @param  list<int>  $tableIds
     *
     * @throws BookingException
     */
    public function call(int $entryId, array $tableIds): void
    {
        $venue = Venue::query()->firstOrFail();
        $now = now()->getTimestamp();

        $this->transaction('call', function () use ($entryId, $tableIds, $venue, $now): void {
            $entry = $this->transition($entryId, [WaitlistStatus::Waiting], WaitlistStatus::Called, [
                'called_at' => $now,
                'call_expires_at' => $now + $venue->call_tolerance_minutes * 60,
            ]);
            $reservation = $this->reservationService->holdForCall($entry->party_size, $tableIds, $entry->guest_name);
            $entry->update(['reservation_id' => $reservation->id]);
            $this->noticeService->recordForWaitlist(NoticeKind::WaitlistCalled, $entry);
        });
    }

    /**
     * @throws BookingException
     */
    public function undoCall(int $entryId): void
    {
        $this->transaction('undo_call', function () use ($entryId): void {
            $entry = $this->transition($entryId, [WaitlistStatus::Called], WaitlistStatus::Waiting, []);
            $this->reservationService->dropCall((int) $entry->reservation_id);
            $entry->update(['called_at' => null, 'call_expires_at' => null, 'reservation_id' => null]);
        });
    }

    /**
     * Quem foi chamado senta na mesa da chamada. Quem ainda espera senta direto na mesa escolhida pela recepção.
     *
     * @param  list<int>  $tableIds
     *
     * @throws BookingException
     */
    public function seat(int $entryId, array $tableIds = []): void
    {
        $this->transaction('seat_entry', function () use ($entryId, $tableIds): void {
            $entry = $this->transition($entryId, [WaitlistStatus::Waiting, WaitlistStatus::Called], WaitlistStatus::Seated, ['seated_at' => now()->getTimestamp()]);
            if (! is_null($entry->reservation_id)) {
                $this->reservationService->seatCalled($entry->reservation_id);

                return;
            }

            $reservation = $this->reservationService->walkIn($entry->party_size, $tableIds, $entry->guest_name, 'waitlist');
            $entry->update(['reservation_id' => $reservation->id]);
        });
    }

    /**
     * O cliente desistiu pelo link.
     *
     * @throws BookingException
     */
    public function leave(int $entryId): void
    {
        $this->close($entryId, [WaitlistStatus::Waiting, WaitlistStatus::Called], WaitlistStatus::Left);
    }

    /**
     * A recepção tirou da fila.
     *
     * @throws BookingException
     */
    public function remove(int $entryId): void
    {
        $this->close($entryId, [WaitlistStatus::Waiting, WaitlistStatus::Called], WaitlistStatus::Removed);
    }

    /**
     * Vence as chamadas cuja tolerância acabou. O sistema não chama o próximo: quem chama é a recepção.
     */
    public function expireCalls(): int
    {
        $entryIds = WaitlistEntry::query()
            ->where('status', WaitlistStatus::Called)
            ->where('call_expires_at', '<=', now()->getTimestamp())
            ->pluck('id');

        $expired = 0;
        foreach ($entryIds as $entryId) {
            try {
                $this->close($entryId, [WaitlistStatus::Called], WaitlistStatus::NoShow);
                $expired++;
            } catch (BookingException) {
                // Sentou, saiu ou outro processo venceu antes. Falha de banco já foi para o log.
                continue;
            }
        }

        return $expired;
    }

    /**
     * @param  list<WaitlistStatus>  $from
     *
     * @throws BookingException
     */
    private function close(int $entryId, array $from, WaitlistStatus $to): void
    {
        $this->transaction('close_entry', function () use ($entryId, $from, $to): void {
            $now = now()->getTimestamp();
            $entry = $this->transition($entryId, $from, $to, ['closed_at' => $now], $to === WaitlistStatus::NoShow ? $now : null);
            // Só quem foi chamado tem reserva: desfazer a chamada limpa a coluna.
            if (! is_null($entry->reservation_id)) {
                $this->reservationService->dropCall($entry->reservation_id);
            }
        });
    }

    /**
     * Primeiro comando de toda operação: prende a linha e só segue quem a achou no estado esperado. $expiredBy confere
     * de novo a tolerância, porque a chamada pode ter sido desfeita e refeita entre a leitura e a escrita.
     *
     * @param  list<WaitlistStatus>  $from
     * @param  array<string, int>  $values
     *
     * @throws BookingException
     */
    private function transition(int $entryId, array $from, WaitlistStatus $to, array $values, ?int $expiredBy = null): WaitlistEntry
    {
        foreach ($from as $status) {
            if (! $status->canBecome($to)) {
                throw new LogicException("Waitlist entry cannot go from {$status->value} to {$to->value}.");
            }
        }

        $changed = WaitlistEntry::query()
            ->whereKey($entryId)
            ->whereIn('status', $from)
            ->when(! is_null($expiredBy), fn ($query) => $query->where('call_expires_at', '<=', $expiredBy))
            ->update([...$values, 'status' => $to]);

        if ($changed === 0) {
            throw BookingException::entryChanged();
        }

        return WaitlistEntry::query()->findOrFail($entryId);
    }
}
