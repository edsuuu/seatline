<?php

declare(strict_types=1);

use App\Domain\SlotClock;

const DINNER = ['id' => 1, 'name' => 'Jantar', 'weekday' => 5, 'opens_at' => 1080, 'closes_at' => 60, 'last_seating_minutes' => 90];

function instant(string $time, string $timezone = 'America/Sao_Paulo'): int
{
    return new DateTimeImmutable($time, new DateTimeZone($timezone))->getTimestamp();
}

it('opens a period on its weekday and closes it on the next day', function (): void {
    $clock = new SlotClock('America/Sao_Paulo');

    expect($clock->window(DINNER, '2026-11-13'))->toBe(['opens' => instant('2026-11-13 18:00'), 'closes' => instant('2026-11-14 01:00')])
        ->and($clock->window(DINNER, '2026-11-14'))->toBeNull();
});

it('keeps the service day of the period that is still open after midnight', function (string $time, string $expected): void {
    expect(new SlotClock('America/Sao_Paulo')->businessDate(instant($time), [DINNER]))->toBe($expected);
})->with([
    ['2026-11-13 17:00', '2026-11-13'],
    ['2026-11-13 23:30', '2026-11-13'],
    ['2026-11-14 00:40', '2026-11-13'],
    ['2026-11-14 01:00', '2026-11-14'],
]);

it('reads local time from the slot, whatever the process timezone', function (): void {
    $slot = SlotClock::slotAt(instant('2026-11-13 23:30'));

    expect($slot)->toBe(intdiv(1794623400, 900))
        ->and(new SlotClock('America/Sao_Paulo')->timeLabel($slot))->toBe('23:30')
        ->and(new SlotClock('America/Sao_Paulo')->timeLabel($slot + 8))->toBe('01:30');
});

it('rounds a stay up to whole quarters', function (int $minutes, int $slots): void {
    expect(SlotClock::slotsFor($minutes))->toBe($slots);
})->with([[90, 6], [100, 7], [105, 7]]);
