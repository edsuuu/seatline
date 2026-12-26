<?php

declare(strict_types=1);

namespace App\Domain;

use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Faixa de espera por sorteio sobre permanências medidas. Tudo em minutos a partir de agora: não lê relógio nem
 * banco, e a mesma entrada com a mesma semente dá sempre a mesma faixa.
 *
 * Faixa de tamanho (band) é a de SeatingPlan::band().
 *
 * @phpstan-import-type Unit from SeatingPlan
 *
 * @phpstan-type Occupant array{table_ids: list<int>, band: int, minutes: int}
 * @phpstan-type Upcoming array{table_ids: list<int>, band: int, starts_in: int}
 * @phpstan-type Tonight array{band: int, minutes: int, has_left: bool}
 * @phpstan-type Range array{low: int, high: int, is_initial: bool}
 */
final readonly class WaitEstimator
{
    public const int MINIMUM_MEASURED = 30;

    private const int ROUNDS = 200;

    private const int MINIMUM_TONIGHT = 6;

    private const int MINIMUM_LONGER = 5;

    private const int STEP = 5;

    private const int MINIMUM_WIDTH = 10;

    /** @var array<int, list<int>> permanências em ordem crescente, por faixa de tamanho */
    private array $stays;

    /** @var array<int, bool> */
    private array $isInitial;

    /**
     * @param  array<int, list<int>>  $measured  permanências medidas por faixa de tamanho
     * @param  array{int, int, int, int}  $planned  permanência configurada por faixa de tamanho
     */
    public function __construct(array $measured, private array $planned)
    {
        $stays = [];
        $isInitial = [];
        foreach ($planned as $band => $minutes) {
            $list = $measured[$band] ?? [];
            $isInitial[$band] = count($list) < self::MINIMUM_MEASURED;
            if ($isInitial[$band]) {
                // Sem medida bastante: a configurada, com folga de 0,7 a 1,3.
                $list = array_map(fn (int $percent): int => max(1, (int) round($minutes * $percent / 100)), range(70, 130));
            }

            sort($list);
            $stays[$band] = $list;
        }

        $this->stays = $stays;
        $this->isInitial = $isInitial;
    }

    /**
     * Uma faixa por grupo da fila, na ordem dela. Nulo para o grupo que nenhuma mesa ou junção recebe.
     *
     * @param  list<Unit>  $units
     * @param  list<Occupant>  $occupants  grupos sentados e há quantos minutos
     * @param  list<Upcoming>  $upcoming  reservas que vêm e mesas seguradas para quem foi chamado
     * @param  list<int>  $queue  tamanho de cada grupo que espera
     * @param  list<Tonight>  $tonight  grupos que sentaram hoje, para o ritmo da noite
     * @return list<Range|null>
     */
    public function ranges(array $units, array $occupants, array $upcoming, array $queue, array $tonight, int $seed): array
    {
        $randomizer = new Randomizer(new Mt19937($seed));
        $pace = $this->pace($tonight);
        $stays = [];
        foreach ($this->stays as $band => $list) {
            $stays[$band] = array_map(fn (int $minutes): int => max(1, (int) round($minutes * $pace)), $list);
        }

        usort($upcoming, fn (array $first, array $second): int => $first['starts_in'] <=> $second['starts_in']);
        // Grupos com as mesmas unidades e a mesma permanência andam numa fila só.
        $lines = [];
        foreach ($queue as $index => $partySize) {
            $candidates = SeatingPlan::candidates($units, $partySize);
            $band = SeatingPlan::band($partySize);
            if (! empty($candidates)) {
                $key = $band.json_encode($candidates, JSON_THROW_ON_ERROR);
                $lines[$key] ??= ['band' => $band, 'candidates' => $candidates, 'members' => []];
                $lines[$key]['members'][] = $index;
            }
        }

        $waits = array_fill(0, count($queue), []);
        for ($round = 0; $round < self::ROUNDS; $round++) {
            $this->seatQueue($lines, $this->drawRoom($occupants, $upcoming, $stays, $randomizer), $stays, $randomizer, $waits);
        }

        $ranges = [];
        foreach ($queue as $index => $partySize) {
            $ranges[] = empty($waits[$index]) ? null : $this->range($waits[$index], $this->isInitial[SeatingPlan::band($partySize)]);
        }

        return $ranges;
    }

    /**
     * Fator que estica o histórico até o número de grupos que já saíram hoje bater com o esperado. Com poucos grupos
     * ele é puxado para 1; com menos de 6, é 1.
     *
     * @param  list<Tonight>  $tonight
     */
    public function pace(array $tonight): float
    {
        $count = count($tonight);
        if ($count < self::MINIMUM_TONIGHT) {
            return 1.0;
        }

        $left = count(array_filter($tonight, fn (array $party): bool => $party['has_left']));
        $low = 0.7;
        $high = 1.4;
        for ($step = 0; $step < 12; $step++) {
            $middle = ($low + $high) / 2;
            $expected = 0.0;
            foreach ($tonight as $party) {
                $stays = $this->stays[$party['band']];
                $expected += $this->countUpTo($stays, $party['minutes'] / $middle) / count($stays);
            }

            if ($expected > $left) {
                $low = $middle;
            } else {
                $high = $middle;
            }
        }

        return 1 + (($low + $high) / 2 - 1) * $count / ($count + 10);
    }

    /**
     * Uma noite sorteada, como a recepção faz: a próxima mesa que abre vai para o primeiro da fila que cabe nela. Um
     * grupo pequeno pode passar na frente de um grande que ainda espera a junção.
     *
     * A abertura guardada de uma fila só é recalculada quando a unidade dela foi tomada: as outras só ficam mais
     * tarde, nunca mais cedo.
     *
     * @param  array<string, array{band: int, candidates: non-empty-list<list<int>>, members: list<int>}>  $lines
     * @param  array{array<int, int>, array<int, list<array{int, int}>>}  $room
     * @param  array<int, list<int>>  $stays
     * @param  array<int, list<int>>  $waits
     */
    private function seatQueue(array $lines, array $room, array $stays, Randomizer $randomizer, array &$waits): void
    {
        [$freeAt, $reserved] = $room;
        $next = [];
        $heads = array_fill_keys(array_keys($lines), 0);

        while (! empty($lines)) {
            $chosen = null;
            foreach ($lines as $key => $line) {
                $next[$key] ??= $this->firstOpening($line['candidates'], $freeAt, $reserved, $this->planned[$line['band']]);
                $rank = [$next[$key][0], $line['members'][$heads[$key]]];
                if (is_null($chosen) || $rank < $chosen['rank']) {
                    $chosen = ['key' => $key, 'rank' => $rank];
                }
            }

            $key = $chosen['key'];
            [$opening, $tableIds] = $next[$key];
            $waits[$chosen['rank'][1]][] = $opening;
            $leavesAt = $opening + $this->draw($stays[$lines[$key]['band']], $randomizer);
            foreach ($tableIds as $tableId) {
                $freeAt[$tableId] = $leavesAt;
            }

            foreach ($next as $other => [, $otherTableIds]) {
                if (! empty(array_intersect($otherTableIds, $tableIds))) {
                    unset($next[$other]);
                }
            }

            $heads[$key]++;
            if ($heads[$key] === count($lines[$key]['members'])) {
                unset($lines[$key], $next[$key]);
            }
        }
    }

    /**
     * @param  non-empty-list<list<int>>  $candidates
     * @param  array<int, int>  $freeAt
     * @param  array<int, list<array{int, int}>>  $reserved
     * @return array{int, list<int>}
     */
    private function firstOpening(array $candidates, array $freeAt, array $reserved, int $planned): array
    {
        $first = [PHP_INT_MAX, []];
        foreach ($candidates as $tableIds) {
            $opening = $this->opening($tableIds, $freeAt, $reserved, $planned);
            if ($opening < $first[0]) {
                $first = [$opening, $tableIds];
            }
        }

        return $first;
    }

    /**
     * Sorteia quando cada mesa ocupada libera e em que intervalos as reservas a tomam. Quem ainda está sentado
     * empurra a reserva seguinte; a junção começa quando a última mesa dela libera.
     *
     * @param  list<Occupant>  $occupants
     * @param  list<Upcoming>  $upcoming  em ordem de início
     * @param  array<int, list<int>>  $stays
     * @return array{array<int, int>, array<int, list<array{int, int}>>}
     */
    private function drawRoom(array $occupants, array $upcoming, array $stays, Randomizer $randomizer): array
    {
        $freeAt = [];
        foreach ($occupants as $occupant) {
            $list = $stays[$occupant['band']];
            $total = count($list);
            $firstLonger = $this->countUpTo($list, $occupant['minutes']);
            // Passou de quase tudo o que já foi medido: de 5 a 30 min, sem fingir que sai agora.
            $remaining = $total - $firstLonger >= self::MINIMUM_LONGER
                ? $list[$randomizer->getInt($firstLonger, $total - 1)] - $occupant['minutes']
                : $randomizer->getInt(5, 30);

            foreach ($occupant['table_ids'] as $tableId) {
                $freeAt[$tableId] = $remaining;
            }
        }

        $busyUntil = $freeAt;
        $reserved = [];
        foreach ($upcoming as $party) {
            $start = $party['starts_in'];
            foreach ($party['table_ids'] as $tableId) {
                $start = max($start, $busyUntil[$tableId] ?? 0);
            }

            $end = $start + $this->draw($stays[$party['band']], $randomizer);
            foreach ($party['table_ids'] as $tableId) {
                $busyUntil[$tableId] = $end;
                $reserved[$tableId][] = [$start, $end];
            }
        }

        return [$freeAt, $reserved];
    }

    /**
     * Primeiro minuto em que todas as mesas estão livres e nenhuma reserva começa dentro da permanência configurada.
     *
     * @param  list<int>  $tableIds
     * @param  array<int, int>  $freeAt
     * @param  array<int, list<array{int, int}>>  $reserved
     */
    private function opening(array $tableIds, array $freeAt, array $reserved, int $planned): int
    {
        $opening = 0;
        foreach ($tableIds as $tableId) {
            $opening = max($opening, $freeAt[$tableId] ?? 0);
        }

        do {
            $previous = $opening;
            foreach ($tableIds as $tableId) {
                foreach ($reserved[$tableId] ?? [] as [$start, $end]) {
                    if ($start < $opening + $planned && $end > $opening) {
                        $opening = $end;
                    }
                }
            }
        } while ($opening !== $previous && count($tableIds) > 1);

        return $opening;
    }

    /**
     * @param  non-empty-list<int>  $waits
     * @return Range
     */
    private function range(array $waits, bool $isInitial): array
    {
        sort($waits);
        $last = count($waits) - 1;
        $low = intdiv($waits[(int) floor(0.10 * $last)], self::STEP) * self::STEP;
        $high = (int) ceil($waits[(int) floor(0.90 * $last)] / self::STEP) * self::STEP;

        return ['low' => $low, 'high' => max($high, $low + self::MINIMUM_WIDTH), 'is_initial' => $isInitial];
    }

    /**
     * @param  list<int>  $stays
     */
    private function draw(array $stays, Randomizer $randomizer): int
    {
        return $stays[$randomizer->getInt(0, count($stays) - 1)];
    }

    /**
     * Quantas permanências da lista ordenada vão até o limite.
     *
     * @param  list<int>  $stays
     */
    private function countUpTo(array $stays, float $limit): int
    {
        $low = 0;
        $high = count($stays);
        while ($low < $high) {
            $middle = intdiv($low + $high, 2);
            if ($stays[$middle] <= $limit) {
                $low = $middle + 1;
            } else {
                $high = $middle;
            }
        }

        return $low;
    }
}
