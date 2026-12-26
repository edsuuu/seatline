<?php

declare(strict_types=1);

use App\Domain\ReservationStatus;
use App\Livewire\Staff\ReservationForm;
use App\Livewire\Staff\ReservationsView;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Booking\ReservationService;
use Livewire\Livewire;

beforeEach(fn () => $this->actingAs(User::factory()->create()));

it('lists the day with the state filter and the past no-shows of the contact', function (): void {
    $tableIds = $this->openVenue(2);
    $this->reserve('20:00', tableIds: [$tableIds[0]], email: 'lia.ferro@example.test');
    $other = $this->reserve('21:00', tableIds: [$tableIds[1]], phone: '(00) 00000-0001');
    Reservation::factory()->create(['status' => 'no_show', 'contact_hash' => Reservation::contactHash('lia.ferro@example.test', null)]);

    $view = Livewire::test(ReservationsView::class)->assertSee(['20:00', '21:00', 'Já faltou 1 vez'])->assertDontSee('Já faltou 2');
    $view->call('cancel', $other->id)->assertSee('Reserva cancelada.');
    $view->call('filter', 'cancelled')->assertSee('21:00')->assertDontSee('Já faltou');

    expect($view->viewData('rows'))->toHaveCount(1)
        ->and($view->viewData('total'))->toBe(2)
        ->and($other->refresh()->status)->toBe(ReservationStatus::Cancelled);
});

it('opens another day and falls back to today on a broken date', function (): void {
    $this->openVenue();
    $this->reserve('20:00');

    Livewire::test(ReservationsView::class, ['date' => ''])->set('date', '2026-11-14')->assertSee(['sábado, 14 de novembro', 'Nenhuma reserva neste dia'])
        ->set('date', 'amanhã')->assertSet('date', '2026-11-13')->assertSee('20:00');
});

it('moves and resizes a reservation of another day from its own row', function (): void {
    [$first, $second] = $this->openVenue(2);
    DiningTable::query()->whereKey($first)->update(['max_seats' => 2]);
    $this->travelTo($this->localTime('2026-11-09 17:00'));
    $reservation = $this->reserve('20:00', tableIds: [$first]);
    $view = Livewire::test(ReservationsView::class)->set('date', '2026-11-13')->assertSee('Alterar')->assertDontSee('Mover para');

    $view->call('toggle', $reservation->id)->assertSee(['Mover para', 'Mesa 2, até 6 lugares'])->assertDontSee('Mesa 1, até 2 lugares');
    $view->call('move', $reservation->id)->assertSee('Escolha para onde mover.');
    $view->set('newPartySize', 5)->call('resize', $reservation->id)->assertSee('Mesa 1 recebe até 2 pessoas. Mova para uma maior.');
    $view->set('moveTo', (string) $second)->call('move', $reservation->id)->assertSee('Reserva movida para a mesa 2.')->assertSet('moveTo', '');
    $view->set('newPartySize', 5)->call('resize', $reservation->id)->assertSee(['Número de pessoas mudado.', '5 pessoas']);

    expect($reservation->refresh()->only('party_size', 'table_label'))->toBe(['party_size' => 5, 'table_label' => '2'])
        ->and(array_keys($this->heldSlots($reservation->id)))->toBe([$second]);

    $view->call('toggle', $reservation->id)->assertDontSee('Mover para');
});

it('offers the change only to who is still to come', function (): void {
    $tableIds = $this->openVenue(4);
    $service = app(ReservationService::class);
    [$seated, $late, $coming, $cancelled] = array_map(
        fn (string $time, int $index): Reservation => $this->reserve($time, tableIds: [$tableIds[$index]]),
        ['19:00', '19:00', '21:00', '21:00'],
        [0, 1, 2, 3],
    );
    $service->cancel($cancelled->id);
    $this->at('19:20');
    $service->seat($seated->id);

    $view = Livewire::test(ReservationsView::class);
    $changeable = fn (): array => array_column(array_filter($view->viewData('rows'), fn (array $row): bool => $row['canChange']), 'id');
    expect($changeable())->toBe([$late->id, $coming->id]);
    $view->call('toggle', $seated->id)->assertDontSee('Mover para');

    // A permanência das duas já acabou: mover não faz mais sentido, cancelar ainda sim.
    $this->travelTo($this->localTime('2026-11-14 17:00'));
    $view->set('date', '2026-11-13');
    expect($changeable())->toBe([]);
});

it('links to the table a group of the night before is still using', function (): void {
    [$tableId] = $this->openVenue();
    $last = $this->reserve('23:30');
    $this->at('23:35');
    app(ReservationService::class)->seat($last->id);
    $this->travelTo($this->localTime('2026-11-14 01:05'));

    $view = Livewire::test(ReservationsView::class)->assertSee('Nenhuma reserva neste dia')->set('date', '2026-11-13');
    expect($view->viewData('rows')[0]['tableId'])->toBe($tableId);

    app(ReservationService::class)->release($last->id);
    expect($view->refresh()->viewData('rows')[0]['tableId'])->toBeNull();
});

it('takes a party above the link maximum at the table the staff picks', function (): void {
    $tableIds = $this->openVenue(2);
    $this->combine($tableIds, 7, 14);

    Livewire::test(ReservationForm::class)
        ->set('partySize', 12)
        ->set('startSlot', $this->slot('2026-11-13 20:00'))
        ->set('tableIds', implode(',', $tableIds))
        ->set('guestName', 'Lia Ferro')
        ->set('notes', 'Aniversário')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee(['Reserva de Lia Ferro anotada', '12 pessoas', 'mesa 1+2', '/reserva/']);

    expect(Reservation::query()->sole()->only('source', 'party_size', 'notes'))->toBe(['source' => 'staff', 'party_size' => 12, 'notes' => 'Aniversário']);
});

it('refuses a table taken in the meantime and keeps what was typed', function (): void {
    $tableIds = $this->openVenue(2);
    $form = Livewire::test(ReservationForm::class)
        ->set('startSlot', $this->slot('2026-11-13 20:00'))
        ->set('tableIds', (string) $tableIds[0])
        ->set('guestName', 'Lia Ferro');
    $this->reserve('20:00', tableIds: [$tableIds[0]]);

    $form->call('save')->assertHasErrors('startSlot')->assertSet('guestName', 'Lia Ferro');

    expect(Reservation::query()->count())->toBe(1);
});
