<div class="grid gap-8">
    <div>
        <h1 class="text-menu">Bloqueios</h1>
        <p class="mt-2 max-w-prose">Dias e turnos em que a casa não abre. O período some da reserva pelo link; as reservas que já existem continuam valendo até você resolver cada uma.</p>
    </div>

    @if (! $isInstalled)
        <p>A casa ainda não foi criada. Rode <code>php artisan seatline:install</code>.</p>
    @else
        <x-ui.outcome :notice="$notice" :problem="$problem" />

        <div class="grid items-start gap-10 lg:grid-cols-[minmax(0,2fr)_minmax(0,3fr)] lg:gap-14">
            <form class="grid gap-4" wire:submit="save" novalidate>
                <h2>Bloquear um período</h2>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input label="Primeiro dia" name="startsOn" type="date" min="{{ $today }}" wire:model.live="startsOn" />
                    <x-ui.input label="Último dia" name="endsOn" type="date" min="{{ $startsOn }}" wire:model.live="endsOn" />
                </div>
                <x-ui.select label="Turno" name="periodId" wire:model="periodId">
                    <option value="">O dia todo</option>
                    @foreach ($periodOptions as $id => $label)
                        <option value="{{ $id }}">{{ $label }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.input label="Motivo, só para a equipe" name="reason" type="text" maxlength="120" autocomplete="off" wire:model="reason" />
                <button class="button button-primary" wire:loading.attr="disabled" wire:target="save">Bloquear</button>
            </form>

            <section class="grid gap-3" aria-labelledby="closures-title">
                <h2 id="closures-title">Bloqueios marcados</h2>
                @if (empty($closures)) <p class="text-ink-soft">Nenhum. A casa abre em todos os turnos.</p> @endif
                <ul>
                    @foreach ($closures as $closure)
                        <li class="grid gap-3 border-t border-brass py-4" wire:key="closure-{{ $closure['id'] }}">
                            <div>
                                <p class="font-semibold first-letter:uppercase">{{ $closure['dates'] }}</p>
                                <p>{{ $closure['period'] }}</p>
                                @if (! is_null($closure['reason'])) <p class="wrap-anywhere text-ink-soft">{{ $closure['reason'] }}</p> @endif
                            </div>
                            <p @class(['flex items-start gap-2', 'font-semibold' => ! empty($closure['affected'])])>
                                @if (! empty($closure['affected'])) <x-icon.triangle-alert class="mt-0.5" /> @endif
                                {{ $closure['affectedLabel'] }}
                            </p>
                            <div class="flex flex-wrap gap-2">
                                @if (! empty($closure['affected']))
                                    <button type="button" class="button" wire:click="toggle({{ $closure['id'] }})" aria-expanded="{{ $closure['isOpen'] ? 'true' : 'false' }}">{{ $closure['isOpen'] ? 'Fechar a lista' : 'Ver as reservas' }}</button>
                                @endif
                                <button type="button" class="button" wire:click="remove({{ $closure['id'] }})" wire:confirm="Retirar este bloqueio? O período volta para a reserva pelo link.">Retirar bloqueio</button>
                            </div>
                            @if ($closure['isOpen'] && ! empty($closure['affected']))
                                <ul class="border-t border-line">
                                    @foreach ($closure['affected'] as $reservation)
                                        <li class="grid gap-2 border-b border-line py-3 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center" wire:key="closure-reservation-{{ $reservation['id'] }}">
                                            <div class="min-w-0">
                                                <p class="font-semibold wrap-anywhere">{{ $reservation['name'] }}, {{ $reservation['party'] }}</p>
                                                <p>{{ $reservation['when'] }}</p>
                                                <p class="wrap-anywhere text-ink-soft">{{ $reservation['contact'] === '' ? 'Sem contato anotado' : $reservation['contact'] }}</p>
                                            </div>
                                            <div class="flex flex-wrap gap-2">
                                                <a class="button px-3" href="{{ route('staff.reservations', ['dia' => $reservation['date']]) }}" aria-label="Ver o dia da reserva de {{ $reservation['name'] }}">Ver o dia</a>
                                                <button type="button" class="button px-3" wire:click="cancel({{ $reservation['id'] }})" wire:confirm="Cancelar a reserva de {{ $reservation['name'] }}?" aria-label="Cancelar a reserva de {{ $reservation['name'] }}">Cancelar</button>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        </div>
    @endif
</div>
