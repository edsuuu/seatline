<?php

declare(strict_types=1);

use App\Domain\WaitEstimator;

const PLANNED = [90, 105, 120, 150];
const ONE_TABLE = [['table_ids' => [1], 'min_seats' => 1, 'max_seats' => 2]];

/** @return array<int, list<int>> */
function measured(int $count, int $from = 60): array
{
    return [range($from, $from + $count - 1), [], [], []];
}

it('says it is a first estimate until there are thirty measured stays', function (int $count, bool $isInitial): void {
    $stays = $count === 0 ? [] : measured($count);
    $range = new WaitEstimator($stays, PLANNED)->ranges(ONE_TABLE, [['table_ids' => [1], 'band' => 0, 'minutes' => 10]], [], [2], [], 1)[0];

    expect($range['is_initial'])->toBe($isInitial)
        ->and($range['low'] % 5)->toBe(0)
        ->and($range['high'] % 5)->toBe(0)
        ->and($range['high'] - $range['low'])->toBeGreaterThanOrEqual(10)
        ->and($range['low'])->toBeGreaterThan(0);
})->with([[0, true], [29, true], [30, false]]);

it('uses the configured stay with slack when nothing was measured', function (): void {
    $range = new WaitEstimator([], PLANNED)->ranges(ONE_TABLE, [['table_ids' => [1], 'band' => 0, 'minutes' => 0]], [], [2], [], 1)[0];

    expect($range['low'])->toBeBetween(60, 75)->and($range['high'])->toBeBetween(105, 120);
});

it('never says that a table held longer than every measure is free now', function (): void {
    $range = new WaitEstimator(measured(30), PLANNED)->ranges(ONE_TABLE, [['table_ids' => [1], 'band' => 0, 'minutes' => 400]], [], [2], [], 1)[0];

    expect($range)->toBe(['low' => 5, 'high' => 30, 'is_initial' => false]);
});

it('does not count on a table with a reservation inside the stay', function (): void {
    $estimator = new WaitEstimator(measured(30), PLANNED);
    $upcoming = fn (int $startsIn): array => [['table_ids' => [1], 'band' => 0, 'starts_in' => $startsIn]];

    expect($estimator->ranges(ONE_TABLE, [], $upcoming(40), [2], [], 1)[0]['low'])->toBeGreaterThanOrEqual(100)
        ->and($estimator->ranges(ONE_TABLE, [], $upcoming(90), [2], [], 1)[0])->toBe(['low' => 0, 'high' => 10, 'is_initial' => false]);
});

it('frees a combination only when its last table is free', function (): void {
    $estimator = new WaitEstimator([range(60, 89), range(60, 89), [], range(60, 89)], PLANNED);
    $units = [['table_ids' => [1, 2], 'min_seats' => 7, 'max_seats' => 12]];
    $occupant = fn (int $tableId, int $minutes): array => ['table_ids' => [$tableId], 'band' => 1, 'minutes' => $minutes];

    $both = $estimator->ranges($units, [$occupant(1, 55), $occupant(2, 5)], [], [8], [], 1)[0];
    $late = $estimator->ranges([['table_ids' => [2], 'min_seats' => 7, 'max_seats' => 12]], [$occupant(2, 5)], [], [8], [], 1)[0];

    expect($both['low'])->toBeGreaterThanOrEqual(50)->and($both['low'])->toBe($late['low']);
});

it('lets a small group take a table while a big one waits for the combination', function (): void {
    $estimator = new WaitEstimator([range(60, 89), range(60, 89), [], range(60, 89)], PLANNED);
    $units = [
        ['table_ids' => [1], 'min_seats' => 1, 'max_seats' => 4],
        ['table_ids' => [2], 'min_seats' => 1, 'max_seats' => 4],
        ['table_ids' => [1, 2], 'min_seats' => 7, 'max_seats' => 8],
    ];

    [$big, $small] = $estimator->ranges($units, [['table_ids' => [1], 'band' => 1, 'minutes' => 5]], [], [8, 2], [], 1);

    expect($small)->toBe(['low' => 0, 'high' => 10, 'is_initial' => false])->and($big['low'])->toBeGreaterThan(30);
});

it('gives the same range to the same room and minute, and none to a group that fits nowhere', function (): void {
    $estimator = new WaitEstimator(measured(40), PLANNED);
    $ranges = fn (int $seed): array => $estimator->ranges(ONE_TABLE, [['table_ids' => [1], 'band' => 0, 'minutes' => 30]], [], [2, 9, 1], [], $seed);

    expect($ranges(7))->toBe($ranges(7))
        ->and($ranges(7)[1])->toBeNull()
        ->and($ranges(7)[2]['low'])->toBeGreaterThan($ranges(7)[0]['low']);
});

it('stretches the history on a slow night and only with enough groups', function (): void {
    $estimator = new WaitEstimator([range(60, 99), [], [], []], PLANNED);
    $night = fn (int $count, bool $hasLeft): array => array_fill(0, $count, ['band' => 0, 'minutes' => 85, 'has_left' => $hasLeft]);

    expect($estimator->pace($night(5, false)))->toBe(1.0)
        ->and($estimator->pace($night(20, false)))->toBeGreaterThan(1.1)
        ->and($estimator->pace($night(20, true)))->toBeLessThan(0.95)
        ->and($estimator->pace($night(8, false)))->toBeLessThan($estimator->pace($night(20, false)));
});

it('answers for forty groups and sixty tables in less than 300 ms', function (): void {
    $units = [];
    $occupants = [];
    $upcoming = [];
    foreach (range(1, 60) as $tableId) {
        [$minimum, $maximum] = [[1, 2], [2, 4], [4, 6]][$tableId % 3];
        $units[] = ['table_ids' => [$tableId], 'min_seats' => $minimum, 'max_seats' => $maximum];
        $occupants[] = ['table_ids' => [$tableId], 'band' => $tableId % 3, 'minutes' => $tableId];
        if ($tableId % 4 === 0) {
            $upcoming[] = ['table_ids' => [$tableId], 'band' => $tableId % 3, 'starts_in' => 60 + $tableId];
        }
        if ($tableId % 6 === 0) {
            $units[] = ['table_ids' => [$tableId - 1, $tableId], 'min_seats' => 6, 'max_seats' => 10];
        }
    }
    $queue = array_map(fn (int $index): int => 1 + $index % 8, range(0, 39));
    $tonight = array_fill(0, 120, ['band' => 1, 'minutes' => 100, 'has_left' => true]);
    $estimator = new WaitEstimator(array_fill(0, 4, range(40, 239)), PLANNED);

    $startedAt = hrtime(true);
    $ranges = $estimator->ranges($units, $occupants, $upcoming, $queue, $tonight, 1);
    $milliseconds = (hrtime(true) - $startedAt) / 1e6;

    expect($ranges)->toHaveCount(40)->not->toContain(null)->and($milliseconds)->toBeLessThan(300);
});
