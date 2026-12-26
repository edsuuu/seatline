<div class="floor" wire:poll.5s x-data="nightClock">
    @if (! $isInstalled)
        <div class="grid content-start gap-3 p-6">
            <h1>Salão</h1>
            <p>A casa ainda não foi criada. Rode <code>php artisan seatline:install</code>.</p>
        </div>
    @else
        <div class="stage">
            <h1 class="sr-only">Salão</h1>
            {{-- No celular os avisos cabem numa linha, e abertos passam por cima da planta em vez de tomar o lugar dela. --}}
            <div class="relative z-10 shrink-0 md:static md:grid md:max-h-1/2 md:gap-2 md:overflow-y-auto md:has-[.notice]:p-3 lg:has-[.notice]:p-4">
                <x-ui.outcome :notice="$notice" :problem="$problem" />
                @if (! is_null($alertLabel))
                    <button type="button" class="flex min-h-11 w-full items-center gap-2 border-b border-brass px-4 text-left font-semibold md:hidden" wire:click="toggleAlerts" aria-expanded="{{ $isAlertOpen ? 'true' : 'false' }}" aria-controls="alerts">
                        <x-icon.triangle-alert class="text-brass" />
                        <span class="min-w-0 flex-1 wrap-anywhere">{{ $alertLabel }}</span>
                        <x-icon.chevron-down @class(['rotate-180' => $isAlertOpen]) />
                    </button>
                    <div
                        id="alerts" tabindex="0" role="group" aria-label="Avisos do salão"
                        @class(['grid gap-2 max-md:absolute max-md:inset-x-0 max-md:top-full max-md:max-h-[50dvh] max-md:overflow-y-auto max-md:border-b max-md:border-brass max-md:bg-ground max-md:p-3', 'max-md:hidden' => ! $isAlertOpen])
                    >
                        @if (! is_null($stoppedSince))
                            <x-ui.notice wire:key="stopped">
                                <strong>O relógio do sistema {{ $stoppedSince }}.</strong>
                                Faltas, chamadas e avisos não andam sozinhos até ele voltar.
                            </x-ui.notice>
                        @endif
                        @foreach ($conflicts as $conflict)
                            <x-ui.notice wire:key="conflict-{{ $conflict['reservationId'] }}" data-conflict>
                                <p>
                                    <strong>Mesa {{ $conflict['tableLabel'] }}:</strong>
                                    {{ $conflict['seatedName'] }} passou do previsto, e {{ $conflict['comingName'] }} chega às {{ $conflict['comingTime'] }} ({{ $conflict['party'] }}).
                                </p>
                                @if (empty($conflict['units']))
                                    <p>Nenhuma mesa livre serve para esse grupo.</p>
                                @else
                                    <div class="mt-2 flex flex-wrap items-center gap-2">
                                        <span>Mover a reserva para</span>
                                        @foreach ($conflict['units'] as $unit)
                                            <button type="button" class="button" wire:key="conflict-{{ $conflict['reservationId'] }}-{{ $unit['tableIds'] }}" wire:click="move({{ $conflict['reservationId'] }}, '{{ $unit['tableIds'] }}')" aria-label="Mover a reserva de {{ $conflict['comingName'] }} para a mesa {{ $unit['label'] }}">Mesa {{ $unit['label'] }}</button>
                                        @endforeach
                                    </div>
                                @endif
                            </x-ui.notice>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="stage-area">
                @if (empty($tables))
                    <div class="grid max-w-prose content-start justify-items-start gap-4 p-6">
                        <h2>O salão ainda não tem mesas</h2>
                        @can('manage-venue')
                            <p>Ponha as mesas na planta para começar a receber reservas.</p>
                            <a class="button button-primary" href="{{ route('staff.floor.edit') }}">Montar a planta</a>
                        @else
                            <p>Peça a um gerente para montar a planta.</p>
                        @endcan
                    </div>
                @else
                    <div class="plan-scroll" data-plan-scroll tabindex="-1">
                        <x-floor.plan :plan="$plan" label="Planta do salão. As setas andam de mesa em mesa." x-ref="plan" x-on:click="open" x-on:keydown="walk">
                            @foreach ($fixtures as $index => $fixture)
                                <g class="fixture" wire:key="fixture-{{ $index }}" transform="translate({{ $fixture['x'] }} {{ $fixture['y'] }})">
                                    <x-floor.fixture :fixture="$fixture" />
                                </g>
                            @endforeach
                            @foreach ($joins as $join)
                                <line
                                    class="join"
                                    wire:key="join-{{ $join['reservationId'] }}-{{ $join['to'] }}"
                                    data-reservation-id="{{ $join['reservationId'] }}" data-from="{{ $join['from'] }}" data-to="{{ $join['to'] }}"
                                    data-live="{{ $join['isVisible'] ? 'yes' : 'no' }}"
                                    @if (! $join['isVisible']) data-hidden @endif
                                    x1="{{ $join['x1'] }}" y1="{{ $join['y1'] }}" x2="{{ $join['x2'] }}" y2="{{ $join['y2'] }}"
                                />
                            @endforeach
                            @foreach ($tables as $table)
                                <x-floor.table
                                    :table="$table"
                                    wire:key="table-{{ $table['id'] }}"
                                    data-name="{{ $table['name'] }}"
                                    data-seats="{{ $table['seats'] }}"
                                    data-holds="{{ $table['holdsJson'] }}"
                                    data-live-state="{{ $table['state'] }}"
                                    data-live-sign="{{ $table['sign'] }}"
                                    data-live-words="{{ $table['words'] }}"
                                    data-out-of-use="{{ $table['isOutOfUse'] ? 'yes' : 'no' }}"
                                />
                            @endforeach
                        </x-floor.plan>
                    </div>
                @endif
            </div>
            @if (! empty($tables) && ! $isDoorOpen && is_null($card))
                <div class="flex shrink-0 justify-center gap-1 border-t border-line py-1.5 md:hidden" wire:key="pan" role="group" aria-label="Andar pela planta">
                    <button type="button" class="button p-0 min-w-11" data-x="-1" data-y="0" x-on:click="pan" aria-label="Andar para a esquerda"><x-icon.arrow-left /></button>
                    <button type="button" class="button p-0 min-w-11" data-x="0" data-y="-1" x-on:click="pan" aria-label="Andar para cima"><x-icon.arrow-up /></button>
                    <button type="button" class="button p-0 min-w-11" data-x="0" data-y="1" x-on:click="pan" aria-label="Andar para baixo"><x-icon.arrow-down /></button>
                    <button type="button" class="button p-0 min-w-11" data-x="1" data-y="0" x-on:click="pan" aria-label="Andar para a direita"><x-icon.arrow-right /></button>
                </div>
            @endif
        </div>

        @if (is_null($card))
            <aside class="door" wire:key="door" aria-label="Na porta">
                <button type="button" class="flex min-h-11 w-full items-center justify-between gap-3 text-left lg:hidden" wire:click="toggleDoor" aria-expanded="{{ $isDoorOpen ? 'true' : 'false' }}" aria-controls="door-list">
                    <span class="font-title text-title font-semibold">Na porta</span>
                    <span class="text-note">{{ $doorLabel }}</span>
                </button>
                <div id="door-list" @class(['gap-6 pb-4 lg:grid lg:pb-0', 'grid' => $isDoorOpen, 'hidden' => ! $isDoorOpen])>
                    <h2 class="hidden text-menu lg:block">Na porta</h2>
                    <livewire:staff.door-queue wire:key="door-queue" />
                    <section class="grid gap-2">
                        <h3>Chegam na próxima hora</h3>
                        @if (empty($arrivals)) <p class="text-ink-soft">Nenhuma reserva até lá.</p> @endif
                        <ul>
                            @foreach ($arrivals as $arrival)
                                <li class="border-b border-line" wire:key="arrival-{{ $arrival['id'] }}">
                                    <button type="button" class="grid w-full grid-cols-[3.5rem_minmax(0,1fr)] gap-x-2 py-2.5 text-left hover:underline" wire:click="select({{ (int) $arrival['tableId'] }})">
                                        <span class="font-semibold tabular-nums">{{ $arrival['time'] }}</span>
                                        <span class="min-w-0">
                                            <span class="block font-semibold wrap-anywhere">{{ $arrival['name'] }}</span>
                                            <span class="block text-note text-ink-soft">{{ $arrival['party'] }}, mesa {{ $arrival['tableLabel'] }}</span>
                                            @if ($arrival['isLate']) <span class="flex items-center gap-2 text-note font-semibold"><x-icon.clock-alert />Atrasada</span> @endif
                                        </span>
                                    </button>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                </div>
            </aside>
        @else
            <x-floor.card :card="$card" />
        @endif

        @if (is_null($clock))
            <p class="night-clock py-4">A casa não abre hoje, então o relógio da noite não tem horas para mostrar.</p>
        @else
            <x-floor.clock :clock="$clock" />
        @endif
    @endif
</div>
