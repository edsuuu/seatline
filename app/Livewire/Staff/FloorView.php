<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Domain\FloorPlan;
use App\Domain\SlotClock;
use App\Domain\WaitlistStatus;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Booking\ReservationService;
use App\Services\Shift\ShiftBoardService;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * O salão agora. A tela recebe os quartos de cada mesa e desenha sozinha as outras horas do relógio da noite
 * (resources/js/night-clock.js); toda ação vale para agora, seja qual for a hora mostrada.
 *
 * @phpstan-import-type Row from ShiftBoardService
 * @phpstan-import-type TableState from ShiftBoardService
 * @phpstan-import-type Conflict from ShiftBoardService
 */
final class FloorView extends Component
{
    use HandlesQueue;

    private const int CLOCK_STEP_MINUTES = 10;

    #[Url(as: 'mesa')]
    public ?int $tableId = null;

    public ?int $reservationId = null;

    public bool $isDoorOpen = false;

    public string $moveTo = '';

    public int|string $newPartySize = '';

    public int|string $walkInSize = 2;

    public string $walkInName = '';

    public function select(int $tableId): void
    {
        $this->close();
        $this->tableId = $tableId;
    }

    public function close(): void
    {
        $this->reset('tableId', 'reservationId', 'moveTo', 'newPartySize', 'walkInSize', 'walkInName', 'notice', 'problem');
    }

    // A coluna da porta é outro componente: quando ela muda a fila, a planta se redesenha na hora.
    #[On('queue-changed')]
    public function refreshFloor(): void {}

    public function toggleDoor(): void
    {
        $this->isDoorOpen = ! $this->isDoorOpen;
    }

    public function open(int $reservationId): void
    {
        $this->reset('moveTo', 'newPartySize');
        $this->reservationId = $reservationId;
    }

    public function seat(int $reservationId, ReservationService $reservationService): void
    {
        $this->perform(fn () => $reservationService->seat($reservationId), 'Grupo na mesa.');
    }

    public function release(int $reservationId, ReservationService $reservationService): void
    {
        if ($this->perform(fn () => $reservationService->release($reservationId), 'Mesa liberada.')) {
            $this->reset('reservationId');
        }
    }

    public function cancel(int $reservationId, ReservationService $reservationService): void
    {
        if ($this->perform(fn () => $reservationService->cancel($reservationId), 'Reserva cancelada.')) {
            $this->reset('reservationId');
        }
    }

    public function noShow(int $reservationId, ReservationService $reservationService): void
    {
        if ($this->perform(fn () => $reservationService->noShow($reservationId), 'Falta marcada. A mesa voltou.')) {
            $this->reset('reservationId');
        }
    }

    public function move(int $reservationId, ReservationService $reservationService, ?string $tableIds = null): void
    {
        $targets = $this->tableIdsFrom($tableIds ?? $this->moveTo);
        if (empty($targets)) {
            $this->reset('notice');
            $this->problem = 'Escolha para onde mover.';

            return;
        }

        if ($this->perform(fn () => $reservationService->move($reservationId, $targets), 'Reserva movida para a mesa '.DiningTable::labelFor($targets).'.')) {
            $this->reset('moveTo');
            $this->tableId = $targets[0];
            $this->reservationId = $reservationId;
        }
    }

    public function resize(int $reservationId, ReservationService $reservationService): void
    {
        if ($this->perform(fn () => $reservationService->resize($reservationId, (int) $this->newPartySize), 'Número de pessoas mudado.')) {
            $this->reset('newPartySize');
        }
    }

    public function seatWalkIn(ReservationService $reservationService): void
    {
        $name = mb_substr(mb_trim($this->walkInName), 0, 120);
        $isSeated = $this->perform(
            fn () => $reservationService->walkIn((int) $this->walkInSize, [(int) $this->tableId], $name === '' ? null : $name),
            'Grupo na mesa.',
        );
        if ($isSeated) {
            $this->reset('walkInSize', 'walkInName', 'reservationId');
        }
    }

    /**
     * @param  TableState  $table
     * @param  array<int, Row>  $rows
     * @return array<string, mixed>
     */
    private function tableView(array $table, array $rows, bool $isTroubled): array
    {
        $holder = $rows[$table['reservation_id'] ?? 0] ?? null;
        $next = $rows[$table['next_reservation_id'] ?? 0] ?? null;
        $shown = match ($table['state']) {
            'seated', 'overdue', 'late', 'called' => $holder,
            'reserved' => ($holder['group'] ?? null) === 'arriving' ? $holder : $next,
            default => null,
        };
        $time = $this->shortTime($shown['time_label'] ?? '');
        $overdueMinutes = is_null($shown) ? 0 : intdiv(now()->getTimestamp() - $shown['end_slot'] * SlotClock::SLOT_SECONDS, 60);
        $callMinutes = max(0, (int) ceil((($shown['call_expires_at'] ?? 0) - now()->getTimestamp()) / 60));
        $seated = $this->duration((int) ($shown['seated_minutes'] ?? 0));

        [$sign, $words] = match ($table['state']) {
            'reserved' => [$time, "{$time}, reservada"],
            'late' => [$time, "{$time}, reserva atrasada"],
            'called' => ["{$callMinutes} min", "{$callMinutes} min para chegar, chamada"],
            'seated' => [$seated, "{$seated} ocupada"],
            'overdue' => ["+{$overdueMinutes} min", "+{$overdueMinutes} min do previsto, virando"],
            'out_of_use' => ['fora', 'fora de uso'],
            default => ['livre', 'livre'],
        };

        $seats = "até {$table['max_seats']} lugares";
        $holds = [];
        foreach ($table['holds'] as $hold) {
            $row = $rows[$hold['reservation_id']];
            $holds[] = [$hold['from'], $hold['until'], $hold['reservation_id'], $hold['is_ahead'], $this->shortTime($row['time_label'])];
        }

        return [
            ...$table,
            'chairs' => FloorPlan::chairs($table['shape'], $table['width'], $table['height'], $table['max_seats']),
            'sign' => $sign,
            'words' => "{$words}, {$seats}",
            'seats' => $seats,
            'name' => "Mesa {$table['label']}",
            'holdsJson' => json_encode($holds, JSON_THROW_ON_ERROR),
            'shownReservationId' => $shown['id'] ?? null,
            'isSelected' => $table['id'] === $this->tableId,
            'isTroubled' => $isTroubled,
            'isOutOfUse' => $table['state'] === 'out_of_use',
        ];
    }

    /**
     * Traço entre as mesas de cada reserva que usa mais de uma. Aparece quando as duas pontas mostram essa reserva.
     *
     * @param  list<Row>  $rows
     * @param  list<TableState>  $tables
     * @param  array<int, int|null>  $shown
     * @return list<array<string, mixed>>
     */
    private function joins(array $rows, array $tables, array $shown): array
    {
        $places = array_column($tables, null, 'id');
        $joins = [];
        foreach ($rows as $row) {
            foreach (array_slice($row['table_ids'], 1) as $index => $tableId) {
                $first = $places[$row['table_ids'][$index]];
                $second = $places[$tableId];
                $joins[] = [
                    'reservationId' => $row['id'],
                    'from' => $first['id'],
                    'to' => $second['id'],
                    'x1' => $first['x'] + intdiv($first['width'], 2),
                    'y1' => $first['y'] + intdiv($first['height'], 2),
                    'x2' => $second['x'] + intdiv($second['width'], 2),
                    'y2' => $second['y'] + intdiv($second['height'], 2),
                    'isVisible' => $shown[$first['id']] === $row['id'] && $shown[$second['id']] === $row['id'],
                ];
            }
        }

        return $joins;
    }

    /**
     * @param  list<Conflict>  $conflicts
     * @param  array<int, Row>  $rows
     * @param  list<TableState>  $tables
     * @return list<array<string, mixed>>
     */
    private function conflictViews(array $conflicts, array $rows, array $tables): array
    {
        $labels = array_column($tables, 'label', 'id');
        $views = [];
        foreach ($conflicts as $conflict) {
            $seated = $rows[$conflict['seated_reservation_id']];
            $coming = $rows[$conflict['reservation_id']];
            $tableIds = array_values(array_intersect($seated['table_ids'], $coming['table_ids']));

            $units = [];
            foreach (array_slice($conflict['free_units'], 0, 3) as $unit) {
                $units[] = ['tableIds' => implode(',', $unit['table_ids']), 'label' => $unit['label']];
            }

            $views[] = [
                'tableIds' => $tableIds,
                'tableLabel' => implode('+', array_intersect_key($labels, array_flip($tableIds))),
                'seatedName' => $this->guestName($seated),
                'reservationId' => $coming['id'],
                'comingName' => $this->guestName($coming),
                'comingTime' => $coming['time_label'],
                'party' => Reservation::partyLabel($coming['party_size']),
                'units' => $units,
            ];
        }

        return $views;
    }

    /**
     * @param  array{opens: int, closes: int}  $night
     * @param  list<Row>  $rows
     * @param  array<string, mixed>|null  $selected
     * @return array<string, mixed>
     */
    private function clockView(Venue $venue, array $night, array $rows, ?array $selected): array
    {
        $clock = $venue->clock();
        $length = $night['closes'] - $night['opens'];
        $minutes = intdiv($length, 60);
        $now = now()->getTimestamp();
        $isOpen = $night['opens'] <= $now && $now < $night['closes'];
        $percent = fn (int $instant): float => round(max(0, min(100, 100 * ($instant - $night['opens']) / $length)), 2);

        $steps = [];
        for ($minute = 0; $minute <= $minutes; $minute += self::CLOCK_STEP_MINUTES) {
            $label = $clock->instantLabel($night['opens'] + $minute * 60);
            [$hour, $rest] = [(int) mb_substr($label, 0, 2), (int) mb_substr($label, 3, 2)];
            $words = ($hour === 1 ? '1 hora' : "{$hour} horas").($rest === 0 ? '' : " e {$rest} minutos").mb_substr($label, 5);
            $steps[] = [$label, $words];
        }

        $hours = [];
        $hourGap = $minutes > 480 ? 2 : 1;
        for ($hour = 0; $hour * 60 <= $minutes; $hour += $hourGap) {
            $instant = $night['opens'] + $hour * 3600;
            $hours[] = ['x' => $percent($instant), 'label' => ((int) $clock->instantLabel($instant)).'h'];
        }

        $counts = [];
        $bars = [];
        foreach ($rows as $row) {
            $start = $row['start_slot'] * SlotClock::SLOT_SECONDS;
            $end = $row['end_slot'] * SlotClock::SLOT_SECONDS;
            if (in_array($row['group'], ['cancelled', 'no_show'], true) || $end <= $night['opens'] || $start >= $night['closes']) {
                continue;
            }

            $counts[$start] = ($counts[$start] ?? 0) + 1;
            if (! is_null($selected) && in_array($selected['id'], $row['table_ids'], true)) {
                $bars[] = ['id' => $row['id'], 'x' => $percent($start), 'width' => round($percent($end) - $percent($start), 2), 'isPresent' => in_array($row['group'], ['seated', 'completed'], true)];
            }
        }

        $pins = [];
        $tallest = max([1, ...array_values($counts)]);
        foreach ($counts as $start => $count) {
            $pins[] = [
                'x' => $percent($start),
                'top' => 52 - (int) round(30 * $count / $tallest),
                'count' => $count,
                'time' => $clock->instantLabel($start),
            ];
        }

        $nowStep = intdiv(max(0, min($length, $now - $night['opens'])), 60 * self::CLOCK_STEP_MINUTES);

        return [
            'opens' => $night['opens'],
            'last' => (count($steps) - 1) * self::CLOCK_STEP_MINUTES,
            'step' => self::CLOCK_STEP_MINUTES,
            'nowValue' => $nowStep * self::CLOCK_STEP_MINUTES,
            'isOpen' => $isOpen,
            'nowLabel' => 'Agora, '.$clock->instantLabel($now),
            'stepsJson' => json_encode($steps, JSON_THROW_ON_ERROR),
            'hours' => $hours,
            'pins' => is_null($selected) ? $pins : [],
            'bars' => $bars,
            'selectedLabel' => $selected['label'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $table
     * @param  array<int, Row>  $rows
     * @return array<string, mixed>
     */
    private function cardView(array $table, array $rows, SlotClock $clock, ReservationService $reservationService, WaitlistService $waitlistService): array
    {
        $own = array_filter($rows, fn (array $row): bool => in_array($table['id'], $row['table_ids'], true) && in_array($row['group'], ['arriving', 'late', 'called', 'seated'], true));
        $open = $own[$this->reservationId ?? 0] ?? $own[$table['shownReservationId'] ?? 0] ?? null;

        $others = [];
        foreach ($own as $row) {
            if ($row['id'] !== ($open['id'] ?? null)) {
                $others[] = $this->rowView($row, $clock);
            }
        }

        $targets = [];
        if (! is_null($open) && $open['group'] !== 'called') {
            $nowSlot = SlotClock::slotAt(now()->getTimestamp());
            foreach ($reservationService->freeUnits(max($nowSlot, $open['start_slot']), max($nowSlot + 1, $open['end_slot']), $open['party_size'], $open['id']) as $unit) {
                if ($unit['table_ids'] !== $open['table_ids']) {
                    $targets[] = ['value' => implode(',', $unit['table_ids']), 'label' => "Mesa {$unit['label']}, até {$unit['max_seats']} lugares"];
                }
            }
        }

        $canWalkIn = ! $table['isOutOfUse'] && ! in_array($table['state'], ['seated', 'overdue', 'called'], true);
        $calledId = ($open['group'] ?? null) === 'called' ? WaitlistEntry::query()->where('reservation_id', $open['id'])->value('id') : null;

        return [
            'table' => $table,
            'calledEntryId' => $calledId,
            'callers' => $canWalkIn ? $this->callers($table['id'], $waitlistService) : null,
            'open' => is_null($open) ? null : $this->rowView($open, $clock),
            'others' => $others,
            'targets' => $targets,
            'canWalkIn' => $canWalkIn,
        ];
    }

    /**
     * @param  Row  $row
     * @return array<string, mixed>
     */
    private function rowView(array $row, SlotClock $clock): array
    {
        return [
            'id' => $row['id'],
            'name' => $this->guestName($row),
            'party' => Reservation::partyLabel($row['party_size']),
            'partySize' => $row['party_size'],
            'time' => $row['time_label'],
            'until' => $clock->timeLabel($row['end_slot']),
            'tableLabel' => $row['table_label'],
            'notes' => $row['notes'],
            'pastNoShows' => $row['past_no_shows'],
            'isLate' => $row['group'] === 'late',
            'isSeated' => $row['group'] === 'seated',
            'isCalled' => $row['group'] === 'called',
        ];
    }

    /**
     * @param  Row  $row
     */
    private function guestName(array $row): string
    {
        return $row['guest_name'] ?? 'Grupo sem nome';
    }

    private function shortTime(string $label): string
    {
        return Str::before($label, ' (');
    }

    private function duration(int $minutes): string
    {
        return $minutes < 100 ? "{$minutes} min" : intdiv($minutes, 60).'h'.mb_str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT);
    }

    private function lastTickLabel(Venue $venue): string
    {
        return is_null($venue->last_tick_at) ? 'nunca rodou' : 'parou às '.$venue->clock()->instantLabel($venue->last_tick_at);
    }

    /**
     * Quem da fila pode ir para esta mesa agora, sozinha ou numa junção. O primeiro que cabe é a sugestão.
     *
     * @return array{suggestion: array<string, mixed>|null, others: list<array<string, mixed>>, isQueueEmpty: bool}
     */
    private function callers(int $tableId, WaitlistService $waitlistService): array
    {
        $queue = $waitlistService->queue();
        $suggestion = null;
        $others = [];
        foreach ($queue as $place) {
            $units = array_values(array_filter($place['units'], fn (array $unit): bool => in_array($tableId, $unit['table_ids'], true)));
            if (empty($units)) {
                continue;
            }

            $entry = $place['entry'];
            $fitting = array_find($units, fn (array $unit): bool => $unit['min_seats'] <= $entry->party_size);
            $unit = $fitting ?? $units[0];
            $caller = [
                'id' => $entry->id,
                'position' => $place['position'],
                'name' => $entry->guest_name ?? 'Grupo sem nome',
                'party' => Reservation::partyLabel($entry->party_size),
                'waited' => $entry->waitedMinutes(),
                'tableIds' => implode(',', $unit['table_ids']),
                'joined' => count($unit['table_ids']) > 1 ? $unit['label'] : null,
            ];
            if (is_null($suggestion) && ! is_null($fitting)) {
                $suggestion = $caller;

                continue;
            }

            $others[] = $caller;
        }

        return ['suggestion' => $suggestion, 'others' => $others, 'isQueueEmpty' => empty($queue)];
    }

    public function render(ShiftBoardService $shiftBoardService, ReservationService $reservationService, WaitlistService $waitlistService): View
    {
        $venue = Venue::query()->first();
        $board = $shiftBoardService->board();
        if (is_null($venue) || is_null($board)) {
            return view('livewire.staff.floor-view', ['isInstalled' => false]);
        }

        $rows = array_column($board['reservations'], null, 'id');
        $conflicts = $this->conflictViews($board['conflicts'], $rows, $board['tables']);
        $troubled = array_merge([], ...array_column($conflicts, 'tableIds'));

        $tables = [];
        $shown = [];
        foreach ($board['tables'] as $table) {
            $view = $this->tableView($table, $rows, in_array($table['id'], $troubled, true));
            $tables[] = $view;
            $shown[$table['id']] = $view['shownReservationId'];
        }

        $arrivals = [];
        foreach ($board['reservations'] as $row) {
            if ($row['group'] === 'late' || ($row['group'] === 'arriving' && $row['start_slot'] <= $board['slot'] + 4)) {
                $arrivals[] = [...$this->rowView($row, $venue->clock()), 'tableId' => $row['table_ids'][0] ?? null];
            }
        }

        $waiting = WaitlistEntry::query()->where('business_date', $board['business_date'])->whereIn('status', [WaitlistStatus::Waiting, WaitlistStatus::Called])->count();
        $selected = array_find($tables, fn (array $table): bool => $table['id'] === $this->tableId);

        return view('livewire.staff.floor-view', [
            'isInstalled' => true,
            'plan' => FloorPlan::frame([...$board['tables'], ...$venue->fixtures ?? []]),
            'tables' => $tables,
            'joins' => $this->joins($board['reservations'], $board['tables'], $shown),
            'fixtures' => $venue->fixtures ?? [],
            'conflicts' => $conflicts,
            'stoppedSince' => $board['is_clock_stopped'] ? $this->lastTickLabel($venue) : null,
            'arrivals' => $arrivals,
            'doorLabel' => "{$waiting} na fila, ".count($arrivals).' chegando',
            'clock' => is_null($board['night']) ? null : $this->clockView($venue, $board['night'], $board['reservations'], $selected),
            'card' => is_null($selected) ? null : $this->cardView($selected, $rows, $venue->clock(), $reservationService, $waitlistService),
        ]);
    }
}
