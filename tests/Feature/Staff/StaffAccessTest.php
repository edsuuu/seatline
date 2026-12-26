<?php

declare(strict_types=1);

use App\Livewire\Staff\FloorEditor;
use App\Livewire\Staff\FloorView;
use App\Livewire\Staff\Login;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\User;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Tests\TestCase;

it('asks for a login before showing the floor', function (): void {
    $this->get('/painel')->assertRedirect('/painel/entrar');
});

it('lets staff in with the right password and limits wrong ones', function (): void {
    $user = User::factory()->create(['password' => 'uma senha de teste']);

    foreach (range(1, 5) as $attempt) {
        Livewire::test(Login::class)->set('email', $user->email)->set('password', "errada {$attempt}")->call('login')->assertSee('não conferem');
    }
    Livewire::test(Login::class)->set('email', $user->email)->set('password', 'uma senha de teste')->call('login')->assertSee('Muitas tentativas');
    $this->assertGuest();

    $this->travel(61)->seconds();
    Livewire::test(Login::class)->set('email', $user->email)->set('password', 'uma senha de teste')->call('login')->assertRedirect('/painel');
    $this->assertAuthenticatedAs($user);
});

it('gives the venue settings only to managers', function (): void {
    expect(User::factory()->make(['role' => 'manager'])->can('manage-venue'))->toBeTrue()
        ->and(User::factory()->make(['role' => 'host'])->can('manage-venue'))->toBeFalse();
});

it('seats a group and frees the table from the floor', function (): void {
    $this->openVenue();
    app(ReservationService::class)->book(new BookingData(TestCase::FRIDAY, $this->slot('2026-11-13 23:30'), 5, 'Lia Ferro'));
    $id = Reservation::query()->firstOrFail()->id;
    $this->travelTo($this->localTime('2026-11-13 23:35'));

    $floor = Livewire::actingAs(User::factory()->create())->test(FloorView::class)->assertSee('23:30, reserva atrasada');
    $floor->call('seat', $id)->assertSee('Grupo na mesa.')->assertSee('0 min ocupada');

    $this->travelTo($this->localTime('2026-11-14 00:40'));
    $floor->call('select', DiningTable::query()->firstOrFail()->id)->assertSee(['Lia Ferro', '65 min ocupada']);

    $floor->call('seat', $id)->assertSee('Esta reserva mudou');
    $floor->call('release', $id)->assertSee('Mesa liberada.')->assertSee('livre');
});

it('opens the floor plan editor only to managers', function (): void {
    $this->openVenue();
    $host = User::factory()->create(['role' => 'host']);

    $this->actingAs($host)->get('/painel/planta')->assertForbidden();
    $this->actingAs($host)->get('/painel')->assertOk()->assertDontSee('Editar a planta');
    Livewire::actingAs($host)->test(FloorEditor::class)->assertForbidden();

    $this->flushSession()->actingAs(User::factory()->create(['role' => 'manager']))->get('/painel/planta')->assertOk()->assertSee('Nova mesa');
});

it('refuses an open editor once the manager loses the role', function (): void {
    [$tableId] = $this->openVenue();
    $manager = User::factory()->create(['role' => 'manager']);
    $editor = Livewire::actingAs($manager)->test(FloorEditor::class);

    $manager->update(['role' => 'host']);

    $editor->call('moveTable', $tableId, 500, 500)->assertForbidden();
    expect(DiningTable::query()->findOrFail($tableId)->x)->toBe(0);
});

it('ends the open sessions when the password changes, on pages and on Livewire calls', function (string $kind): void {
    $this->openVenue();
    $user = User::factory()->create(['password' => 'uma senha de teste']);
    Auth::login($user);
    $page = $this->get('/painel')->assertOk();
    preg_match('/wire:snapshot="([^"]+)"/', (string) $page->getContent(), $found);
    $ask = function () use ($kind, $found): TestResponse {
        Auth::forgetGuards();

        return $kind === 'page' ? $this->get('/painel') : $this->postJson(
            app(HandleRequests::class)->getUpdateUri(),
            ['components' => [['snapshot' => html_entity_decode($found[1]), 'updates' => [], 'calls' => [['method' => 'toggleDoor', 'params' => [], 'metadata' => []]]]]],
            ['X-Livewire' => '1', 'Accept' => '*/*'],
        );
    };
    $ask()->assertOk();

    $this->artisan('seatline:user')
        ->expectsQuestion('E-mail', $user->email)
        ->expectsQuestion('Nome', $user->name)
        ->expectsQuestion('Papel', $user->role)
        ->expectsQuestion('Senha (mínimo de 12 caracteres)', 'outra senha de teste')
        ->expectsQuestion('Repita a senha', 'outra senha de teste')
        ->assertSuccessful();

    $ask()->assertRedirect('/painel/entrar');
    $this->assertGuest();
})->with(['page', 'livewire']);

it('leaves the panel', function (): void {
    $this->actingAs(User::factory()->create())->post('/painel/sair')->assertRedirect('/painel/entrar');
    $this->assertGuest();
});
