<?php

declare(strict_types=1);

use App\Models\Reservation;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Race\RaceTestCase;
use Tests\TestCase;

/**
 * @param  array<string, mixed>  $payload
 * @return list<array<string, mixed>>
 */
function racers(array $payload): array
{
    return array_fill(0, RaceTestCase::PROCESSES, $payload + ['date' => TestCase::FRIDAY]);
}

/**
 * @param  list<array<string, mixed>>  $results
 * @return array<string, int>
 */
function outcomes(array $results): array
{
    $crashed = array_filter($results, fn (array $result): bool => $result['outcome'] === 'crashed');
    expect($crashed)->toBe([]);

    return array_count_values(array_column($results, 'outcome'));
}

it('gives the same table and time to a single group', function (string $timezone): void {
    $this->openVenue();

    $results = $this->race('book', racers(['slot' => $this->slot('2026-11-13 20:00'), 'partySize' => 2, 'timezone' => $timezone]));

    expect(outcomes($results))->toEqual(['booked' => 1, 'refused' => 39])
        ->and(Reservation::query()->count())->toBe(1);
    $this->assertNoLooseSlots();
})->with(['UTC', 'America/Sao_Paulo', 'Pacific/Auckland']);

it('is guarded by the unique key alone, without the house lock', function (): void {
    [$tableId] = $this->openVenue();

    $results = $this->race('hold', racers(['slot' => $this->slot('2026-11-13 20:00'), 'slotCount' => 6, 'tableId' => $tableId]));

    expect(outcomes($results))->toEqual(['booked' => 1, 'refused' => 39])
        ->and(Reservation::query()->count())->toBe(1);
    $this->assertNoLooseSlots();
});

it('never overlaps shifted times that cross midnight', function (): void {
    [$tableId] = $this->openVenue();

    $payloads = [];
    foreach (range(0, RaceTestCase::PROCESSES - 1) as $index) {
        $payloads[] = ['date' => TestCase::FRIDAY, 'slot' => $this->slot('2026-11-13 22:00') + $index % 20, 'slotCount' => 8, 'tableId' => $tableId];
    }
    $booked = outcomes($this->race('hold', $payloads))['booked'];

    $starts = Reservation::query()->orderBy('start_slot')->pluck('start_slot')->all();
    expect($booked)->toBeGreaterThanOrEqual(1)->and($starts)->toHaveCount($booked);
    foreach (array_slice($starts, 1) as $index => $start) {
        expect($start - $starts[$index])->toBeGreaterThanOrEqual(8);
    }
    $this->assertNoLooseSlots();
});

it('spreads forty requests over six equal tables', function (): void {
    $this->openVenue(6);

    $results = $this->race('book', racers(['slot' => $this->slot('2026-11-13 20:00'), 'partySize' => 2]));

    expect(outcomes($results))->toEqual(['booked' => 6, 'refused' => 34])
        ->and(Reservation::query()->distinct()->count('table_label'))->toBe(6)
        ->and(DB::table('table_slots')->distinct()->count('table_id'))->toBe(6);
    $this->assertNoLooseSlots();
});

it('returns the same reservation to forty submissions with the same key', function (): void {
    $this->openVenue(6);

    $results = $this->race('book', racers(['slot' => $this->slot('2026-11-13 20:00'), 'partySize' => 2, 'idempotencyKey' => 'same-form']));

    expect(outcomes($results))->toEqual(['booked' => 40])
        ->and(array_unique(array_column($results, 'reservationId')))->toHaveCount(1)
        ->and(Reservation::query()->count())->toBe(1);
    $this->assertNoLooseSlots();
});

it('proves the key matters: checking and then writing fails without it', function (): void {
    [$tableId] = $this->openVenue();
    Schema::dropIfExists('unguarded_slots');
    Schema::create('unguarded_slots', function (Blueprint $table): void {
        $table->unsignedBigInteger('table_id');
        $table->unsignedBigInteger('slot');
        $table->unsignedBigInteger('reservation_id');
    });

    $slot = $this->slot('2026-11-13 20:00');
    $reservationIds = [];
    foreach (range(1, RaceTestCase::PROCESSES) as $number) {
        $reservationIds[] = Reservation::query()->create([
            'source' => 'staff', 'party_size' => 2, 'start_slot' => $slot, 'slot_count' => 1,
            'business_date' => TestCase::FRIDAY, 'status' => 'cancelled', 'table_label' => (string) $number,
        ])->id;
    }
    $payload = ['tableId' => $tableId, 'slot' => $slot, 'reservationIds' => $reservationIds];

    $unguarded = outcomes($this->race('check-then-write', racers([...$payload, 'table' => 'unguarded_slots'])));
    $guarded = outcomes($this->race('check-then-write', racers([...$payload, 'table' => 'table_slots'])));

    expect($unguarded['booked'])->toBeGreaterThan(1)
        ->and($guarded['booked'])->toBe(1);
});

it('leaves nothing behind when the process dies in the middle of the write', function (): void {
    [$tableId] = $this->openVenue();
    $slot = $this->slot('2026-11-13 20:00');

    $results = $this->race('die-midway', [['date' => TestCase::FRIDAY, 'slot' => $slot, 'slotCount' => 6, 'tableId' => $tableId]]);

    expect($results[0]['outcome'])->toBe('crashed')
        ->and($results[0]['exitCode'])->toBe(128 + SIGKILL)
        ->and(Reservation::query()->count())->toBe(0)
        ->and(DB::table('table_slots')->count())->toBe(0);

    $after = $this->race('book', [['date' => TestCase::FRIDAY, 'slot' => $slot, 'partySize' => 2]]);
    expect(outcomes($after))->toEqual(['booked' => 1]);
});

it('seats and releases a reservation only once when many hosts press at the same time', function (): void {
    $this->openVenue();
    $reservation = app(ReservationService::class)->book(new BookingData(TestCase::FRIDAY, $this->slot('2026-11-13 20:00'), 2, 'Grupo'));
    $payloads = array_fill(0, 10, ['reservationId' => $reservation->id]);

    expect(outcomes($this->race('seat', $payloads)))->toEqual(['seated' => 1, 'refused' => 9]);
    $this->assertNoLooseSlots();
    expect(outcomes($this->race('release', $payloads)))->toEqual(['released' => 1, 'refused' => 9])
        ->and(DB::table('table_slots')->count())->toBe(0);
    $this->assertNoLooseSlots();
});

it('never seats two groups at the same table', function (): void {
    $this->openVenue();
    $service = app(ReservationService::class);
    $first = $service->book(new BookingData(TestCase::FRIDAY, $this->slot('2026-11-13 18:00'), 2, 'Primeiro'));
    $second = $service->book(new BookingData(TestCase::FRIDAY, $this->slot('2026-11-13 19:30'), 2, 'Segundo'));
    $this->travelTo($this->localTime('2026-11-13 19:30'));

    $results = $this->race('seat', [['reservationId' => $first->id], ['reservationId' => $second->id]]);

    expect(outcomes($results))->toEqual(['seated' => 1, 'refused' => 1])
        ->and(Reservation::query()->where('status', 'seated')->count())->toBe(1);
    $this->assertNoLooseSlots();
});
