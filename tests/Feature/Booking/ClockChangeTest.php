<?php

declare(strict_types=1);

use App\Exceptions\BookingException;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use Illuminate\Support\Carbon;

/** Jantar das 20:00 às 04:00, de 15 em 15 min, com uma mesa. */
function houseIn(string $timezone, string $now): Venue
{
    $venue = Venue::factory()->create(['timezone' => $timezone, 'offer_interval_minutes' => 15, 'stay_minutes_small' => 60]);
    foreach (range(0, 6) as $weekday) {
        ServicePeriod::query()->create(['weekday' => $weekday, 'name' => 'Jantar', 'opens_at' => 1200, 'closes_at' => 240, 'last_seating_minutes' => 60]);
    }
    DiningTable::factory()->create(['label' => '1', 'max_seats' => 2]);
    test()->travelTo(Carbon::parse($now, $timezone)->utc());

    return $venue->refresh();
}

function bookSlot(string $date, int $slot): Reservation
{
    return app(ReservationService::class)->book(new BookingData($date, $slot, 2, 'Lia Ferro', source: 'staff'));
}

it('offers both 01:15 when the clock goes back and tells them apart', function (): void {
    $venue = houseIn('America/New_York', '2026-10-31 12:00');

    $starts = app(ReservationService::class)->starts($venue, '2026-10-31', 2);
    $repeated = array_values(array_filter($starts, fn (array $start): bool => str_starts_with($start['label'], '01:15')));

    expect($repeated)->toHaveCount(2)
        ->and($repeated[1]['slot'] - $repeated[0]['slot'])->toBe(4)
        ->and($repeated[0]['slot'])->toBe(intdiv(Carbon::parse('2026-11-01 01:15 EDT')->getTimestamp(), 900))
        ->and(array_column($repeated, 'label'))->toBe(['01:15 (antes de o relógio voltar)', '01:15 (depois de o relógio voltar)'])
        ->and(array_column($starts, 'label'))->toContain('00:45', '02:00')
        ->and(count(array_unique(array_column($starts, 'label'))))->toBe(count($starts));
});

it('refuses a real overlap even when the local times do not cross', function (): void {
    houseIn('America/New_York', '2026-10-31 12:00');
    $first = intdiv(Carbon::parse('2026-11-01 01:45 EDT')->getTimestamp(), 900);
    $second = intdiv(Carbon::parse('2026-11-01 01:15 EST')->getTimestamp(), 900);

    bookSlot('2026-10-31', $first);

    expect(fn () => bookSlot('2026-10-31', $second))->toThrow(BookingException::class)
        ->and(bookSlot('2026-10-31', $first + 4)->start_slot)->toBe($first + 4)
        ->and(Reservation::query()->count())->toBe(2);
});

it('never offers a time that does not exist', function (string $timezone, string $date, string $missingHour, string $before, string $after): void {
    $venue = houseIn($timezone, "{$date} 12:00");

    $starts = app(ReservationService::class)->starts($venue, $date, 2);
    $labels = array_column($starts, 'label');
    $slots = array_column($starts, 'slot', 'label');

    expect(array_filter($labels, fn (string $label): bool => str_starts_with($label, $missingHour)))->toBe([])
        ->and($slots[$after] - $slots[$before])->toBe(1);

    $reservation = bookSlot($date, $slots[$before]);
    expect($venue->clock()->timeLabel($reservation->start_slot + $reservation->slot_count))->toBe(str_replace(':00', ':45', $after));
})->with([
    'New York' => ['America/New_York', '2027-03-13', '02:', '01:45', '03:00'],
    'Lisbon' => ['Europe/Lisbon', '2027-03-27', '01:', '00:45', '02:00'],
]);
