<?php

declare(strict_types=1);

use App\Exceptions\BookingException;
use App\Livewire\Booking\Form;
use App\Models\Reservation;
use App\Models\Venue;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use Livewire\Livewire;
use Tests\TestCase;

it('stops a contact at the limit of active reservations by the link', function (): void {
    $this->openVenue(4);
    $first = $this->reserve('20:00', source: 'public', email: 'Lia@Example.test');
    $this->reserve('20:00', source: 'public', email: ' lia@example.test');

    expect(fn () => $this->reserve('22:00', source: 'public', email: 'lia@example.test'))->toThrow(BookingException::class, 'já tem 2 reservas')
        ->and($this->reserve('22:00', source: 'staff', email: 'lia@example.test')->id)->toBeInt()
        ->and($this->reserve('22:00', source: 'public', email: 'bento@example.test')->id)->toBeInt();

    app(ReservationService::class)->cancel($first->id);
    expect($this->reserve('22:00', source: 'public', email: 'lia@example.test')->id)->toBeInt();
});

it('compares phones by their digits and stores only a keyed hash', function (): void {
    $this->openVenue(4);
    Venue::query()->update(['max_active_per_contact' => 1]);
    $reservation = $this->reserve('20:00', source: 'public', phone: '(00) 00000-1234');

    expect(fn () => $this->reserve('22:00', source: 'public', phone: '00 000001234'))->toThrow(BookingException::class)
        ->and($reservation->contact_hash)->not->toBe(hash('sha256', '00000001234'));
});

it('returns the repeated submission even when the contact is already at the limit', function (): void {
    $this->openVenue(2);
    Venue::query()->update(['max_active_per_contact' => 1]);
    $data = new BookingData(TestCase::FRIDAY, $this->slot('2026-11-13 20:00'), 2, 'Lia Ferro', 'lia@example.test', idempotencyKey: 'form-1');

    $first = app(ReservationService::class)->book($data);

    expect(app(ReservationService::class)->book($data)->id)->toBe($first->id);
});

it('limits the attempts of an address and says why', function (): void {
    $this->openVenue(4);
    config(['seatline.limits.booking_per_hour' => 2]);
    $confirm = fn (int $number) => Livewire::test(Form::class)
        ->set('date', TestCase::FRIDAY)
        ->set('startSlot', $this->slot('2026-11-13 20:00'))
        ->set('guestName', 'Lia Ferro')
        ->set('guestEmail', "lia{$number}@example.test")
        ->call('confirm');

    $confirm(1)->assertHasNoErrors();
    $confirm(2)->assertHasNoErrors();
    $confirm(3)->assertHasErrors('startSlot')->assertSee('Muitas tentativas');
    expect(Reservation::query()->count())->toBe(2);

    $this->travel(61)->minutes();
    config(['seatline.limits.booking_per_hour' => 2]);
    $confirm(4)->assertHasNoErrors();
});
