<?php

declare(strict_types=1);

use App\Domain\ReservationStatus;
use App\Livewire\Staff\FloorView;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Venue;
use App\Services\Booking\ReservationService;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function liveFloor(): Testable
{
    return Livewire::actingAs(User::factory()->create())->test(FloorView::class);
}

it('refuses to seat on a table that is still taken and says what to do', function (): void {
    [$tableId] = $this->openVenue();
    $this->at('18:00');
    app(ReservationService::class)->walkIn(2, [$tableId]);
    $coming = $this->reserve('20:00');
    $this->at('20:00');

    liveFloor()->call('select', $tableId)->call('seat', $coming->id)->assertSee('Mesa 1 ainda ocupada: libere ou mova');

    expect($coming->refresh()->status)->toBe(ReservationStatus::Booked);
});

it('refuses a table someone has just taken', function (): void {
    [$first, $second, $third] = $this->openVenue(3);
    $this->at('19:00');
    $moved = $this->reserve('20:00', tableIds: [$first]);
    $floor = liveFloor()->call('select', $first);
    $this->reserve('20:00', tableIds: [$second]);

    $floor->call('move', $moved->id, (string) $second)->assertSee('A mesa acabou de ser ocupada. Escolha outra.');
    expect(array_keys($this->heldSlots($moved->id)))->toBe([$first]);

    $floor->call('select', $third);
    app(ReservationService::class)->walkIn(2, [$third]);
    $floor->call('seatWalkIn')->assertSee('Mesa 3 ainda ocupada: libere ou mova.');
    expect(Reservation::query()->count())->toBe(3);
});

it('warns that the seated group runs into the next reservation and moves it', function (): void {
    [$first, $second] = $this->openVenue(2);
    $seated = $this->reserve('18:00', tableIds: [$first]);
    $coming = $this->reserve('20:00', tableIds: [$first]);
    $this->at('18:00');
    app(ReservationService::class)->seat($seated->id);
    $this->at('19:50');

    liveFloor()->assertSee(['passou do previsto', 'chega às 20:00', 'Mover a reserva de Lia Ferro para a mesa 2'])
        ->call('move', $coming->id, (string) $second)
        ->assertSee('Reserva movida para a mesa 2.')
        ->assertDontSee('passou do previsto, e');

    expect(array_keys($this->heldSlots($coming->id)))->toBe([$second]);
});

it('frees a table after the service day turned', function (string $time, string $sign): void {
    [$tableId] = $this->openVenue();
    $last = $this->reserve('23:30', 5);
    $this->at('23:35');
    app(ReservationService::class)->seat($last->id);
    $this->travelTo($this->localTime($time));

    liveFloor()->call('select', $tableId)->assertSee([$sign, 'Liberar mesa'])->assertDontSee('Sentar sem reserva')
        ->call('release', $last->id)->assertSee(['Mesa liberada.', 'Sentar sem reserva']);

    expect($last->refresh()->status)->toBe(ReservationStatus::Completed)
        ->and(DiningTable::query()->sole()->seated_reservation_id)->toBeNull();
})->with([
    'depois do fechamento' => ['2026-11-14 01:05', '90 min ocupada'],
    'na noite seguinte' => ['2026-11-14 20:01', '+18h31 do previsto'],
]);

it('refuses a broken or empty destination', function (string $tableIds): void {
    $this->openVenue();
    $reservation = $this->reserve('20:00');

    liveFloor()->call('move', $reservation->id, $tableIds)->assertSee('Escolha para onde mover.');
})->with(['', '1;drop', '1,2,3,4,5', '-1']);

it('changes the party, cancels and marks a no-show from the table card', function (): void {
    $tableIds = $this->openVenue(3);
    $resized = $this->reserve('20:00', tableIds: [$tableIds[0]]);
    $cancelled = $this->reserve('20:00', tableIds: [$tableIds[1]]);
    $missed = $this->reserve('19:00', tableIds: [$tableIds[2]]);
    $this->at('19:30');

    $floor = liveFloor()->call('select', $tableIds[0])->assertSee(['Mesa 1', 'Lia Ferro', '2 pessoas'])
        ->set('newPartySize', 4)->call('resize', $resized->id)->assertSee('4 pessoas');
    $floor->call('cancel', $cancelled->id)->assertSee('Reserva cancelada.');
    $floor->call('select', $tableIds[2])->assertSee('atrasada')->call('noShow', $missed->id)->assertSee('Falta marcada');

    expect($resized->refresh()->party_size)->toBe(4)
        ->and($cancelled->refresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and($missed->refresh()->status)->toBe(ReservationStatus::NoShow);
});

it('gives every table an accessible name with its state', function (): void {
    $tableIds = $this->openVenue(3);
    DiningTable::query()->whereKey($tableIds[2])->update(['is_active' => false]);
    $this->reserve('20:00', tableIds: [$tableIds[0]]);

    liveFloor()->assertSeeHtml([
        'aria-label="Mesa 1, 20:00, reservada, até 6 lugares"',
        'aria-label="Mesa 2, livre, até 6 lugares"',
        'aria-label="Mesa 3, fora de uso, até 6 lugares"',
    ]);
});

it('draws a joined reservation as one group', function (): void {
    $tableIds = $this->openVenue(2);
    $this->combine($tableIds, 7, 12);
    $reservation = $this->reserve('20:00', 8);

    liveFloor()->assertSeeHtml('data-reservation-id="'.$reservation->id.'" data-from="'.$tableIds[0].'" data-to="'.$tableIds[1].'"');
});

it('sends the held quarters of the night, so the clock can show any hour', function (): void {
    [$tableId] = $this->openVenue();
    $reservation = $this->reserve('20:00');
    $start = $this->slot('2026-11-13 20:00');

    $floor = liveFloor();

    expect($floor->viewData('tables')[0]['holdsJson'])
        ->toBe(json_encode([[$start, $start + $reservation->slot_count, $reservation->id, true, '20:00']], JSON_THROW_ON_ERROR))
        ->and($floor->viewData('clock')['opens'])->toBe($this->localTime('2026-11-13 18:00')->getTimestamp())
        ->and($floor->viewData('clock')['last'])->toBe(420);
});

it('says since when the scheduler is stopped, only after three minutes', function (): void {
    $this->openVenue();
    Venue::query()->update(['last_tick_at' => $this->localTime('2026-11-13 19:00')->getTimestamp()]);

    $this->at('19:03');
    liveFloor()->assertDontSee('O relógio do sistema');
    $this->at('19:04');
    liveFloor()->assertSee('O relógio do sistema parou às 19:00');
});

it('sums up the warnings in one line that opens on demand and closes after the move', function (): void {
    [$first, $second] = $this->openVenue(2);
    Venue::query()->update(['last_tick_at' => $this->localTime('2026-11-13 19:50')->getTimestamp()]);
    $seated = $this->reserve('18:00', tableIds: [$first]);
    $coming = $this->reserve('20:00', tableIds: [$first]);
    $this->at('18:00');
    app(ReservationService::class)->seat($seated->id);

    $this->at('19:50');
    $floor = liveFloor();
    expect($floor->viewData('alertLabel'))->toBe('Mesa 1 passou do previsto');
    $floor->assertSeeHtml('aria-expanded="false" aria-controls="alerts"')
        ->call('toggleAlerts')->assertSeeHtml('aria-expanded="true" aria-controls="alerts"')
        ->call('move', $coming->id, (string) $second)->assertDontSeeHtml('aria-controls="alerts"')->assertSet('isAlertOpen', false);
    expect($floor->viewData('alertLabel'))->toBeNull();

    $this->at('19:54');
    expect(liveFloor()->viewData('alertLabel'))->toBe('O relógio do sistema parou às 19:50');
    app(ReservationService::class)->move($coming->id, [$first]);
    expect(liveFloor()->viewData('alertLabel'))->toBe('2 avisos no salão');
});

it('opens without a house, without tables and with a broken address', function (): void {
    $this->actingAs(User::factory()->create());
    $this->get('/painel')->assertOk()->assertSee('seatline:install');

    Venue::factory()->create();
    $this->get('/painel')->assertOk()->assertSee(['O salão ainda não tem mesas', 'Peça a um gerente', 'A casa não abre hoje']);
    $this->get('/painel?mesa=abc')->assertOk();
    $this->get('/painel?mesa=999')->assertOk()->assertSee('Na porta');
});
