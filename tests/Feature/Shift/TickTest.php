<?php

declare(strict_types=1);

use App\Domain\ReservationStatus;
use App\Models\Reservation;
use App\Models\Venue;
use App\Services\Booking\ReservationService;
use Illuminate\Support\Facades\DB;

it('marks the absence when the tolerance ends, once', function (): void {
    $this->openVenue();
    $reservation = $this->reserve('20:00');

    $this->at('20:14');
    $this->artisan('seatline:tick')->assertSuccessful();
    expect($reservation->refresh()->status)->toBe(ReservationStatus::Booked);

    $this->at('20:15');
    $this->artisan('seatline:tick')->expectsOutputToContain('Faltas: 1')->assertSuccessful();
    $revision = $reservation->refresh()->revision;
    $this->artisan('seatline:tick')->expectsOutputToContain('Faltas: 0')->assertSuccessful();

    expect($reservation->refresh()->status)->toBe(ReservationStatus::NoShow)
        ->and($reservation->revision)->toBe($revision)
        ->and(DB::table('table_slots')->count())->toBe(0)
        ->and(Venue::query()->firstOrFail()->last_tick_at)->toBe(now()->getTimestamp());
});

it('leaves the absence to the reception when the house prefers', function (): void {
    $this->openVenue();
    Venue::query()->update(['auto_no_show' => false]);
    $reservation = $this->reserve('20:00');
    $this->at('21:00');

    $this->artisan('seatline:tick')->assertSuccessful();

    expect($reservation->refresh()->status)->toBe(ReservationStatus::Booked);
});

it('holds the table quarter by quarter for a group that stays, until another reservation owns it', function (): void {
    $this->openVenue();
    $service = app(ReservationService::class);
    $group = $this->reserve('18:00');
    $next = $this->reserve('20:00');
    $this->at('18:00');
    $service->seat($group->id);

    $this->at('19:25');
    $this->artisan('seatline:tick')->expectsOutputToContain('estendidas: 0');
    expect(current($this->heldSlots($group->id)))->toHaveCount(6);

    $this->at('19:30');
    $this->artisan('seatline:tick')->expectsOutputToContain('estendidas: 1');
    $this->artisan('seatline:tick')->expectsOutputToContain('estendidas: 0');
    expect(current($this->heldSlots($group->id)))->toHaveCount(7);

    $this->at('20:00');
    $this->artisan('seatline:tick')->expectsOutputToContain('estendidas: 0');
    expect($group->refresh()->status)->toBe(ReservationStatus::Seated)
        ->and(current($this->heldSlots($next->id)))->toHaveCount(6);
});

it('survives a house that does not exist yet', function (): void {
    $this->artisan('seatline:tick')->assertSuccessful();
    $this->artisan('seatline:prune')->assertSuccessful();
    expect(Reservation::query()->count())->toBe(0);
});
