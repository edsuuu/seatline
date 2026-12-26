<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Domain\FloorPlan;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\TableCombination;
use App\Models\Venue;
use App\Services\Floor\FloorService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A planta do gerente. O arrastar e as setas ficam em resources/js/floor-editor.js e só mandam a posição final.
 */
final class FloorEditor extends Component
{
    use ReportsOutcome;

    /** @var list<int> */
    #[Locked]
    public array $selectedIds = [];

    #[Locked]
    public ?int $fixtureIndex = null;

    #[Locked]
    public bool $isJoining = false;

    #[Locked]
    public ?string $pendingKind = null;

    #[Locked]
    public ?int $pendingId = null;

    public string $label = '';

    public string $shape = 'round';

    public int|string $minSeats = 1;

    public int|string $maxSeats = 2;

    public bool $isUpright = false;

    public int|string $joinMinSeats = '';

    public int|string $joinMaxSeats = '';

    public string $fixtureLabel = '';

    public int|string $fixtureWidth = 120;

    public int|string $fixtureHeight = 60;

    public function boot(): void
    {
        Gate::authorize('manage-venue');
    }

    public function select(int $tableId): void
    {
        $this->reset('notice', 'problem', 'pendingKind', 'pendingId', 'fixtureIndex');

        if ($this->isJoining) {
            $this->selectedIds = in_array($tableId, $this->selectedIds, true)
                ? array_values(array_diff($this->selectedIds, [$tableId]))
                : [...$this->selectedIds, $tableId];
            $this->suggestJoinSeats();

            return;
        }

        $table = DiningTable::query()->find($tableId);
        if (is_null($table)) {
            $this->clear();

            return;
        }

        $this->resetValidation();
        $this->selectedIds = [$table->id];
        $this->label = $table->label;
        $this->shape = $table->shape;
        $this->minSeats = $table->min_seats;
        $this->maxSeats = $table->max_seats;
        $this->isUpright = $table->height > $table->width;
    }

    public function selectFixture(int $index): void
    {
        $fixture = Venue::query()->first()?->fixtures[$index] ?? null;
        $this->clear();
        if (is_null($fixture)) {
            return;
        }

        $this->fixtureIndex = $index;
        $this->fixtureLabel = $fixture['label'];
        $this->fixtureWidth = $fixture['width'];
        $this->fixtureHeight = $fixture['height'];
    }

    public function clear(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function startJoining(): void
    {
        $this->isJoining = true;
        $this->suggestJoinSeats();
    }

    public function saveTable(FloorService $floorService): void
    {
        $this->label = mb_trim($this->label);
        $this->validate(
            [
                'label' => ['required', 'string', 'max:20', 'regex:/^[^+,]+$/'],
                'shape' => ['required', 'in:round,square,rect'],
                'minSeats' => ['required', 'integer', 'min:1', 'max:40'],
                'maxSeats' => ['required', 'integer', 'gte:minSeats', 'max:40'],
            ],
            [
                'label.*' => 'Dê à mesa um nome curto, sem vírgula nem sinal de mais.',
                'shape.*' => 'Escolha a forma.',
                'minSeats.*' => 'O mínimo vai de 1 a 40 lugares.',
                'maxSeats.*' => 'O máximo vai do mínimo até 40 lugares.',
            ],
        );

        $tableId = $this->selectedIds[0] ?? null;
        $isSaved = $this->perform(function () use ($floorService, &$tableId): void {
            $tableId = $floorService->saveTable($tableId, $this->label, $this->shape, (int) $this->minSeats, (int) $this->maxSeats, $this->isUpright)->id;
        }, "Mesa {$this->label} salva.");

        if ($isSaved && ! is_null($tableId)) {
            $this->selectedIds = [$tableId];
        }
    }

    public function removeTable(FloorService $floorService): void
    {
        $tableId = $this->selectedIds[0] ?? 0;
        if ($this->perform(fn () => $floorService->removeTable($tableId), 'Mesa apagada.')) {
            $this->keepOutcome(fn () => $this->clear());
        }
    }

    /**
     * Com reserva marcada, para e mostra a lista (pendingKind e pendingId); o gerente confirma com $isConfirmed.
     */
    public function deactivateTable(FloorService $floorService, bool $isConfirmed = false): void
    {
        $tableId = $this->selectedIds[0] ?? 0;
        if (! $isConfirmed && $floorService->affected([$tableId])->isNotEmpty()) {
            $this->pendingKind = 'table';
            $this->pendingId = $tableId;

            return;
        }

        $this->reset('pendingKind', 'pendingId');
        $this->perform(fn () => $floorService->setTableActive($tableId, false), 'Mesa fora de uso.');
    }

    public function activateTable(FloorService $floorService): void
    {
        $this->perform(fn () => $floorService->setTableActive($this->selectedIds[0] ?? 0, true), 'Mesa em uso.');
    }

    public function join(FloorService $floorService): void
    {
        $this->validate(
            ['joinMinSeats' => ['required', 'integer', 'min:1', 'max:160'], 'joinMaxSeats' => ['required', 'integer', 'gte:joinMinSeats', 'max:160']],
            ['joinMinSeats.*' => 'Diga o mínimo de lugares da junção.', 'joinMaxSeats.*' => 'O máximo não pode ser menor que o mínimo.'],
        );

        if ($this->perform(fn () => $floorService->combine($this->selectedIds, (int) $this->joinMinSeats, (int) $this->joinMaxSeats), 'Mesas juntadas.')) {
            $this->keepOutcome(fn () => $this->clear());
        }
    }

    public function deactivateCombination(int $combinationId, FloorService $floorService, bool $isConfirmed = false): void
    {
        $combination = TableCombination::query()->with('tables:id')->find($combinationId);
        if (is_null($combination)) {
            return;
        }

        if (! $isConfirmed && $floorService->affected($this->idsOf($combination))->isNotEmpty()) {
            $this->pendingKind = 'combination';
            $this->pendingId = $combinationId;

            return;
        }

        $this->reset('pendingKind', 'pendingId');
        $this->perform(fn () => $floorService->setCombinationActive($combinationId, false), "Junção {$combination->name} fora de uso.");
    }

    public function activateCombination(int $combinationId, FloorService $floorService): void
    {
        $this->perform(fn () => $floorService->setCombinationActive($combinationId, true), 'Junção em uso.');
    }

    public function keepPending(): void
    {
        $this->reset('pendingKind', 'pendingId');
    }

    public function moveTable(int $tableId, int $x, int $y, FloorService $floorService): void
    {
        $this->perform(fn () => $floorService->moveTable($tableId, $x, $y), '');
    }

    public function moveFixture(int $index, int $x, int $y, FloorService $floorService): void
    {
        $this->perform(fn () => $floorService->moveFixture($index, $x, $y), '');
    }

    public function saveFixture(FloorService $floorService): void
    {
        $this->fixtureLabel = mb_trim($this->fixtureLabel);
        $this->validate(
            [
                'fixtureLabel' => ['required', 'string', 'max:30'],
                'fixtureWidth' => ['required', 'integer', 'min:20', 'max:1000'],
                'fixtureHeight' => ['required', 'integer', 'min:20', 'max:1000'],
            ],
            [
                'fixtureLabel.*' => 'Diga o que é, em até 30 letras.',
                'fixtureWidth.*' => 'A largura vai de 20 a 1000.',
                'fixtureHeight.*' => 'A altura vai de 20 a 1000.',
            ],
        );

        $index = $this->fixtureIndex;
        $isSaved = $this->perform(function () use ($floorService, &$index): void {
            $index = $floorService->saveFixture($index, $this->fixtureLabel, (int) $this->fixtureWidth, (int) $this->fixtureHeight);
        }, "{$this->fixtureLabel}: salvo na planta.");
        if ($isSaved) {
            $this->fixtureIndex = $index;
        }
    }

    public function removeFixture(FloorService $floorService): void
    {
        if ($this->perform(fn () => $floorService->removeFixture((int) $this->fixtureIndex), 'Elemento apagado.')) {
            $this->keepOutcome(fn () => $this->clear());
        }
    }

    /**
     * @return Collection<int, Reservation>
     */
    private function pendingReservations(FloorService $floorService): Collection
    {
        if ($this->pendingKind === 'table') {
            return $floorService->affected([(int) $this->pendingId]);
        }

        $combination = $this->pendingKind === 'combination' ? TableCombination::query()->with('tables:id')->find($this->pendingId) : null;

        return is_null($combination) ? new Collection : $floorService->affected($this->idsOf($combination));
    }

    /**
     * @return list<int>
     */
    private function idsOf(TableCombination $combination): array
    {
        $tableIds = [];
        foreach ($combination->tables->sortBy('id') as $table) {
            $tableIds[] = $table->id;
        }

        return $tableIds;
    }

    private function suggestJoinSeats(): void
    {
        $tables = DiningTable::query()->whereKey($this->selectedIds)->get(['id', 'max_seats']);
        $this->joinMaxSeats = count($tables) < 2 ? '' : (int) $tables->sum('max_seats');
        $this->joinMinSeats = count($tables) < 2 ? '' : (int) $tables->max('max_seats') + 1;
    }

    /**
     * @param  callable(): mixed  $change
     */
    private function keepOutcome(callable $change): void
    {
        $notice = $this->notice;
        $change();
        $this->notice = $notice;
    }

    public function render(FloorService $floorService): View
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            return view('livewire.staff.floor-editor', ['isInstalled' => false]);
        }

        $records = DiningTable::query()->orderBy('id')->get();
        $tables = [];
        foreach ($records as $table) {
            $sign = $table->min_seats === $table->max_seats ? (string) $table->max_seats : "{$table->min_seats} a {$table->max_seats}";
            $tables[] = [
                'id' => $table->id,
                'label' => $table->label,
                'shape' => $table->shape,
                'x' => $table->x,
                'y' => $table->y,
                'width' => $table->width,
                'height' => $table->height,
                'chairs' => FloorPlan::chairs($table->shape, $table->width, $table->height, $table->max_seats),
                'state' => $table->is_active ? 'free' : 'out_of_use',
                'sign' => $sign,
                'words' => "{$sign} lugares, ".($table->is_active ? 'em uso' : 'fora de uso'),
                'name' => "Mesa {$table->label}",
                'isSelected' => in_array($table->id, $this->selectedIds, true),
                'isTroubled' => false,
            ];
        }

        $combinations = [];
        $joins = [];
        $places = array_column($tables, null, 'id');
        foreach (TableCombination::query()->with('tables:id')->orderBy('id')->get() as $combination) {
            $tableIds = $this->idsOf($combination);
            $combinations[] = [
                'id' => $combination->id,
                'name' => $combination->name,
                'seats' => "de {$combination->min_seats} a {$combination->max_seats} lugares",
                'isActive' => $combination->is_active,
                'isPending' => $this->pendingKind === 'combination' && $this->pendingId === $combination->id,
            ];
            foreach (array_slice($tableIds, 1) as $index => $tableId) {
                $first = $places[$tableIds[$index]];
                $second = $places[$tableId];
                $joins[] = [
                    'from' => $first['id'], 'to' => $second['id'], 'isActive' => $combination->is_active,
                    'x1' => $first['x'] + intdiv($first['width'], 2), 'y1' => $first['y'] + intdiv($first['height'], 2),
                    'x2' => $second['x'] + intdiv($second['width'], 2), 'y2' => $second['y'] + intdiv($second['height'], 2),
                ];
            }
        }

        $affected = [];
        foreach ($this->pendingReservations($floorService) as $reservation) {
            $affected[] = [
                'id' => $reservation->id,
                'name' => $reservation->guest_name ?? 'Grupo sem nome',
                'party' => Reservation::partyLabel($reservation->party_size),
                'when' => $venue->whenLabel($reservation->start_slot),
            ];
        }

        $selected = $records->find($this->selectedIds[0] ?? 0);
        $frame = FloorPlan::frame([...$tables, ...$venue->fixtures ?? []]);

        return view('livewire.staff.floor-editor', [
            'isInstalled' => true,
            // Sobra à direita e embaixo, para arrastar além do que já existe.
            'plan' => ['x' => -FloorPlan::MARGIN, 'y' => -FloorPlan::MARGIN, 'width' => $frame['x'] + $frame['width'] + 200, 'height' => $frame['y'] + $frame['height'] + 200],
            'tables' => $tables,
            'fixtures' => $venue->fixtures ?? [],
            'joins' => $joins,
            'combinations' => $combinations,
            'affected' => $affected,
            'selected' => $this->isJoining || is_null($selected) ? null : ['label' => $selected->label, 'isActive' => $selected->is_active],
            'joinLabel' => $records->only($this->selectedIds)->pluck('label')->implode(' + '),
            'hasPendingTable' => $this->pendingKind === 'table',
        ]);
    }
}
