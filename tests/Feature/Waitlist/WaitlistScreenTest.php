<?php

declare(strict_types=1);

use App\Domain\WaitlistStatus;
use App\Livewire\Waitlist\Join;
use App\Livewire\Waitlist\Show;
use App\Models\Reservation;
use App\Models\WaitlistEntry;
use App\Services\Booking\ReservationService;
use App\Services\Waitlist\JoinData;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

function waiting(int $partySize = 2, string $name = 'Bento Prado'): WaitlistEntry
{
    return app(WaitlistService::class)->join(new JoinData($name, $partySize))->refresh();
}

/**
 * O que o navegador faz ao abrir a entrada da fila: a página traz o estado que a ação manda de volta.
 */
function openJoin(TestCase $test): string
{
    preg_match('/wire:snapshot="([^"]+)"/', (string) $test->get('/fila')->assertOk()->getContent(), $snapshot);

    return html_entity_decode($snapshot[1]);
}

/**
 * O envio pela rota de verdade do Livewire, com sessão e limites.
 *
 * @param  array<string, mixed>  $values
 */
function sendJoin(TestCase $test, string $snapshot, array $values): TestResponse
{
    return $test->withHeaders(['X-Livewire' => '1'])->postJson(Livewire::getUpdateUri(), ['components' => [[
        'snapshot' => $snapshot,
        'updates' => $values,
        'calls' => [['method' => 'join', 'params' => [], 'metadata' => []]],
    ]]])->assertOk();
}

it('lets forty groups join from the same address in one hour, each reading its own page', function (): void {
    $this->openVenue(3);
    $addresses = [];

    foreach (range(1, 40) as $number) {
        $addresses[$number] = sendJoin($this, openJoin($this), ['guestName' => "Grupo {$number}", 'partySize' => 2])->json('components.0.effects.redirect');
        $this->travel(80)->seconds();
    }

    expect(WaitlistEntry::query()->count())->toBe(40)->and(array_unique($addresses))->toHaveCount(40);
    foreach (range(1, 5) as $_) {
        foreach ($addresses as $number => $address) {
            $this->get($address)->assertOk()->assertSee(["Grupo {$number}", 'Posição '.$number], false);
        }
    }
});

it('joins once even when the same form is sent twice', function (): void {
    $this->openVenue();
    $form = openJoin($this);
    $values = ['guestName' => ' Bento Prado ', 'partySize' => '3'];

    $first = sendJoin($this, $form, $values)->json('components.0.effects.redirect');
    $second = sendJoin($this, $form, $values)->json('components.0.effects.redirect');

    $entry = WaitlistEntry::query()->firstOrFail();
    expect([$first, $second])->toBe([$entry->address(), $entry->address()]);
    expect(WaitlistEntry::query()->count())->toBe(1)
        ->and($entry->only(['guest_name', 'party_size', 'source']))->toBe(['guest_name' => 'Bento Prado', 'party_size' => 3, 'source' => 'door']);
});

it('explains what is wrong and lets the group try again', function (): void {
    $this->openVenue();

    Livewire::test(Join::class)->call('join')->assertSee('Diga seu nome');
    Livewire::test(Join::class)->set('guestName', 'Bento')->set('website', 'https://example.test')->call('join')->assertHasErrors('partySize');
    Livewire::test(Join::class)->set('guestName', 'Bento')->set('guestEmail', 'bento')->call('join')->assertSee('Confira o e-mail.');
    expect(WaitlistEntry::query()->count())->toBe(0);

    // Ninguém recebe 9: a recusa não pode gastar a chave do envio, e o mesmo formulário entra com 2.
    $form = openJoin($this);
    expect(sendJoin($this, $form, ['guestName' => 'Bento', 'partySize' => 9])->json('components.0.effects.html'))->toContain('partySize-error');
    expect(sendJoin($this, $form, ['guestName' => 'Bento', 'partySize' => 2])->json('components.0.effects.redirect'))->toBeString();
});

it('has nothing to join before the house has tables', function (): void {
    $this->get('/fila')->assertOk()->assertSee('A fila ainda não abriu')->assertDontSee('Seu nome');
});

it('shows the place, a range and why a smaller group may go first', function (): void {
    $this->openVenue();
    $this->reserve('19:00');
    $this->at('19:00');
    app(ReservationService::class)->seat(Reservation::query()->firstOrFail()->id);
    waiting();
    $entry = waiting(4);

    $html = (string) $this->get($entry->address())->assertOk()->assertSee('Posição 2')->assertSee('grupo menor pode ser chamado antes')
        ->assertSee('estimativa inicial')->assertSee('Atualizar')->getContent();

    expect(strip_tags($html))->toMatch('/\d+ a \d+ min/')->and(substr_count($html, 'class="chair"'))->toBe(4);
});

it('turns into a ready table with the minutes left, then says the time is over', function (): void {
    [$tableId] = $this->openVenue();
    $entry = waiting();
    $page = Livewire::test(Show::class, ['token' => $entry->token_encrypted])->assertSee('Sua posição na fila');

    app(WaitlistService::class)->call($entry->id, [$tableId]);
    $page->call('$refresh')->assertSee('Sua mesa está pronta')->assertSee('Faltam 10 minutos')->assertSee('Guardada até 17:10');

    $this->travel(541)->seconds();
    $page->call('$refresh')->assertSee('Falta 1 minuto');
    $this->travel(60)->seconds();
    $page->call('$refresh')->assertSee('O tempo da chamada acabou')->assertSee('Fale agora com a recepção');

    app(WaitlistService::class)->expireCalls();
    $page->call('$refresh')->assertSee('A chamada venceu')->assertSee('Entrar na fila de novo')->assertDontSeeHtml('wire:poll');
});

it('leaves the queue by the link and frees the table of a call', function (): void {
    [$tableId] = $this->openVenue();
    $entry = waiting();
    app(WaitlistService::class)->call($entry->id, [$tableId]);

    Livewire::test(Show::class, ['token' => $entry->token_encrypted])->call('leave')->assertSee('Você saiu da fila')->assertDontSee('Sair da fila');

    expect($entry->refresh()->status)->toBe(WaitlistStatus::Left)->and($this->heldSlots((int) $entry->reservation_id))->toBe([]);
});

it('answers a wrong link like a page that does not exist, out of search and without a referrer', function (): void {
    $this->openVenue();
    $entry = waiting();

    foreach (['/fila/'.str_repeat('a', 43), '/fila/x', '/nao-existe'] as $address) {
        $this->get($address)->assertNotFound()->assertSee('Esta página não existe');
    }
    foreach ([$entry->address(), '/fila/x'] as $address) {
        $this->get($address)->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer');
    }
});

it('stops guessing of links without blocking the right one', function (): void {
    $this->openVenue();
    $entry = waiting();
    config(['seatline.limits.wrong_link_per_hour' => 3]);

    foreach (range(1, 3) as $number) {
        $this->get("/fila/errado{$number}")->assertNotFound();
    }

    $this->get('/fila/errado4')->assertStatus(429);
    $this->get($entry->address())->assertOk();
});
