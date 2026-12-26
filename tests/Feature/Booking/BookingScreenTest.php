<?php

declare(strict_types=1);

use App\Domain\ReservationStatus;
use App\Livewire\Booking\Form;
use App\Livewire\Booking\Show;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

function filledForm(int $slot): Testable
{
    return Livewire::test(Form::class)
        ->set('date', TestCase::FRIDAY)
        ->set('partySize', 2)
        ->set('startSlot', $slot)
        ->set('guestName', 'Lia Ferro')
        ->set('guestEmail', 'lia.ferro@example.test');
}

it('books and leads to the reservation page', function (): void {
    $this->openVenue();

    $form = filledForm($this->slot('2026-11-13 20:00'))->call('confirm');

    $reservation = Reservation::query()->firstOrFail();
    $address = route('booking.show', ['token' => $reservation->token_encrypted]);
    $form->assertHasNoErrors()->assertRedirect($address);
    $this->get($address)
        ->assertOk()
        ->assertSee(['Lia Ferro', '20:00', 'Confirmada'])
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('leads a repeated submission to the same page', function (): void {
    $this->openVenue(2);
    $form = filledForm($this->slot('2026-11-13 20:00'));

    $form->call('confirm');
    $form->call('confirm');

    expect(Reservation::query()->count())->toBe(1);
    $form->assertRedirect(route('booking.show', ['token' => Reservation::query()->firstOrFail()->token_encrypted]));
});

it('refuses tampered submissions', function (string $property, mixed $value): void {
    $this->openVenue();

    filledForm($this->slot('2026-11-13 20:00'))->set($property, $value)->set('startSlot', $property === 'startSlot' ? $value : $this->slot('2026-11-13 20:00'))
        ->call('confirm')
        ->assertHasErrors()
        ->assertNoRedirect();

    expect(Reservation::query()->count())->toBe(0);
})->with([
    'start outside the period' => ['startSlot', 1],
    'start as text' => ['startSlot', 'agora'],
    'no guests' => ['partySize', 0],
    'too many guests' => ['partySize', 500],
    'text as guests' => ['partySize', 'muitas'],
    'broken date' => ['date', "2026-11-13' or 1=1"],
    'no name' => ['guestName', '   '],
    'broken email' => ['guestEmail', 'lia'],
]);

it('keeps the chosen time when it still serves the new choice', function (): void {
    $this->openVenue();
    $slot = $this->slot('2026-11-13 20:00');

    filledForm($slot)->set('partySize', 3)->assertSet('startSlot', $slot)
        ->set('date', '2026-11-14')->assertSet('startSlot', null);
});

it('says in words when there is no table left', function (): void {
    $this->openVenue();
    filledForm($this->slot('2026-11-13 20:00'))->call('confirm');

    Livewire::test(Form::class)->set('date', TestCase::FRIDAY)->assertSee('18:30')->assertDontSee('20:30');
    Livewire::test(Form::class)->set('partySize', 8)->assertSee(['Nenhum horário livre', 'Ver o dia seguinte'])
        ->call('showNextDay')->assertSet('date', '2026-11-14');
});

it('answers a wrong link like any missing page and then limits the attempts', function (): void {
    $this->openVenue();
    filledForm($this->slot('2026-11-13 20:00'))->call('confirm');
    $address = route('booking.show', ['token' => Reservation::query()->firstOrFail()->token_encrypted]);
    config(['seatline.limits.wrong_link_per_hour' => 2]);
    $withoutNonce = fn (string $html): string => (string) preg_replace('/nonce="[^"]+"|data-csrf="[^"]*"/', '', $html);

    $missing = $this->get('/pagina-que-nao-existe')->assertNotFound()->assertSee('Esta página não existe')->getContent();
    $wrong = $this->get('/reserva/segredo-errado')->assertNotFound()->getContent();
    expect($withoutNonce((string) $wrong))->toBe($withoutNonce((string) $missing));

    $this->get('/reserva/outro-errado')->assertNotFound();
    $this->get('/reserva/mais-um-errado')->assertTooManyRequests()->assertSee('Muitas tentativas');
    $this->get($address)->assertOk();
});

it('opens without a house and without periods', function (): void {
    $this->get('/reservar')->assertOk()->assertSee('ainda não abriu reservas');

    Venue::factory()->create();
    $this->get('/reservar')->assertSee(['Casa Lamparim', 'ainda não abriu reservas', 'ligue para a casa']);
});

it('drops the submission of a robot that fills the hidden field', function (): void {
    $this->openVenue();

    filledForm($this->slot('2026-11-13 20:00'))->set('website', 'https://example.test')->call('confirm')->assertHasErrors('startSlot')->assertNoRedirect();

    expect(Reservation::query()->count())->toBe(0);
});

it('says that the time sold out while the client was choosing', function (): void {
    $this->openVenue();
    $form = filledForm($this->slot('2026-11-13 20:00'));
    $this->reserve('20:00');

    $form->call('confirm')->assertHasErrors('startSlot')->assertSee('Escolha outro')->assertNoRedirect();
});

it('tells the two 01:15 of the night the clock goes back apart', function (): void {
    $this->openVenue();
    Venue::query()->update(['timezone' => 'America/New_York', 'offer_interval_minutes' => 15]);
    ServicePeriod::query()->update(['closes_at' => 180, 'last_seating_minutes' => 60]);
    $this->travelTo(Carbon::parse('2026-10-31 18:00', 'America/New_York')->utc());

    Livewire::test(Form::class)->assertSeeInOrder(['01:15', 'antes de o relógio voltar', '01:15', 'depois de o relógio voltar']);
});

it('cancels by the link until the deadline and then shows the phone', function (): void {
    $this->openVenue(2);
    $first = $this->reserve('20:00');
    $second = $this->reserve('20:00');
    $address = fn (Reservation $reservation): string => (string) $reservation->token_encrypted;

    Livewire::test(Show::class, ['token' => $address($first)])->assertSee('Cancelar reserva')->call('cancel')->assertSee(['Reserva cancelada', 'Fazer outra reserva']);

    $late = Livewire::test(Show::class, ['token' => $address($second)]);
    $this->at('19:30');
    $late->call('cancel')->assertSee(['ligue para a casa', '(00) 0000-0000'])->assertDontSee('Cancelar reserva');
    expect($second->refresh()->status)->toBe(ReservationStatus::Booked);
});

it('writes the calendar day and the service day after midnight', function (): void {
    $this->openVenue();
    ServicePeriod::query()->update(['last_seating_minutes' => 30]);
    $reservation = app(ReservationService::class)->book(new BookingData(TestCase::FRIDAY, $this->slot('2026-11-14 00:30'), 2, 'Lia Ferro'));

    $this->get(route('booking.show', ['token' => $reservation->token_encrypted]))->assertSee(['00:30', 'sábado, 14 de novembro', 'noite de sexta-feira']);
});

it('sends a policy without inline script or style', function (): void {
    $policy = (string) $this->get('/reservar')->headers->get('Content-Security-Policy');

    expect($policy)->toContain("script-src 'self' 'nonce-", "style-src 'self' 'nonce-", "frame-ancestors 'none'")->not->toContain('unsafe');
});
