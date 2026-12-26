<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Diz que inícios a casa oferece e que mesas servem em cada um. Recebe tudo pronto: não lê relógio nem banco.
 *
 * @phpstan-import-type Period from SlotClock
 * @phpstan-import-type Unit from SeatingPlan
 *
 * @phpstan-type Start array{slot: int, label: string, period_id: int, period_name: string}
 * @phpstan-type Block array{starts_on: string, ends_on: string, period_id: int|null}
 */
final readonly class Availability
{
    /**
     * @param  list<Period>  $periods
     * @param  list<Unit>  $units
     * @param  array<int, array<int, true>>  $busy  quartos ocupados: [mesa][quarto]
     * @param  list<Block>  $blocks
     */
    public function __construct(
        private SlotClock $clock,
        private array $periods,
        private array $units,
        private array $busy,
        private int $offerIntervalMinutes,
        private int $minNoticeMinutes,
        private int $horizonDays,
        private array $blocks = [],
    ) {}

    /**
     * Inícios com pelo menos uma mesa livre pela permanência inteira.
     *
     * @return list<Start>
     */
    public function starts(string $businessDate, int $partySize, int $slotCount, int $now): array
    {
        if ($partySize < 1) {
            return [];
        }

        $starts = [];
        foreach ($this->openStarts($businessDate, $now) as $start) {
            if (! empty($this->freeCandidates($start['slot'], $slotCount, $partySize))) {
                $starts[] = $start;
            }
        }

        return $starts;
    }

    /**
     * Inícios que a casa aceita no dia de serviço, sem olhar as mesas. Caminha em minutos reais: na noite em que o
     * relógio volta a hora repetida aparece duas vezes, e na que adianta a hora que não existe não aparece.
     *
     * @return list<Start>
     */
    public function openStarts(string $businessDate, int $now): array
    {
        $today = $this->clock->businessDate($now, $this->periods);
        if ($businessDate < $today || $businessDate > $this->clock->dateAfter($today, $this->horizonDays)) {
            return [];
        }

        $earliest = $now + $this->minNoticeMinutes * 60;
        $starts = [];

        foreach ($this->periods as $period) {
            $window = $this->clock->window($period, $businessDate);
            if (is_null($window) || self::isBlocked($this->blocks, $businessDate, $period['id'])) {
                continue;
            }

            $lastStart = $window['closes'] - $period['last_seating_minutes'] * 60;
            for ($start = $window['opens']; $start <= $lastStart; $start += $this->offerIntervalMinutes * 60) {
                if ($start < $earliest) {
                    continue;
                }

                $slot = SlotClock::slotAt($start);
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
        foreach (SeatingPlan::candidates($this->units, $partySize) as $tableIds) {
            if ($this->isFree($tableIds, $startSlot, $slotCount)) {
                $free[] = $tableIds;
            }
        }

        return $free;
    }

    /**
     * @param  list<Block>  $blocks
     */
    public static function isBlocked(array $blocks, string $businessDate, int $periodId): bool
    {
        foreach ($blocks as $block) {
            $coversPeriod = is_null($block['period_id']) || $block['period_id'] === $periodId;
            if ($coversPeriod && $block['starts_on'] <= $businessDate && $businessDate <= $block['ends_on']) {
                return true;
            }
        }

        return false;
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
