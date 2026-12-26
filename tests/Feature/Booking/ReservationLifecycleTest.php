<?php

declare(strict_types=1);

use App\Domain\ReservationStatus;
use App\Exceptions\BookingException;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\Venue;
use App\Services\Booking\ReservationService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

function reservations(): ReservationService
{
    return app(ReservationService::class);
}

/** @return list<string|null> */
function seatedAt(): array
{
    return DiningTable::query()->orderBy('id')->pluck('seated_reservation_id')->all();
}

it('takes a group of seven only while a combination is free', function (): void {
    [$first, $second, $third] = $this->openVenue(3);
    expect(reservations()->starts(Venue::query()->firstOrFail(), TestCase::FRIDAY, 7))->toBe([]);

    $this->combine([$first, $second], 7, 12);
    $reservation = $this->reserve('20:00', 7, source: 'public', email: 'grupo@example.test');

    expect($reservation->table_label)->toBe('1+2')
        ->and($this->heldSlots($reservation->id))->toHaveKeys([$first, $second])
        ->and($this->heldSlots($reservation->id)[$second])->toHaveCount(10)
        ->and(fn () => $this->reserve('20:00', 7))->toThrow(BookingException::class, 'acabou de lotar')
        ->and($this->reserve('20:00')->table_label)->toBe('3');
});

it('ignores a combination with a table out of use', function (): void {
    [$first, $second] = $this->openVenue(2);
    $this->combine([$first, $second], 7, 12);
    DiningTable::query()->whereKey($second)->update(['is_active' => false]);

    expect(fn () => $this->reserve('20:00', 7))->toThrow(BookingException::class);
});

it('cancels by the link until the deadline and offers the time again', function (): void {
    $this->openVenue();
    $reservation = $this->reserve('20:00', source: 'public', email: 'lia@example.test');
    $labels = fn (): array => array_column(reservations()->starts(Venue::query()->firstOrFail(), TestCase::FRIDAY, 2), 'label');
    expect($labels())->not->toContain('20:00');

    $this->at('19:00');
    reservations()->cancel($reservation->id, byGuest: true);

    expect($reservation->refresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and($reservation->cancelled_at)->toBe(now()->getTimestamp())
        ->and($this->heldSlots($reservation->id))->toBe([])
        ->and($labels())->toContain('20:00');
});

it('refuses to cancel by the link after the deadline, but lets the reception do it', function (): void {
    $this->openVenue();
    $reservation = $this->reserve('20:00');
    $this->at('19:01');

    expect(fn () => reservations()->cancel($reservation->id, byGuest: true))->toThrow(BookingException::class, '(00) 0000-0000')
        ->and($reservation->refresh()->status)->toBe(ReservationStatus::Booked)
        ->and($this->heldSlots($reservation->id))->not->toBe([]);

    reservations()->cancel($reservation->id);
    expect($reservation->refresh()->status)->toBe(ReservationStatus::Cancelled);
});

it('gives up on a reservation that already ended', function (): void {
    [, $second] = $this->openVenue(2);
    $reservation = $this->reserve('20:00');
    reservations()->cancel($reservation->id);

    foreach ([
        fn () => reservations()->cancel($reservation->id),
        fn () => reservations()->seat($reservation->id),
        fn () => reservations()->release($reservation->id),
        fn () => reservations()->move($reservation->id, [$second]),
        fn () => reservations()->resize($reservation->id, 3),
        fn () => reservations()->noShow($reservation->id),
    ] as $operation) {
        expect($operation)->toThrow(BookingException::class, 'mudou');
    }
    expect(DB::table('table_slots')->count())->toBe(0);
});

it('grows a group on the same table, all or nothing', function (): void {
    $this->openVenue();
    $reservation = $this->reserve('18:00');
    $next = $this->reserve('20:00');
    expect(current($this->heldSlots($reservation->id)))->toHaveCount(6);

    reservations()->resize($reservation->id, 3);
    expect(current($this->heldSlots($reservation->id)))->toHaveCount(7)
        ->and($reservation->refresh()->party_size)->toBe(3)
        ->and($reservation->slot_count)->toBe(7);

    reservations()->cancel($next->id);
    $this->reserve('20:00');
    expect(fn () => reservations()->resize($reservation->id, 7))->toThrow(BookingException::class, 'recebe até 6 pessoas');
    Venue::query()->update(['stay_minutes_large' => 150]);
    expect(fn () => reservations()->resize($reservation->id, 5))->toThrow(BookingException::class, 'acabou de ser ocupada')
        ->and($reservation->refresh()->party_size)->toBe(3)
        ->and(current($this->heldSlots($reservation->id)))->toHaveCount(7);
});

it('moves from a table to a combination that includes it', function (): void {
    [$first, $second] = $this->openVenue(2);
    $this->combine([$first, $second], 4, 10);
    $reservation = $this->reserve('20:00', 4, [$first]);

    reservations()->move($reservation->id, [$second, $first]);

    expect($reservation->refresh()->table_label)->toBe('1+2')
        ->and(array_map(count(...), $this->heldSlots($reservation->id)))->toBe([$first => 7, $second => 7]);
});

it('leaves everything as it was when the new table is taken', function (): void {
    [$first, $second] = $this->openVenue(2);
    $reservation = $this->reserve('20:00', 2, [$first]);
    $this->reserve('20:30', 2, [$second]);

    expect(fn () => reservations()->move($reservation->id, [$second]))->toThrow(BookingException::class, 'acabou de ser ocupada')
        ->and(array_keys($this->heldSlots($reservation->id)))->toBe([$first])
        ->and($reservation->refresh()->table_label)->toBe('1')
        ->and(fn () => reservations()->move($reservation->id, [$first, $second]))->toThrow(BookingException::class, 'não está em uso');
});

it('moves a seated group and frees the old table at once', function (): void {
    [$first, $second] = $this->openVenue(2);
    $reservation = $this->reserve('18:00', 2, [$first]);
    $this->at('18:00');
    reservations()->seat($reservation->id);
    $this->at('18:40');

    reservations()->move($reservation->id, [$second]);

    expect(seatedAt())->toBe([null, $reservation->id])
        ->and($this->heldSlots($reservation->id))->toBe([
            $first => range($this->slot('2026-11-13 18:00'), $this->slot('2026-11-13 18:15')),
            $second => range($this->slot('2026-11-13 18:30'), $this->slot('2026-11-13 19:15')),
        ])
        ->and(reservations()->walkIn(2, [$first])->status)->toBe(ReservationStatus::Seated);
});

it('seats a late reservation only at the table it was moved to', function (): void {
    [$first, $second] = $this->openVenue(2);
    $reservation = $this->reserve('18:00', 2, [$first]);
    $this->at('18:20');
    reservations()->move($reservation->id, [$second]);

    reservations()->seat($reservation->id);

    expect(seatedAt())->toBe([null, $reservation->id]);
});

it('swaps two reservations, and doing it twice changes nothing', function (): void {
    [$first, $second] = $this->openVenue(2);
    $lia = $this->reserve('20:00', 2, [$first]);
    $bento = $this->reserve('20:00', 2, [$second]);
    $swap = [$lia->id => [$second], $bento->id => [$first]];

    reservations()->rearrange($swap);
    reservations()->rearrange($swap);

    expect(array_keys($this->heldSlots($lia->id)))->toBe([$second])
        ->and(array_keys($this->heldSlots($bento->id)))->toBe([$first])
        ->and($lia->refresh()->table_label)->toBe('2');
});

it('seats a group without reservation and names the reservation in the way', function (): void {
    [$first] = $this->openVenue(2);
    $this->reserve('20:00', 2, [$first]);
    $this->at('19:00');

    expect(fn () => reservations()->walkIn(2, [$first]))->toThrow(BookingException::class, 'reserva às 20:00')
        ->and(Reservation::query()->count())->toBe(1);

    $this->at('18:20');
    $walkIn = reservations()->walkIn(2, [$first], 'Bento');
    expect($walkIn->source)->toBe('walk_in')
        ->and($walkIn->business_date)->toBe(TestCase::FRIDAY)
        ->and($walkIn->seated_at)->toBe(now()->getTimestamp())
        ->and(current($this->heldSlots($walkIn->id)))->toHaveCount(6)
        ->and(fn () => reservations()->walkIn(2, [$first]))->toThrow(BookingException::class, 'Mesa 1 ainda ocupada');
});

it('refuses to seat or to take a table whose group ran over, even with the clock stopped', function (): void {
    [$first, $second] = $this->openVenue(2);
    $late = $this->reserve('18:00', 2, [$first]);
    $this->at('18:00');
    reservations()->seat($late->id);
    $next = $this->reserve('20:00', 2, [$first]);
    $seated = $this->reserve('19:00', 2, [$second]);
    $this->at('19:45');
    reservations()->seat($seated->id);

    expect(fn () => reservations()->seat($next->id))->toThrow(BookingException::class, 'Mesa 1 ainda ocupada: libere ou mova.')
        ->and(fn () => reservations()->walkIn(2, [$first]))->toThrow(BookingException::class, 'ainda ocupada')
        ->and(fn () => reservations()->move($seated->id, [$first]))->toThrow(BookingException::class, 'ainda ocupada')
        ->and($next->refresh()->status)->toBe(ReservationStatus::Booked)
        ->and(seatedAt())->toBe([$late->id, $seated->id]);
});

it('lets the reception book by phone beyond the link rules', function (): void {
    [$first, $second] = $this->openVenue(2);
    $this->combine([$first, $second], 7, 12);
    $this->at('19:50');

    expect(fn () => $this->reserve('20:00', 2, source: 'public'))->toThrow(BookingException::class)
        ->and($this->reserve('20:00', 12)->table_label)->toBe('1+2')
        ->and(fn () => $this->reserve('19:30'))->toThrow(BookingException::class, 'não está disponível');
});

it('refuses a table that does not fit the group chosen by the reception', function (): void {
    [$first] = $this->openVenue();

    expect(fn () => $this->reserve('20:00', 7, [$first]))->toThrow(BookingException::class, 'recebe até 6 pessoas');
});

it('marks an absence only after the time and frees the table', function (): void {
    $this->openVenue();
    $reservation = $this->reserve('20:00');
    expect(fn () => reservations()->noShow($reservation->id))->toThrow(BookingException::class, '20:00');

    $this->at('20:05');
    reservations()->noShow($reservation->id);

    expect($reservation->refresh()->status)->toBe(ReservationStatus::NoShow)
        ->and($reservation->no_show_at)->toBe(now()->getTimestamp())
        ->and($this->heldSlots($reservation->id))->toBe([]);
});

it('does not seat a reservation whose whole time is gone', function (): void {
    $this->openVenue();
    $reservation = $this->reserve('18:00');
    $this->at('19:30');

    expect(fn () => reservations()->seat($reservation->id))->toThrow(BookingException::class, 'já passou')
        ->and(seatedAt())->toBe([null]);
});
