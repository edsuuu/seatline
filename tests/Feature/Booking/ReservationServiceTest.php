<?php

declare(strict_types=1);

use App\Domain\ReservationStatus;
use App\Exceptions\BookingException;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

function bookAt(int $slot, int $partySize = 2, ?string $key = null): Reservation
{
    return app(ReservationService::class)->book(new BookingData(
        businessDate: TestCase::FRIDAY,
        startSlot: $slot,
        partySize: $partySize,
        guestName: 'Lia Ferro',
        guestEmail: 'lia.ferro@example.test',
        guestPhone: '(00) 00000-0001',
        idempotencyKey: $key,
    ));
}

it('holds every quarter of the stay and keeps late dinners on the day the period opened', function (): void {
    [$tableId] = $this->openVenue();
    $slot = $this->slot('2026-11-13 23:30');

    $reservation = bookAt($slot, 5);

    expect($reservation->business_date)->toBe(TestCase::FRIDAY)
        ->and($reservation->slot_count)->toBe(8)
        ->and(DB::table('table_slots')->where('table_id', $tableId)->orderBy('slot')->pluck('slot')->all())->toEqual(range($slot, $slot + 7))
        ->and($slot + 8)->toBe($this->slot('2026-11-14 01:30'));
});

it('refuses starts the house does not offer and writes nothing', function (string $time): void {
    $this->openVenue();

    expect(fn () => bookAt($this->slot($time)))->toThrow(BookingException::class)
        ->and(Reservation::query()->count())->toBe(0)
        ->and(DB::table('table_slots')->count())->toBe(0);
})->with(['before opening' => '2026-11-13 17:30', 'past' => '2026-11-12 20:00', 'off the interval' => '2026-11-13 20:15', 'after the last seating' => '2026-11-14 00:00']);

it('refuses invalid party sizes', function (int $partySize): void {
    $this->openVenue();

    expect(fn () => bookAt($this->slot('2026-11-13 20:00'), $partySize))->toThrow(BookingException::class)
        ->and(Reservation::query()->count())->toBe(0);
})->with([-1, 0, 9]);

it('returns the same reservation when the form is sent again', function (): void {
    $this->openVenue(2);

    $first = bookAt($this->slot('2026-11-13 20:00'), key: 'form-1');
    $second = bookAt($this->slot('2026-11-13 20:00'), key: 'form-1');

    expect($second->id)->toBe($first->id)
        ->and($second->token_encrypted)->toBe($first->token_encrypted)
        ->and(Reservation::query()->count())->toBe(1);
});

it('refuses to seat a group at a table that still has one, even after its time is over', function (): void {
    $this->openVenue();
    $service = app(ReservationService::class);
    $first = bookAt($this->slot('2026-11-13 18:00'));
    $second = bookAt($this->slot('2026-11-13 20:00'));

    $this->travelTo($this->localTime('2026-11-13 18:00'));
    $service->seat($first->id);
    $this->travelTo($this->localTime('2026-11-13 20:00'));

    expect(fn () => $service->seat($second->id))->toThrow(BookingException::class, 'Mesa 1 ainda ocupada: libere ou mova.')
        ->and($second->refresh()->status)->toBe(ReservationStatus::Booked)
        ->and(DiningTable::query()->firstOrFail()->seated_reservation_id)->toBe($first->id);

    $service->release($first->id);
    $service->seat($second->id);
    expect($second->refresh()->status)->toBe(ReservationStatus::Seated);
});

it('holds the quarters before the start when the group arrives early', function (): void {
    $this->openVenue();
    $service = app(ReservationService::class);
    $reservation = bookAt($this->slot('2026-11-13 20:00'));
    $this->travelTo($this->localTime('2026-11-13 19:20'));

    $service->seat($reservation->id);

    expect(DB::table('table_slots')->min('slot'))->toEqual($this->slot('2026-11-13 19:15'))
        ->and(DB::table('table_slots')->count())->toBe(9);

    $service->release($reservation->id);
    expect(DB::table('table_slots')->count())->toBe(0)
        ->and($reservation->refresh()->status)->toBe(ReservationStatus::Completed)
        ->and(DiningTable::query()->firstOrFail()->seated_reservation_id)->toBeNull();
});

it('changes nothing when an early group would run over another reservation', function (): void {
    $this->openVenue();
    $before = bookAt($this->slot('2026-11-13 18:00'));
    $reservation = bookAt($this->slot('2026-11-13 20:00'));
    $this->travelTo($this->localTime('2026-11-13 19:00'));

    expect(fn () => app(ReservationService::class)->seat($reservation->id))->toThrow(BookingException::class, 'antes das 20:00')
        ->and($reservation->refresh()->status)->toBe(ReservationStatus::Booked)
        ->and($before->refresh()->status)->toBe(ReservationStatus::Booked)
        ->and(DiningTable::query()->firstOrFail()->seated_reservation_id)->toBeNull()
        ->and(DB::table('table_slots')->count())->toBe(12);
});

it('only seats reservations of the current service day', function (): void {
    $this->openVenue();
    $reservation = bookAt($this->slot('2026-11-13 20:00'));
    $this->travelTo($this->localTime('2026-11-12 20:00'));

    expect(fn () => app(ReservationService::class)->seat($reservation->id))->toThrow(BookingException::class, 'outro dia')
        ->and($reservation->refresh()->status)->toBe(ReservationStatus::Booked);
});

it('seats a late group of the night that has just closed, until the stay is over', function (): void {
    $this->openVenue(2);
    [$late, $gone] = [bookAt($this->slot('2026-11-13 23:30'), 5), bookAt($this->slot('2026-11-13 23:30'), 5)];

    $this->travelTo($this->localTime('2026-11-14 01:05'));
    app(ReservationService::class)->seat($late->id);
    expect($late->refresh()->status)->toBe(ReservationStatus::Seated);

    $this->travelTo($this->localTime('2026-11-14 01:30'));
    expect(fn () => app(ReservationService::class)->seat($gone->id))->toThrow(BookingException::class);
});

it('undoes the reservation when a write fails halfway and logs no personal data', function (): void {
    $this->openVenue();
    $log = $this->captureLog();
    Schema::rename('table_slots', 'table_slots_away');
    DB::statement('create view table_slots as select * from table_slots_away');

    expect(fn () => bookAt($this->slot('2026-11-13 20:00')))->toThrow(BookingException::class, 'Não foi possível salvar')
        ->and(Reservation::query()->count())->toBe(0)
        ->and($log->getRecords())->toHaveCount(1);

    report(new QueryException('sqlite', 'select ?', ['lia.ferro@example.test'], new Exception('lia.ferro@example.test')));
    expect($log->getRecords())->toHaveCount(2)
        ->and(json_encode($log->getRecords(), JSON_THROW_ON_ERROR))->not->toContain('lia.ferro', 'Lia Ferro', '00000-0001');
})->skip(fn (): bool => DB::getDriverName() !== 'sqlite', 'a visão só recusa gravação no SQLite');

it('stores the link secret only as hash and ciphertext', function (): void {
    $this->openVenue();
    $token = (string) bookAt($this->slot('2026-11-13 20:00'))->token_encrypted;
    expect(mb_strlen($token))->toBe(43);

    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        $dump = json_encode(DB::table($table)->get(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
        expect($dump)->not->toContain($token);
    }
});

it('keeps invalid rows out in the database itself', function (string $table, array $values): void {
    $this->openVenue();
    bookAt($this->slot('2026-11-13 20:00'));

    expect(fn () => DB::transaction(fn () => DB::table($table)->update($values)))->toThrow(QueryException::class);
})->with([
    ['reservations', ['status' => 'lost']],
    ['reservations', ['party_size' => 0]],
    ['reservations', ['source' => 'phone']],
    ['dining_tables', ['min_seats' => 9]],
    ['dining_tables', ['shape' => 'star']],
    ['service_periods', ['weekday' => 7]],
    ['service_periods', ['opens_at' => 1085]],
    ['venues', ['offer_interval_minutes' => 20]],
]);
