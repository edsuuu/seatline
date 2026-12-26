<?php

declare(strict_types=1);

use App\Livewire\Staff\Closures;
use App\Livewire\Staff\Notices;
use App\Livewire\Staff\ReportView;
use App\Livewire\Staff\Settings;
use App\Models\Closure;
use App\Models\Notice;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\User;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

function manager(): User
{
    return User::factory()->create(['role' => 'manager']);
}

it('keeps closures and settings away from the front desk', function (): void {
    $this->openVenue();
    $host = User::factory()->create(['role' => 'host']);

    foreach (['/painel/reservas/bloqueios', '/painel/ajustes'] as $address) {
        $this->actingAs($host)->get($address)->assertForbidden();
    }
    Livewire::actingAs($host)->test(Closures::class)->assertForbidden();
    Livewire::actingAs($host)->test(Settings::class)->assertForbidden();

    $this->actingAs($host)->get('/painel/reservas')->assertOk()->assertDontSee('Bloqueios');
    $this->actingAs($host)->get('/painel/porta')->assertOk()->assertDontSee('Ajustes da casa')->assertSee('Código QR para entrar na fila');
});

it('refuses an open settings screen once the manager loses the role', function (): void {
    $this->openVenue();
    $user = manager();
    $settings = Livewire::actingAs($user)->test(Settings::class)->set('values.name', 'Outra casa');
    $closures = Livewire::actingAs($user)->test(Closures::class);

    $user->update(['role' => 'host']);

    $settings->call('save')->assertForbidden();
    $closures->call('save')->assertForbidden();
    expect(Venue::query()->firstOrFail()->name)->not->toBe('Outra casa')->and(Closure::query()->count())->toBe(0);
});

it('blocks a period and lists the reservations to solve', function (): void {
    $this->openVenue(2);
    $reservation = $this->reserve('20:00', email: 'lia@example.test');
    $screen = Livewire::actingAs(manager())->test(Closures::class)->assertSet('startsOn', TestCase::FRIDAY)->assertSee('Nenhum. A casa abre');

    $screen->set('endsOn', '2026-11-10')->call('save')->assertSee('não pode ser antes do começo');
    $screen->set('endsOn', TestCase::FRIDAY)->set('reason', 'Festa fechada')->call('save')
        ->assertSee('Período bloqueado.')->assertSee('1 reserva marcada no período.')->assertSee('Lia Ferro, 2 pessoas')->assertSee('lia@example.test')->assertSee('Festa fechada');
    expect($reservation->refresh()->status->value)->toBe('booked');

    $screen->call('cancel', $reservation->id)->assertSee('Reserva cancelada.')->assertSee('Nenhuma reserva marcada no período.');
    $screen->call('remove', Closure::query()->firstOrFail()->id)->assertSee('Bloqueio retirado.');
    expect(Closure::query()->count())->toBe(0);
});

it('offers only the periods that open in the chosen days', function (): void {
    $this->openVenue();
    $friday = ServicePeriod::query()->where('weekday', 5)->firstOrFail();

    Livewire::actingAs(manager())->test(Closures::class)
        ->assertSee('Jantar de sexta-feira')->assertDontSee('Jantar de sábado')
        ->set('periodId', (string) $friday->id)->set('startsOn', '2026-11-14')->assertSet('endsOn', '2026-11-14')->assertSet('periodId', '')
        ->assertSee('Jantar de sábado');
});

it('saves the house settings and refuses what makes no sense', function (): void {
    $this->openVenue();
    $screen = Livewire::actingAs(manager())->test(Settings::class);

    $screen->set('values.call_tolerance_minutes', 0)->set('values.name', ' ')->set('values.phone', 'liga aí')->call('save')
        ->assertSee(['Use um número de 1 a 60.', 'Diga o nome da casa.', 'Confira o telefone.']);
    expect(Venue::query()->firstOrFail()->call_tolerance_minutes)->toBe(10);

    $screen->set('values.call_tolerance_minutes', '5')->set('values.name', 'Casa Lamparim')->set('values.phone', '')->set('values.timezone', 'UTC')->call('save')->assertSee('Ajustes salvos.');
    $venue = Venue::query()->firstOrFail();
    expect($venue->only(['call_tolerance_minutes', 'phone', 'timezone']))->toBe(['call_tolerance_minutes' => 5, 'phone' => null, 'timezone' => 'America/Sao_Paulo']);
});

it('edits a period on every day at once without losing the reservations of it', function (): void {
    $this->openVenue();
    $reservation = $this->reserve('20:00');
    $friday = ServicePeriod::query()->where('weekday', 5)->firstOrFail();
    $screen = Livewire::actingAs(manager())->test(Settings::class)->assertSee('Todos os dias')->assertSee('18:00 às 01:00');

    $screen->call('edit', $friday->id)->assertSet('opensAt', '18:00')->assertSet('closesAt', '01:00');
    $screen->set('weekdays', ['4', '5', '6'])->set('opensAt', '19:00')->call('savePeriod')->assertSee('Turno salvo.')->assertSee('Quinta-feira, sexta-feira, sábado');

    expect(ServicePeriod::query()->pluck('opens_at', 'weekday')->all())->toBe([4 => 1140, 5 => 1140, 6 => 1140])
        ->and($friday->refresh()->opens_at)->toBe(1140)
        ->and($reservation->refresh()->service_period_id)->toBe($friday->id);
});

it('refuses periods that overlap, even across midnight and the turn of the week', function (string $opens, string $closes, array $days, ?string $clash): void {
    $this->openVenue();
    $screen = Livewire::actingAs(manager())->test(Settings::class)
        ->set('periodName', 'Outro')->set('opensAt', $opens)->set('closesAt', $closes)->set('lastSeatingMinutes', 30)->set('weekdays', $days)->call('savePeriod');

    is_null($clash) ? $screen->assertSee('Turno salvo.') : $screen->assertSee($clash);
})->with([
    'depois da meia-noite do sábado' => ['00:30', '02:00', ['0'], 'bate com o turno Jantar de sábado'],
    'entra pelo fim' => ['12:00', '18:15', ['3'], 'bate com o turno Jantar de quarta-feira'],
    'encosta sem bater' => ['12:00', '18:00', ['3'], null],
    'última reserva antes de abrir' => ['12:00', '12:30', ['3'], 'A última reserva precisa entrar depois'],
    'fora dos quartos de hora' => ['12:10', '15:00', ['3'], 'Use hora cheia'],
]);

it('removes a period and keeps the reservations', function (): void {
    $this->openVenue();
    $reservation = $this->reserve('20:00');

    Livewire::actingAs(manager())->test(Settings::class)->assertSee('Ele tem reservas marcadas (1)', false)
        ->call('removePeriod', ServicePeriod::query()->where('weekday', 2)->firstOrFail()->id)->assertSee('Nenhum turno.');

    expect(ServicePeriod::query()->count())->toBe(0)
        ->and($reservation->refresh()->status->value)->toBe('booked')
        ->and($reservation->service_period_id)->toBeNull();
});

it('measures the wait of the night and of the last thirty days with the number of cases', function (): void {
    $this->openVenue();
    $joinedAt = now()->getTimestamp();
    $entry = fn (string $date, int $waited): WaitlistEntry => WaitlistEntry::factory()->create([
        ...WaitlistEntry::newToken(), 'business_date' => $date, 'status' => 'seated', 'joined_at' => $joinedAt, 'called_at' => $joinedAt + $waited * 60,
        'quoted_low_minutes' => 10, 'quoted_high_minutes' => 30,
    ]);
    $entry(TestCase::FRIDAY, 20);
    $entry(TestCase::FRIDAY, 45);
    foreach (range(1, 10) as $day) {
        $entry('2026-11-'.str_pad((string) $day, 2, '0', STR_PAD_LEFT), 25);
    }

    Livewire::actingAs(User::factory()->create())->test(ReportView::class)
        ->assertSeeInOrder(['Esta noite', '1 de 2', 'São poucos casos', 'Últimos 30 dias', '11 de 12', '92%']);
});

it('shows the text of a notice escaped, and sends it again', function (): void {
    $this->openVenue();
    $reservation = $this->reserve('20:00', email: 'lia@example.test');
    $reservation->update(['guest_name' => '<script>alert(1)</script>']);
    $notice = Notice::query()->firstOrFail();
    $notice->update(['status' => 'failed', 'attempts' => 5, 'last_error' => 'TransportException', 'sent_at' => null]);
    Mail::fake();

    $screen = Livewire::actingAs(User::factory()->create())->test(Notices::class)
        ->assertSee('Falhou')->assertSee('lia@example.test')->assertSee('O servidor de e-mail recusou 5 vezes.')->assertDontSee('Reserva confirmada: ')
        ->call('toggle', $notice->id)->assertSee('Reserva confirmada: ')->assertSee('/reserva/')->assertDontSeeHtml('<script>alert(1)</script>');

    $screen->call('resend', $notice->id)->assertSee('Aviso enviado de novo.');
    expect($notice->refresh()->status)->toBe('sent');

    Reservation::query()->update(['status' => 'cancelled']);
    $screen->call('resend', $notice->id)->assertSee('não vale mais');
});

it('says why a group without an address got no e-mail', function (): void {
    $this->openVenue();
    $this->reserve('20:00', phone: '(00) 00000-0000');

    Livewire::actingAs(User::factory()->create())->test(Notices::class)->assertSee('Só link')->assertSee('acompanha pelo link')->assertDontSee('Reenviar')
        ->call('filter', 'failed')->assertSee('Nenhum aviso neste estado.');
});
