<?php

declare(strict_types=1);

use App\Domain\WaitlistStatus;
use App\Livewire\Staff\DoorQueue;
use App\Livewire\Staff\FloorView;
use App\Models\DiningTable;
use App\Models\User;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\JoinData;
use App\Services\Waitlist\WaitlistService;
use Livewire\Livewire;

function inLine(int $partySize = 2, string $name = 'Bento Prado'): WaitlistEntry
{
    return app(WaitlistService::class)->join(new JoinData($name, $partySize))->refresh();
}

it('suggests the next group that fits and never calls by itself', function (): void {
    [$small, $large] = $this->openVenue(2);
    DiningTable::query()->whereKey($small)->update(['max_seats' => 2]);
    DiningTable::query()->whereKey($large)->update(['min_seats' => 3]);
    $first = inLine(4, 'Família Prado');
    $second = inLine(2, 'Lia Ferro');
    $third = inLine(2, 'Nando Reis Lima');

    $places = app(WaitlistService::class)->queue();
    expect(array_column($places, 'position'))->toBe([1, 2, 3])
        ->and($places[0]['suggestion']['table_ids'] ?? null)->toBe([$large])
        ->and($places[1]['suggestion']['table_ids'] ?? null)->toBe([$small])
        ->and($places[2]['suggestion'])->toBeNull();

    $floor = Livewire::actingAs(User::factory()->create())->test(FloorView::class)->call('select', $small);
    $floor->assertSee('O próximo que cabe é')->assertSee('Chamar Lia Ferro')->assertDontSee('Chamar Família Prado')->assertSee('Chamar Nando Reis Lima', false);
    expect(WaitlistEntry::query()->where('status', WaitlistStatus::Waiting)->count())->toBe(3);

    $floor->call('callGroup', $second->id, (string) $small)->assertSee('Grupo chamado.')->assertSee('Chamado da fila.')->assertDispatched('queue-changed');
    expect($second->refresh()->status)->toBe(WaitlistStatus::Called)
        ->and($first->refresh()->status)->toBe(WaitlistStatus::Waiting)
        ->and($third->refresh()->status)->toBe(WaitlistStatus::Waiting);
    $floor->assertSeeHtml('data-state="called"');

    $floor->call('undoCall', $second->id)->assertSee('Chamada desfeita');
    expect($second->refresh()->status)->toBe(WaitlistStatus::Waiting);
});

it('takes a group in, shows its code and calls, seats or removes it', function (): void {
    [$tableId] = $this->openVenue(2);
    $queue = Livewire::actingAs(User::factory()->create())->test(DoorQueue::class)->assertSee('Ninguém na fila.');

    $queue->call('toggleForm')->call('add')->assertSee('Diga o nome do grupo.');
    $queue->set('guestName', 'Lia Ferro')->set('partySize', '3')->call('add')->assertSee('Grupo na fila.')->assertSee('Código QR da página deste grupo na fila');
    $entry = WaitlistEntry::query()->firstOrFail();
    expect($entry->source)->toBe('staff');
    $queue->assertSee($entry->address());

    $queue->call('callToChosen')->assertSee('Escolha a mesa.');
    $queue->set('callTo', (string) $tableId)->call('callToChosen')->assertSee('Grupo chamado.')->assertSee('tolerância de mais 10 min');
    $queue->call('seatGroup', $entry->id)->assertSee('Grupo na mesa.');
    expect($entry->refresh()->status)->toBe(WaitlistStatus::Seated);

    $other = inLine();
    $queue->call('toggle', $other->id)->set('callTo', '99999999999')->call('callToChosen')->assertSee('Escolha a mesa.');
    $queue->call('removeGroup', $other->id)->assertSee('Grupo tirado da fila.');
    expect($other->refresh()->status)->toBe(WaitlistStatus::Removed);
    $queue->call('removeGroup', $other->id)->assertSee('Confira o estado atual');
});

it('seats a waiting group straight at the chosen table', function (): void {
    [$tableId] = $this->openVenue();
    $entry = inLine();

    Livewire::actingAs(User::factory()->create())->test(DoorQueue::class)
        ->call('toggle', $entry->id)->set('callTo', (string) $tableId)->call('seatAtChosen')->assertSee('Grupo na mesa.');

    expect($entry->refresh()->status)->toBe(WaitlistStatus::Seated)
        ->and(DiningTable::query()->findOrFail($tableId)->seated_reservation_id)->toBe($entry->reservation_id);
});

it('tells about a call that expired and offers the table to the next', function (): void {
    [$tableId] = $this->openVenue();
    $first = inLine(2, 'Lia Ferro');
    inLine(2, 'Nando Lima');
    app(WaitlistService::class)->call($first->id, [$tableId]);
    $this->travel(601)->seconds();
    app(WaitlistService::class)->expireCalls();

    $queue = Livewire::actingAs(User::factory()->create())->test(DoorQueue::class);
    $queue->assertSeeInOrder(['Lia Ferro', 'não veio na chamada', 'Chamar Nando Lima']);

    $this->travel(601)->seconds();
    $queue->call('$refresh')->assertDontSee('não veio na chamada');
});

it('opens the door when the missed call has no reservation behind it', function (): void {
    $this->openVenue();
    inLine(2, 'Ivo Sampaio')->update(['status' => WaitlistStatus::NoShow, 'closed_at' => now()->getTimestamp()]);

    Livewire::actingAs(User::factory()->create())->test(DoorQueue::class)->assertOk()->assertDontSee('não veio na chamada');
});

it('shows forty groups without dumping the whole list', function (): void {
    $this->openVenue();
    foreach (range(1, 40) as $number) {
        inLine(2, "Grupo {$number}.");
    }

    Livewire::actingAs(User::factory()->create())->test(DoorQueue::class)
        ->assertSee('Grupo 8.')->assertDontSee('Grupo 9.')->assertSee('Mostrar mais 32')
        ->call('toggleAll')->assertSee('Grupo 40.');
});

it('keeps a call alive when the service day turns before it expires', function (): void {
    [$first, $second] = $this->openVenue(2);
    $this->travelTo($this->localTime('2026-11-14 00:58'));
    [$seated, $missed] = [inLine(), inLine(name: 'Lia Ferro')];
    app(WaitlistService::class)->call($seated->id, [$first]);
    app(WaitlistService::class)->call($missed->id, [$second]);

    $this->travelTo($this->localTime('2026-11-14 01:02'));
    $this->actingAs(User::factory()->create());
    Livewire::test(FloorView::class)->assertSee('2 na fila')->call('select', $first)->assertSee(['6 min para chegar, chamada', 'Chamado da fila.']);
    $queue = Livewire::test(DoorQueue::class)->assertSee(['Bento Prado', 'Lia Ferro'])
        ->call('seatGroup', $seated->id)->assertSee('Grupo na mesa.');
    expect($seated->refresh()->status)->toBe(WaitlistStatus::Seated)
        ->and(DiningTable::query()->findOrFail($first)->seated_reservation_id)->toBe($seated->reservation_id);

    $this->travelTo($this->localTime('2026-11-14 01:08'));
    app(WaitlistService::class)->expireCalls();
    $queue->call('$refresh')->assertSee('não veio na chamada');
});
