<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Ordem em que as unidades são tentadas para um grupo. Unidade é uma mesa ou uma junção: mesa única vem antes de
 * junção e, entre iguais, a que sobra menos lugar.
 *
 * @phpstan-type Unit array{table_ids: list<int>, min_seats: int, max_seats: int}
 */
final class SeatingPlan
{
    /**
     * @param  list<Unit>  $units
     * @return list<list<int>>
     */
    public static function candidates(array $units, int $partySize): array
    {
        $fitting = array_filter(
            $units,
            fn (array $unit): bool => $unit['min_seats'] <= $partySize && $partySize <= $unit['max_seats'],
        );

        usort($fitting, fn (array $first, array $second): int => self::rank($first) <=> self::rank($second));

        return array_column($fitting, 'table_ids');
    }

    /**
     * Faixa de tamanho de grupo: 1 a 2, 3 a 4, 5 a 6 e 7 ou mais pessoas, de 0 a 3.
     */
    public static function band(int $partySize): int
    {
        return min(3, intdiv(max(1, $partySize) - 1, 2));
    }

    /**
     * @param  Unit  $unit
     * @return array{bool, int, int, list<int>}
     */
    private static function rank(array $unit): array
    {
        return [count($unit['table_ids']) > 1, $unit['max_seats'], count($unit['table_ids']), $unit['table_ids']];
    }
}
