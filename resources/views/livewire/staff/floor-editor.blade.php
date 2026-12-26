<div class="floor" x-data="floorEditor">
    @if (! $isInstalled)
        <div class="grid content-start gap-3 p-6">
            <h1>Editar a planta</h1>
            <p>A casa ainda não foi criada. Rode <code>php artisan seatline:install</code>.</p>
        </div>
    @else
        <div class="stage">
            <div class="grid max-h-1/2 shrink-0 gap-2 overflow-y-auto p-3 lg:p-4">
                <div>
                    <h1>Editar a planta</h1>
                    <p class="text-ink-soft">Arraste as peças, ou escolha uma e use as setas do teclado. A posição é salva sozinha.</p>
                </div>
                <x-ui.outcome :notice="$notice" :problem="$problem" />
            </div>
            <div class="stage-area">
                <div class="plan-scroll" tabindex="{{ empty($tables) ? '0' : '-1' }}">
                    <x-floor.plan
                        :plan="$plan"
                        label="Planta em edição. Enter escolhe a peça e as setas movem."
                        x-ref="plan"
                        x-on:touchstart="hold" x-on:pointerdown="grab" x-on:pointermove="drag" x-on:pointerup="drop" x-on:pointercancel="drop" x-on:keydown="press"
                    >
                        @foreach ($joins as $index => $join)
                            <line class="join" wire:key="join-{{ $index }}" @if (! $join['isActive']) data-hidden @endif x1="{{ $join['x1'] }}" y1="{{ $join['y1'] }}" x2="{{ $join['x2'] }}" y2="{{ $join['y2'] }}" />
                        @endforeach
                        @foreach ($fixtures as $index => $fixture)
                            <g
                                class="fixture movable" wire:key="fixture-{{ $index }}" data-fixture-index="{{ $index }}"
                                transform="translate({{ $fixture['x'] }} {{ $fixture['y'] }})"
                                tabindex="0" role="button" aria-pressed="{{ $fixtureIndex === $index ? 'true' : 'false' }}" aria-label="{{ $fixture['label'] }}, elemento fixo"
                            >
                                <x-floor.fixture :fixture="$fixture" />
                            </g>
                        @endforeach
                        @foreach ($tables as $table)
                            <x-floor.table :table="$table" class="movable" wire:key="table-{{ $table['id'] }}" />
                        @endforeach
                    </x-floor.plan>
                </div>
            </div>
        </div>

        <aside class="door lg:row-span-2" aria-label="Peças da planta">
            <div class="grid gap-6 py-4 lg:py-0">
                @if ($isJoining)
                    <form class="grid gap-3" wire:submit="join">
                        <h2>Juntar mesas</h2>
                        <p>Toque nas mesas que se juntam, de 2 a 4. Escolhidas: {{ $joinLabel }}.</p>
                        <div class="grid grid-cols-2 items-start gap-2">
                            <x-ui.input label="Mínimo" name="joinMinSeats" type="number" inputmode="numeric" min="1" max="160" wire:model="joinMinSeats" />
                            <x-ui.input label="Máximo" name="joinMaxSeats" type="number" inputmode="numeric" min="1" max="160" wire:model="joinMaxSeats" />
                        </div>
                        <button class="button button-primary" @disabled(count($selectedIds) < 2 || count($selectedIds) > 4)>Juntar</button>
                        <button type="button" class="button" wire:click="clear">Desistir</button>
                    </form>
                @elseif (! is_null($fixtureIndex))
                    <form class="grid gap-3" wire:submit="saveFixture">
                        <h2>{{ $fixtureLabel }}</h2>
                        <x-floor.fixture-fields />
                        <button class="button button-primary">Salvar elemento</button>
                        <button type="button" class="button" wire:click="removeFixture" wire:confirm="Apagar este elemento da planta?">Apagar</button>
                        <button type="button" class="button" wire:click="clear">Fechar</button>
                    </form>
                @else
                    <form class="grid gap-3" wire:submit="saveTable">
                        <h2>{{ is_null($selected) ? 'Nova mesa' : 'Mesa '.$selected['label'] }}</h2>
                        <x-ui.input label="Nome ou número" name="label" type="text" maxlength="20" autocomplete="off" wire:model="label" />
                        <fieldset>
                            <legend class="group-label">Forma</legend>
                            <div class="flex flex-wrap gap-x-5">
                                @foreach (['round' => 'Redonda', 'square' => 'Quadrada', 'rect' => 'Comprida'] as $value => $name)
                                    <label class="flex min-h-11 items-center gap-2"><input type="radio" class="size-6 accent-accent" name="shape" value="{{ $value }}" wire:model="shape">{{ $name }}</label>
                                @endforeach
                            </div>
                        </fieldset>
                        <div class="grid grid-cols-2 items-start gap-2">
                            <x-ui.input label="Mínimo de lugares" name="minSeats" type="number" inputmode="numeric" min="1" max="40" wire:model="minSeats" />
                            <x-ui.input label="Máximo de lugares" name="maxSeats" type="number" inputmode="numeric" min="1" max="40" wire:model="maxSeats" />
                        </div>
                        <label class="flex min-h-11 items-center gap-2"><input type="checkbox" class="size-6 accent-accent" wire:model="isUpright">Em pé, se for comprida</label>
                        <button class="button button-primary">{{ is_null($selected) ? 'Pôr na planta' : 'Salvar mesa' }}</button>

                        @if (! is_null($selected))
                            @if ($hasPendingTable)
                                <x-floor.affected :affected="$affected" what="Esta mesa" confirm="deactivateTable(true)" />
                            @elseif ($selected['isActive'])
                                <button type="button" class="button" wire:click="startJoining">Juntar com outra mesa</button>
                                <button type="button" class="button" wire:click="deactivateTable">Tirar de uso</button>
                            @else
                                <button type="button" class="button" wire:click="activateTable">Voltar a usar</button>
                            @endif
                            <button type="button" class="button" wire:click="removeTable" wire:confirm="Apagar a mesa {{ $selected['label'] }} da planta?">Apagar</button>
                            <button type="button" class="button" wire:click="clear">Fechar</button>
                        @endif
                    </form>

                    @if (is_null($selected))
                        <section class="grid gap-2 border-t border-line pt-5">
                            <h2>Junções</h2>
                            @if (empty($combinations)) <p class="text-ink-soft">Nenhuma. Escolha uma mesa para começar a juntar.</p> @endif
                            <ul>
                                @foreach ($combinations as $combination)
                                    <li class="grid gap-2 border-b border-line py-3" wire:key="combination-{{ $combination['id'] }}">
                                        <div class="flex items-center justify-between gap-3">
                                            <span class="min-w-0"><strong class="block wrap-anywhere">{{ $combination['name'] }}</strong>{{ $combination['seats'] }}</span>
                                            @if (! $combination['isActive'])
                                                <button type="button" class="button" wire:click="activateCombination({{ $combination['id'] }})" aria-label="Voltar a usar a junção {{ $combination['name'] }}">Usar</button>
                                            @elseif (! $combination['isPending'])
                                                <button type="button" class="button" wire:click="deactivateCombination({{ $combination['id'] }})" aria-label="Tirar de uso a junção {{ $combination['name'] }}">Tirar de uso</button>
                                            @endif
                                        </div>
                                        @if ($combination['isPending'])
                                            <x-floor.affected :affected="$affected" what="Esta junção" confirm="deactivateCombination({{ $combination['id'] }}, true)" />
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </section>
                        <form class="grid gap-3 border-t border-line pt-5" wire:submit="saveFixture">
                            <h2>Balcão, entrada, coluna</h2>
                            <x-floor.fixture-fields />
                            <button class="button">Pôr elemento na planta</button>
                        </form>
                    @endif
                @endif
            </div>
        </aside>
    @endif
</div>
