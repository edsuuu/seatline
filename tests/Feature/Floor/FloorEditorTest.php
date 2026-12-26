<?php

declare(strict_types=1);

use App\Livewire\Staff\FloorEditor;
use App\Livewire\Staff\FloorView;
use App\Models\DiningTable;
use App\Models\TableCombination;
use App\Models\User;
use App\Models\Venue;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

function editor(): Testable
{
    return Livewire::actingAs(User::factory()->create(['role' => 'manager']))->test(FloorEditor::class);
}

it('puts a new table where nothing else is and shows it on the floor', function (): void {
    $this->openVenue();
    $below = DiningTable::query()->firstOrFail();

    editor()->set('label', ' Varanda ')->set('shape', 'rect')->set('minSeats', 4)->set('maxSeats', 6)->call('saveTable')->assertSee('Mesa Varanda salva.');

    $table = DiningTable::query()->where('label', 'Varanda')->firstOrFail();
    expect($table->y)->toBeGreaterThanOrEqual($below->y + $below->height)
        ->and($table->width)->toBeGreaterThan($table->height);
    Livewire::test(FloorView::class)->assertSee('Mesa Varanda, livre, até 6 lugares');
});

it('refuses a taken name and seats out of order', function (): void {
    $this->openVenue();

    editor()->set('label', '1')->set('minSeats', 2)->set('maxSeats', 4)->call('saveTable')->assertSee('Já existe');
    editor()->set('label', '4+5')->set('minSeats', 4)->set('maxSeats', 2)->call('saveTable')->assertHasErrors(['label', 'maxSeats']);

    expect(DiningTable::query()->count())->toBe(1);
});

it('saves the dragged place on the grid and inside the plan', function (): void {
    [$tableId] = $this->openVenue();

    editor()->call('moveTable', $tableId, 214, 336);
    expect(DiningTable::query()->findOrFail($tableId)->only('x', 'y'))->toBe(['x' => 210, 'y' => 340]);

    editor()->call('moveTable', $tableId, -50, 90000);
    expect(DiningTable::query()->findOrFail($tableId)->only('x', 'y'))->toBe(['x' => 0, 'y' => 3000]);
});

it('joins two to four tables and brings the same join back', function (): void {
    $tableIds = $this->openVenue(5);

    $editor = editor()->call('select', $tableIds[1])->call('startJoining')->call('select', $tableIds[0])
        ->assertSet('joinMinSeats', 7)->assertSet('joinMaxSeats', 12)->call('join')->assertSee(['Mesas juntadas.', '1+2']);
    $combination = TableCombination::query()->sole();
    $editor->call('deactivateCombination', $combination->id)->assertSee('fora de uso');
    expect($combination->refresh()->is_active)->toBeFalse();

    editor()->call('select', $tableIds[0])->call('startJoining')->call('select', $tableIds[1])->set('joinMaxSeats', 10)->call('join');
    expect(TableCombination::query()->sole()->only('max_seats', 'is_active'))->toBe(['max_seats' => 10, 'is_active' => true]);

    $all = editor()->call('select', $tableIds[0])->call('startJoining');
    foreach (array_slice($tableIds, 1) as $tableId) {
        $all->call('select', $tableId);
    }
    $all->call('join')->assertSee('de 2 a 4 mesas');
});

it('lists the reservations of a table before taking it out of use and keeps them', function (): void {
    [$tableId] = $this->openVenue();
    $reservation = $this->reserve('20:00');

    $editor = editor()->call('select', $tableId)->call('deactivateTable')
        ->assertSee(['Esta mesa tem reserva marcada', 'Lia Ferro', 'sexta-feira, 13 de novembro, 20:00', 'abra o dia dela em Reservas e toque em Alterar']);
    expect(DiningTable::query()->findOrFail($tableId)->is_active)->toBeTrue();

    $editor->call('deactivateTable', true)->assertSee('Mesa fora de uso.');
    expect(DiningTable::query()->findOrFail($tableId)->is_active)->toBeFalse()
        ->and($this->heldSlots($reservation->id))->toHaveKey($tableId);

    $editor->call('removeTable')->assertSee('Tire de uso em vez de apagar');
    $editor->call('activateTable');
    expect(DiningTable::query()->findOrFail($tableId)->is_active)->toBeTrue();
});

it('creates, moves and removes a labelled fixture', function (): void {
    $this->openVenue();

    $editor = editor()->set('fixtureLabel', 'Balcão')->set('fixtureWidth', 200)->set('fixtureHeight', 40)->call('saveFixture')->assertSee('Balcão');
    $editor->call('moveFixture', 0, 301, 44);
    expect(Venue::query()->sole()->fixtures)->toEqual([['label' => 'Balcão', 'x' => 300, 'y' => 40, 'width' => 200, 'height' => 40]]);
    Livewire::test(FloorView::class)->assertSee('Balcão');

    $editor->call('selectFixture', 0)->call('removeFixture')->assertSee('Elemento apagado.');
    expect(Venue::query()->sole()->fixtures)->toBe([]);
    $editor->call('moveFixture', 3, 10, 10)->assertSee('A planta mudou');
});

it('removes a table nobody uses', function (): void {
    [$tableId] = $this->openVenue();

    editor()->call('select', $tableId)->call('removeTable')->assertSee('Mesa apagada.');

    expect(DiningTable::query()->count())->toBe(0);
});
