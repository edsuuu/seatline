<?php

declare(strict_types=1);

use App\Domain\ReservationStatus;
use App\Livewire\Staff\ReservationForm;
use App\Livewire\Staff\ReservationsView;
use App\Models\Reservation;
use App\Models\User;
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
