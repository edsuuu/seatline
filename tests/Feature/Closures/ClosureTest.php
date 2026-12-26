<?php

declare(strict_types=1);

use App\Exceptions\BookingException;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Booking\ClosureService;
use App\Services\Booking\ReservationService;
use Tests\TestCase;

it('takes a blocked period out of the offer and lists what was already booked', function (): void {
    $this->openVenue(2);
    $closures = app(ClosureService::class);
    $booked = $this->reserve('20:00');
    $cancelled = $this->reserve('20:00');
    app(ReservationService::class)->cancel($cancelled->id);
    $periodId = ServicePeriod::query()->where('weekday', 5)->firstOrFail()->id;

    $closure = $closures->create(TestCase::FRIDAY, TestCase::FRIDAY, $periodId, 'Evento');

    expect($closures->affected($closure)->modelKeys())->toBe([$booked->id])
        ->and($booked->refresh()->status->value)->toBe('booked')
        ->and(app(ReservationService::class)->starts(Venue::query()->firstOrFail(), TestCase::FRIDAY, 2))->toBe([])
        ->and(app(ReservationService::class)->starts(Venue::query()->firstOrFail(), '2026-11-14', 2))->not->toBe([])
        ->and(fn () => $this->reserve('22:00'))->toThrow(BookingException::class, 'não está disponível');

    $closures->remove($closure->id);
    expect($this->reserve('22:00')->id)->toBeInt();
});

it('blocks whole days and refuses an end before the start', function (): void {
    $this->openVenue();
    $closures = app(ClosureService::class);

    expect(fn () => $closures->create('2026-11-14', '2026-11-13'))->toThrow(BookingException::class);

    $closures->create('2026-11-10', '2026-11-20');
    expect(app(ReservationService::class)->starts(Venue::query()->firstOrFail(), '2026-11-20', 2))->toBe([]);
});
