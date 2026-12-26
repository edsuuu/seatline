<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Diz que inícios a casa oferece e que mesas servem em cada um. Recebe tudo pronto: não lê relógio nem banco.
 *
 * @phpstan-import-type Period from SlotClock
 * @phpstan-import-type Table from SeatingPlan
 */
final readonly class Availability
{
    /**
     * @param  list<Period>  $periods
     * @param  list<Table>  $tables
     * @param  array<int, array<int, true>>  $busy  quartos ocupados: [mesa][quarto]
     */
    public function __construct(
        private SlotClock $clock,
        private array $periods,
        private array $tables,
        private array $busy,
        private int $offerIntervalMinutes,
        private int $minNoticeMinutes,
        private int $horizonDays,
    ) {}

    /**
     * Inícios com pelo menos uma mesa livre pela permanência inteira.
     *
     * @return list<array{slot: int, label: string, period_id: int, period_name: string}>
     */
    public function starts(string $businessDate, int $partySize, int $slotCount, int $now): array
    {
        $today = $this->clock->businessDate($now, $this->periods);
        if ($partySize < 1 || $businessDate < $today || $businessDate > $this->clock->dateAfter($today, $this->horizonDays)) {
            return [];
        }

        $earliest = $now + $this->minNoticeMinutes * 60;
        $starts = [];

        foreach ($this->periods as $period) {
            $window = $this->clock->window($period, $businessDate);
            if (is_null($window)) {
                continue;
            }

            $lastStart = $window['closes'] - $period['last_seating_minutes'] * 60;
            for ($start = $window['opens']; $start <= $lastStart; $start += $this->offerIntervalMinutes * 60) {
                $slot = SlotClock::slotAt($start);
                if ($start < $earliest || empty($this->freeCandidates($slot, $slotCount, $partySize))) {
                    continue;
                }

                $starts[] = [
                    'slot' => $slot,
                    'label' => $this->clock->timeLabel($slot),
                    'period_id' => $period['id'],
                    'period_name' => $period['name'],
                ];
            }
        }

        return $starts;
    }

    /**
     * @return list<list<int>>
     */
    public function freeCandidates(int $startSlot, int $slotCount, int $partySize): array
    {
        $free = [];
        foreach (SeatingPlan::candidates($this->tables, $partySize) as $tableIds) {
            if ($this->isFree($tableIds, $startSlot, $slotCount)) {
                $free[] = $tableIds;
            }
        }

        return $free;
    }

    /**
     * @param  list<int>  $tableIds
     */
    private function isFree(array $tableIds, int $startSlot, int $slotCount): bool
    {
        foreach ($tableIds as $tableId) {
            for ($slot = $startSlot; $slot < $startSlot + $slotCount; $slot++) {
                if (isset($this->busy[$tableId][$slot])) {
                    return false;
                }
            }
        }

        return true;
    }
}
