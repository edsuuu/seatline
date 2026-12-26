<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Ordem em que as mesas são tentadas para um grupo: a que sobra menos lugar primeiro.
 *
 * @phpstan-type Table array{id: int, min_seats: int, max_seats: int}
 */
final class SeatingPlan
{
    /**
     * Cada candidata é uma lista de mesas, porque uma junção ocupa mais de uma.
     *
     * @param  list<Table>  $tables
     * @return list<list<int>>
     */
    public static function candidates(array $tables, int $partySize): array
    {
        $fitting = array_filter(
            $tables,
            fn (array $table): bool => $table['min_seats'] <= $partySize && $partySize <= $table['max_seats'],
        );

        usort($fitting, fn (array $first, array $second): int => [$first['max_seats'], $first['id']] <=> [$second['max_seats'], $second['id']]);

        return array_map(fn (array $table): array => [$table['id']], $fitting);
    }
}
