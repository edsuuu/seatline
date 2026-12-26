<?php

declare(strict_types=1);

namespace App\Services\Shift;

use App\Domain\ReservationStatus;
use App\Domain\SeatingPlan;
use App\Domain\SlotClock;
use App\Domain\WaitlistStatus;
use App\Models\DiningTable;
use App\Models\Notice;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\WaitQuoteService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dados prontos do turno, sem texto de tela nem cor: quem desenha decide como mostrar cada estado.
 *
 * Estados da mesa: out_of_use, free, reserved, late, called, seated e overdue (o grupo passou do previsto).
 * Grupos da reserva: arriving, late, called, seated, completed, cancelled e no_show.
 *
 * @phpstan-type Row array{id: int, group: string, source: string, guest_name: string|null, party_size: int, table_ids: list<int>, table_label: string, start_slot: int, end_slot: int, time_label: string, seated_minutes: int|null, call_expires_at: int|null, past_no_shows: int, notes: string|null}
 * @phpstan-type TableState array{id: int, label: string, min_seats: int, max_seats: int, shape: string, x: int, y: int, width: int, height: int, rotation: int, state: string, reservation_id: int|null, next_reservation_id: int|null, holds: list<array{from: int, until: int, reservation_id: int, is_ahead: bool}>}
 * @phpstan-type Conflict array{seated_reservation_id: int, reservation_id: int, free_units: list<array{table_ids: list<int>, label: string}>}
 */
final readonly class ShiftBoardService
{
    /** Com quantos quartos de antecedência o salão avisa que o grupo sentado vai esbarrar na próxima reserva. */
    private const int CONFLICT_SLOTS = 2;

    private const int DAY_SLOTS = 96;

    private const int CLOCK_STOPPED_AFTER_SECONDS = 180;

    private const int REPORT_DAYS = 30;

    public function __construct(private WaitQuoteService $waitQuoteService) {}

    /**
     * O salão agora ou, com $slot, em outro quarto do turno. Fora de agora as mesas só têm três estados: tomada por
     * uma reserva naquele quarto (seated), livre até uma reserva seguinte (reserved) ou livre.
     *
     * Quem está na mesa ou tem o quarto de agora entra mesmo sendo de outro dia de serviço: o dia vira no fechamento, e
     * o último grupo costuma sair depois dele.
     *
     * @return array{business_date: string, slot: int, slot_label: string, is_live: bool, is_clock_stopped: bool, last_tick_at: int|null, tables: list<TableState>, reservations: list<Row>, conflicts: list<Conflict>, night: array{opens: int, closes: int}|null}|null
     */
    public function board(?int $slot = null): ?array
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            return null;
        }

        $now = now()->getTimestamp();
        $nowSlot = SlotClock::slotAt($now);
        $slot ??= $nowSlot;
        $isLive = $slot === $nowSlot;
        $businessDate = $venue->businessDate($now);

        $tables = DiningTable::query()->orderBy('id')->get();
        $holders = $this->holders($nowSlot);
        $presentIds = [...$tables->whereNotNull('seated_reservation_id')->map(fn (DiningTable $table): int => (int) $table->seated_reservation_id), ...array_column($holders, $nowSlot)];
        $rows = $this->rows($venue, $businessDate, $now, $tables, $holders, $presentIds);

        $states = [];
        foreach ($tables as $table) {
            $ahead = array_filter(
                $holders[$table->id] ?? [],
                fn (int $reservationId, int $held): bool => $held > $slot && in_array($rows[$reservationId]['group'] ?? '', ['arriving', 'late'], true),
                ARRAY_FILTER_USE_BOTH,
            );
            ksort($ahead);
            $holder = $rows[$isLive ? $table->seated_reservation_id ?? $holders[$table->id][$slot] ?? 0 : $holders[$table->id][$slot] ?? 0] ?? null;
            $next = array_find($ahead, fn (int $reservationId): bool => $reservationId !== ($holder['id'] ?? null));

            $states[] = [
                'id' => $table->id,
                'label' => $table->label,
                'min_seats' => $table->min_seats,
                'max_seats' => $table->max_seats,
                'shape' => $table->shape,
                'x' => $table->x,
                'y' => $table->y,
                'width' => $table->width,
                'height' => $table->height,
                'rotation' => $table->rotation,
                'state' => $this->tableState($table, $holder, ! is_null($next), $isLive, $nowSlot),
                'reservation_id' => $holder['id'] ?? null,
                'next_reservation_id' => $next,
                'holds' => $this->holds($holders[$table->id] ?? [], $rows),
            ];
        }

        return [
            'business_date' => $businessDate,
            'slot' => $slot,
            'slot_label' => $venue->clock()->timeLabel($slot),
            'is_live' => $isLive,
            'is_clock_stopped' => $now - (int) $venue->last_tick_at > self::CLOCK_STOPPED_AFTER_SECONDS,
            'last_tick_at' => $venue->last_tick_at,
            'tables' => $states,
            'reservations' => array_values($rows),
            'conflicts' => $this->conflicts($rows, $tables, $holders, $nowSlot),
            'night' => $this->night($venue, $businessDate, $now),
        ];
    }

    /**
     * Reservas de um dia de serviço qualquer, na ordem de chegada.
     *
     * @return list<Row>
     */
    public function reservations(string $businessDate): array
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            return [];
        }

        $now = now()->getTimestamp();
        $tables = DiningTable::query()->orderBy('id')->get();

        return array_values($this->rows($venue, $businessDate, $now, $tables, $this->holders(SlotClock::slotAt($now))));
    }

    /**
     * Faltas, acerto da espera e avisos: da noite e dos últimos 30 dias de serviço.
     *
     * @return array{tonight: array<string, int>, last_days: array<string, int>, notices: list<array{id: int, kind: string, status: string, attempts: int, last_error: string|null, sent_at: int|null}>, notices_by_status: array<string, int>}|null
     */
    public function report(): ?array
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            return null;
        }

        $clock = $venue->clock();
        $today = $venue->businessDate(now()->getTimestamp());
        $firstDay = $clock->dateAfter($today, 1 - self::REPORT_DAYS);

        // next_attempt_at nasce com o aviso e só anda minutos, então serve de data dele.
        $notices = [];
        foreach (Notice::query()->where('next_attempt_at', '>=', $clock->startOfDay($today))->orderByDesc('id')->get() as $notice) {
            $notices[] = [
                'id' => $notice->id,
                'kind' => $notice->kind->value,
                'status' => $notice->status,
                'attempts' => $notice->attempts,
                'last_error' => $notice->last_error,
                'sent_at' => $notice->sent_at,
            ];
        }

        $byStatus = [];
        $counts = DB::table('notices')->where('next_attempt_at', '>=', $clock->startOfDay($firstDay))->groupBy('status')->select('status', DB::raw('count(*) as total'))->get();
        foreach ($counts as $count) {
            $byStatus[(string) $count->status] = (int) $count->total;
        }

        return [
            'tonight' => $this->totals($today, $today),
            'last_days' => $this->totals($firstDay, $today),
            'notices' => $notices,
            'notices_by_status' => $byStatus,
        ];
    }

    /**
     * @param  Row|null  $holder
     */
    private function tableState(DiningTable $table, ?array $holder, bool $hasNext, bool $isLive, int $nowSlot): string
    {
        if (! $table->is_active && is_null($holder)) {
            return 'out_of_use';
        }
        if (is_null($holder)) {
            return $hasNext ? 'reserved' : 'free';
        }
        if (! $isLive) {
            return 'seated';
        }

        return match ($holder['group']) {
            'seated' => $holder['end_slot'] <= $nowSlot ? 'overdue' : 'seated',
            'late', 'called' => $holder['group'],
            'arriving' => 'reserved',
            // O quarto em que o grupo saiu ou que acabou de ser solto.
            default => $hasNext ? 'reserved' : 'free',
        };
    }

    /**
     * O turno aberto agora; senão, o próximo do dia; senão, o último que houve. Nulo quando a casa não abre.
     *
     * @return array{opens: int, closes: int}|null
     */
    private function night(Venue $venue, string $businessDate, int $now): ?array
    {
        $windows = array_filter(array_map(fn (array $period): ?array => $venue->clock()->window($period, $businessDate), ServicePeriod::forDomain()));
        usort($windows, fn (array $first, array $second): int => $first['opens'] <=> $second['opens']);

        return array_find($windows, fn (array $window): bool => $now < $window['closes']) ?? array_last($windows);
    }

    /**
     * Os quartos de uma mesa em intervalos, para a tela desenhar qualquer hora da noite sem perguntar de novo.
     *
     * @param  array<int, int>  $slots
     * @param  array<int, Row>  $rows
     * @return list<array{from: int, until: int, reservation_id: int, is_ahead: bool}>
     */
    private function holds(array $slots, array $rows): array
    {
        ksort($slots);
        $holds = [];
        foreach ($slots as $slot => $reservationId) {
            if (! isset($rows[$reservationId])) {
                continue;
            }

            $last = array_key_last($holds);
            if (! is_null($last) && $holds[$last]['reservation_id'] === $reservationId && $holds[$last]['until'] === $slot) {
                $holds[$last]['until']++;

                continue;
            }

            $holds[] = [
                'from' => $slot,
                'until' => $slot + 1,
                'reservation_id' => $reservationId,
                'is_ahead' => in_array($rows[$reservationId]['group'], ['arriving', 'late'], true),
            ];
        }

        return $holds;
    }

    /**
     * Quem tem cada quarto, um dia para cada lado de agora: [mesa][quarto] => reserva.
     *
     * @return array<int, array<int, int>>
     */
    private function holders(int $nowSlot): array
    {
        $holders = [];
        $rows = DB::table('table_slots')->whereBetween('slot', [$nowSlot - self::DAY_SLOTS, $nowSlot + self::DAY_SLOTS])->get(['table_id', 'slot', 'reservation_id']);
        foreach ($rows as $row) {
            $holders[(int) $row->table_id][(int) $row->slot] = (int) $row->reservation_id;
        }

        return $holders;
    }

    /**
     * @param  Collection<int, DiningTable>  $tables
     * @param  array<int, array<int, int>>  $holders
     * @param  list<int>  $presentIds  reservas que entram seja qual for o dia delas
     * @return array<int, Row>
     */
    private function rows(Venue $venue, string $businessDate, int $now, Collection $tables, array $holders, array $presentIds = []): array
    {
        $reservations = Reservation::query()
            ->where(fn ($query) => $query->where('business_date', $businessDate)->orWhereKey($presentIds))
            ->whereNot(fn ($query) => $query->where('source', 'waitlist')->where('status', ReservationStatus::Cancelled))
            ->orderBy('start_slot')
            ->orderBy('id')
            ->get();
        $calls = WaitlistEntry::query()->where('status', WaitlistStatus::Called)->pluck('call_expires_at', 'reservation_id');

        $noShows = Reservation::query()
            ->whereIn('contact_hash', $reservations->pluck('contact_hash')->filter()->unique()->values())
            ->where('status', ReservationStatus::NoShow)
            ->groupBy('contact_hash')
            ->select('contact_hash', DB::raw('count(*) as total'))
            ->toBase()
            ->pluck('total', 'contact_hash');

        // Mesas de cada reserva: as do último quarto dela ou, sentada, as que ela tomou.
        $lastSlots = [];
        $tableIds = [];
        foreach ($holders as $tableId => $slots) {
            foreach ($slots as $slot => $reservationId) {
                if ($slot > ($lastSlots[$reservationId] ?? 0)) {
                    $lastSlots[$reservationId] = $slot;
                    $tableIds[$reservationId] = [];
                }
                if ($slot === $lastSlots[$reservationId]) {
                    $tableIds[$reservationId][] = $tableId;
                }
            }
        }
        $seatedTableIds = [];
        foreach ($tables as $table) {
            if (! is_null($table->seated_reservation_id)) {
                $seatedTableIds[$table->seated_reservation_id][] = $table->id;
            }
        }

        $clock = $venue->clock();
        $rows = [];
        foreach ($reservations as $reservation) {
            $ownTableIds = $seatedTableIds[$reservation->id] ?? $tableIds[$reservation->id] ?? [];
            sort($ownTableIds);
            $isCompleted = $reservation->status === ReservationStatus::Completed;
            $rows[$reservation->id] = [
                'id' => $reservation->id,
                'group' => match (true) {
                    $reservation->status !== ReservationStatus::Booked => $reservation->status->value,
                    $reservation->source === 'waitlist' => 'called',
                    $now > $reservation->start_slot * SlotClock::SLOT_SECONDS => 'late',
                    default => 'arriving',
                },
                'source' => $reservation->source,
                'guest_name' => $reservation->guest_name,
                'party_size' => $reservation->party_size,
                'table_ids' => $ownTableIds,
                'table_label' => $reservation->table_label,
                'start_slot' => $reservation->start_slot,
                'end_slot' => $isCompleted ? SlotClock::slotAt((int) $reservation->left_at) + 1 : $reservation->start_slot + $reservation->slot_count,
                'time_label' => $clock->timeLabel($reservation->start_slot),
                'seated_minutes' => $reservation->status === ReservationStatus::Seated ? intdiv($now - (int) $reservation->seated_at, 60) : null,
                'call_expires_at' => $calls[$reservation->id] ?? null,
                'past_no_shows' => (int) ($noShows[$reservation->contact_hash] ?? 0),
                'notes' => $reservation->notes,
            ];
        }

        return $rows;
    }

    /**
     * Grupo que passou do previsto numa mesa com reserva a chegar, e para onde a reserva pode ir.
     *
     * @param  array<int, Row>  $rows
     * @param  Collection<int, DiningTable>  $tables
     * @param  array<int, array<int, int>>  $holders
     * @return list<Conflict>
     */
    private function conflicts(array $rows, Collection $tables, array $holders, int $nowSlot): array
    {
        $labels = $tables->pluck('label', 'id');
        $seatedIds = $tables->whereNotNull('seated_reservation_id')->modelKeys();
        $conflicts = [];

        foreach ($rows as $seated) {
            if ($seated['group'] !== 'seated' || $seated['end_slot'] > $nowSlot) {
                continue;
            }

            foreach ($rows as $coming) {
                $isNear = in_array($coming['group'], ['arriving', 'late'], true) && $coming['start_slot'] <= $nowSlot + self::CONFLICT_SLOTS;
                if (! $isNear || empty(array_intersect($seated['table_ids'], $coming['table_ids']))) {
                    continue;
                }

                $freeUnits = [];
                foreach (SeatingPlan::candidates(DiningTable::units(), $coming['party_size']) as $tableIds) {
                    $isFree = empty(array_intersect($tableIds, $seatedIds));
                    foreach ($tableIds as $tableId) {
                        for ($slot = max($nowSlot, $coming['start_slot']); $isFree && $slot < $coming['end_slot']; $slot++) {
                            $isFree = ($holders[$tableId][$slot] ?? $coming['id']) === $coming['id'];
                        }
                    }

                    if ($isFree) {
                        $freeUnits[] = ['table_ids' => $tableIds, 'label' => implode('+', array_map(fn (int $tableId): string => (string) $labels[$tableId], $tableIds))];
                    }
                }

                $conflicts[] = ['seated_reservation_id' => $seated['id'], 'reservation_id' => $coming['id'], 'free_units' => $freeUnits];
            }
        }

        return $conflicts;
    }

    /**
     * @return array<string, int>
     */
    private function totals(string $fromDate, string $toDate): array
    {
        $reservations = Reservation::query()->whereBetween('business_date', [$fromDate, $toDate])->whereIn('source', ['public', 'staff']);
        $calls = WaitlistEntry::query()->whereBetween('business_date', [$fromDate, $toDate])->whereNotNull('called_at');
        $accuracy = $this->waitQuoteService->accuracy($fromDate, $toDate);

        return [
            'reservations' => (clone $reservations)->count(),
            'no_shows' => $reservations->where('status', ReservationStatus::NoShow)->count(),
            'calls' => (clone $calls)->count(),
            'call_no_shows' => $calls->where('status', WaitlistStatus::NoShow)->count(),
            'quoted_waits' => $accuracy['cases'],
            'quoted_waits_inside' => $accuracy['hits'],
        ];
    }
}
