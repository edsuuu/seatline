<?php

declare(strict_types=1);

use App\Domain\Availability;
use App\Domain\ReservationStatus;
use App\Domain\SeatingPlan;
use App\Domain\SlotClock;
use App\Domain\WaitlistStatus;

const TABLES = [
    ['table_ids' => [1], 'min_seats' => 1, 'max_seats' => 6],
    ['table_ids' => [2], 'min_seats' => 1, 'max_seats' => 2],
    ['table_ids' => [3], 'min_seats' => 3, 'max_seats' => 4],
    ['table_ids' => [4], 'min_seats' => 1, 'max_seats' => 2],
];

/**
 * @param  array<int, array<int, true>>  $busy
 * @param  list<array{table_ids: list<int>, min_seats: int, max_seats: int}>  $tables
 * @param  list<array{starts_on: string, ends_on: string, period_id: int|null}>  $blocks
 * @return list<string>
 */
function offered(string $now, string $date = '2026-11-13', int $partySize = 2, array $busy = [], array $tables = TABLES, array $blocks = []): array
{
    $dinner = ['id' => 1, 'name' => 'Jantar', 'weekday' => 5, 'opens_at' => 1080, 'closes_at' => 60, 'last_seating_minutes' => 90];
    $availability = new Availability(new SlotClock('America/Sao_Paulo'), [$dinner], $tables, $busy, 30, 60, 60, $blocks);
    $timestamp = new DateTimeImmutable($now, new DateTimeZone('America/Sao_Paulo'))->getTimestamp();

    return array_column($availability->starts($date, $partySize, 6, $timestamp), 'label');
}

it('offers every start from opening to the last seating', function (): void {
    $starts = offered('2026-11-13 09:00');

    expect($starts)->toHaveCount(12)
        ->and($starts[0])->toBe('18:00')
        ->and($starts[11])->toBe('23:30');
});

it('hides what is past or closer than the minimum notice', function (): void {
    expect(offered('2026-11-13 21:10'))->toBe(['22:30', '23:00', '23:30'])
        ->and(offered('2026-11-13 23:00'))->toBe([]);
});

it('offers nothing outside the calendar or for a group that does not fit', function (): void {
    expect(offered('2026-11-13 09:00', '2026-11-06'))->toBe([])
        ->and(offered('2026-11-13 09:00', '2026-11-14'))->toBe([])
        ->and(offered('2026-11-13 09:00', '2027-01-15'))->toBe([])
        ->and(offered('2026-11-13 09:00', partySize: 7))->toBe([])
        ->and(offered('2026-11-13 09:00', partySize: 0))->toBe([]);
});

it('hides a start when the stay touches a busy quarter', function (): void {
    $slot = intdiv(new DateTimeImmutable('2026-11-13 21:00', new DateTimeZone('America/Sao_Paulo'))->getTimestamp(), 900);
    $starts = offered('2026-11-13 09:00', busy: [1 => [$slot => true]], tables: [TABLES[0]]);

    expect($starts)->toContain('19:30', '21:30')->not->toContain('20:00', '20:30', '21:00');
});

it('tries the table with the smallest leftover first', function (): void {
    expect(SeatingPlan::candidates(TABLES, 2))->toBe([[2], [4], [1]])
        ->and(SeatingPlan::candidates(TABLES, 3))->toBe([[3], [1]])
        ->and(SeatingPlan::candidates(TABLES, 7))->toBe([]);
});

it('prefers a single table to a combination and then the smallest leftover', function (): void {
    $units = [
        ['table_ids' => [2, 4], 'min_seats' => 3, 'max_seats' => 4],
        ['table_ids' => [1, 3], 'min_seats' => 5, 'max_seats' => 10],
        ['table_ids' => [3, 4], 'min_seats' => 5, 'max_seats' => 7],
        ...TABLES,
    ];

    expect(SeatingPlan::candidates($units, 4))->toBe([[3], [1], [2, 4]])
        ->and(SeatingPlan::candidates($units, 7))->toBe([[3, 4], [1, 3]]);
});

it('hides blocked days and periods', function (): void {
    $block = fn (string $from, string $to, ?int $periodId): array => [['starts_on' => $from, 'ends_on' => $to, 'period_id' => $periodId]];

    expect(offered('2026-11-13 09:00', blocks: $block('2026-11-10', '2026-11-13', null)))->toBe([])
        ->and(offered('2026-11-13 09:00', blocks: $block('2026-11-13', '2026-11-13', 1)))->toBe([])
        ->and(offered('2026-11-13 09:00', blocks: $block('2026-11-13', '2026-11-13', 2)))->toHaveCount(12)
        ->and(offered('2026-11-13 09:00', blocks: $block('2026-11-14', '2026-11-20', null)))->toHaveCount(12);
});

it('splits groups in the four stay sizes', function (): void {
    expect(array_map(SeatingPlan::band(...), [1, 2, 3, 4, 5, 6, 7, 20]))->toBe([0, 0, 1, 1, 2, 2, 3, 3]);
});

it('lets the waitlist move only along its path', function (): void {
    expect(WaitlistStatus::Waiting->canBecome(WaitlistStatus::NoShow))->toBeFalse()
        ->and(WaitlistStatus::Waiting->canBecome(WaitlistStatus::Seated))->toBeTrue()
        ->and(WaitlistStatus::Called->canBecome(WaitlistStatus::Waiting))->toBeTrue()
        ->and(WaitlistStatus::NoShow->canBecome(WaitlistStatus::Waiting))->toBeFalse();
});

it('only leaves booked and seated states', function (): void {
    expect(ReservationStatus::Booked->canBecome(ReservationStatus::Seated))->toBeTrue()
        ->and(ReservationStatus::Seated->canBecome(ReservationStatus::Completed))->toBeTrue()
        ->and(ReservationStatus::Seated->canBecome(ReservationStatus::Cancelled))->toBeFalse()
        ->and(ReservationStatus::Cancelled->canBecome(ReservationStatus::Seated))->toBeFalse();
});
