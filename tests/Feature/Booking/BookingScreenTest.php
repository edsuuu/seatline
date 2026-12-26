<?php

declare(strict_types=1);

use App\Livewire\Booking\Form;
use App\Models\Reservation;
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
    Livewire::test(Form::class)->set('partySize', 8)->assertSee('Nenhum horário livre');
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
});

it('sends a policy without inline script or style', function (): void {
    $policy = (string) $this->get('/reservar')->headers->get('Content-Security-Policy');

    expect($policy)->toContain("script-src 'self' 'nonce-", "style-src 'self' 'nonce-", "frame-ancestors 'none'")->not->toContain('unsafe');
});
