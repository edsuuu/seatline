<div class="grid gap-6">
    @if (! $isInstalled)
        <h1>Reservas</h1>
        <p>A casa ainda não foi criada. Rode <code>php artisan seatline:install</code>.</p>
    @else
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h1 class="text-menu">Reservas</h1>
                <p>{{ $isToday ? 'Hoje, ' : '' }}{{ $dateLabel }}</p>
            </div>
            <div class="flex flex-wrap items-end gap-3">
                <div class="field">
                    <label for="date">Dia</label>
                    <input id="date" type="date" class="control" wire:model.live="date">
                </div>
                @can('manage-venue')
                    <a class="button" href="{{ route('staff.reservations.closures') }}"><x-icon.calendar-off />Bloqueios</a>
                @endcan
                <a class="button button-primary" href="{{ route('staff.reservations.create', ['dia' => $date]) }}"><x-icon.plus />Criar reserva</a>
            </div>
        </div>

        <x-ui.outcome :notice="$notice" :problem="$problem" />

        @if ($total === 0)
            <div class="grid max-w-prose gap-2 border-t border-brass pt-6">
                <h2>Nenhuma reserva neste dia</h2>
                <p>As que chegarem pelo link aparecem aqui. As feitas por telefone, você anota em "Criar reserva".</p>
            </div>
        @else
            <div class="flex flex-wrap gap-2" role="group" aria-label="Filtrar por estado">
                @foreach ($filters as $filter)
                    <button
                        type="button"
                        wire:key="filter-{{ $filter['value'] }}"
                        wire:click="filter('{{ $filter['value'] }}')"
                        aria-pressed="{{ $group === $filter['value'] ? 'true' : 'false' }}"
                        @class(['button', 'border-ink bg-ink text-on-lit' => $group === $filter['value']])
                    >{{ $filter['label'] }} <span class="font-normal tabular-nums">{{ $filter['count'] }}</span></button>
                @endforeach
            </div>

            @if (empty($rows))
                <p>Nenhuma reserva neste estado.</p>
            @else
                <table class="day-table w-full" wire:loading.class="opacity-60">
                    <caption class="sr-only">Reservas de {{ $dateLabel }}</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="w-15 lg:w-28">Hora</th>
                            <th scope="col">Grupo</th>
                            <th scope="col" class="hidden lg:table-cell">Pessoas</th>
                            <th scope="col" class="hidden lg:table-cell">Mesa</th>
                            <th scope="col" class="hidden lg:table-cell">Estado</th>
                            <th scope="col" class="w-25 text-right md:w-56"><span class="sr-only">Ações</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr wire:key="row-{{ $row['id'] }}">
                                <td class="font-semibold tabular-nums">{{ $row['time'] }}</td>
                                <td>
                                    <span class="block font-semibold wrap-anywhere">{{ $row['name'] }}</span>
                                    <span class="block text-ink-soft lg:hidden">{{ $row['party'] }}, mesa {{ $row['tableLabel'] }}</span>
                                    <span class="flex items-center gap-2 lg:hidden"><x-ui.group-icon :group="$row['group']" />{{ $row['groupLabel'] }}</span>
                                    @if ($row['pastNoShows'] > 0)
                                        <span class="flex items-center gap-2"><x-icon.user-x />{{ $row['pastNoShows'] === 1 ? 'Já faltou 1 vez' : 'Já faltou '.$row['pastNoShows'].' vezes' }}</span>
                                    @endif
                                    @if (! is_null($row['notes'])) <span class="block text-ink-soft wrap-anywhere">{{ $row['notes'] }}</span> @endif
                                </td>
                                <td class="hidden whitespace-nowrap lg:table-cell">{{ $row['party'] }}</td>
                                <td class="hidden lg:table-cell">{{ $row['tableLabel'] }}</td>
                                <td class="hidden lg:table-cell"><span class="flex items-center gap-2"><x-ui.group-icon :group="$row['group']" />{{ $row['groupLabel'] }}</span></td>
                                <td>
                                    <div class="flex flex-wrap justify-end gap-2">
                                        @if (! is_null($row['tableId']))
                                            <a class="button px-3" href="{{ route('staff.floor', ['mesa' => $row['tableId']]) }}" aria-label="Ver mesa de {{ $row['name'] }} no salão">Ver mesa</a>
                                        @endif
                                        @if ($row['canCancel'])
                                            <button type="button" class="button px-3" wire:click="cancel({{ $row['id'] }})" wire:confirm="Cancelar a reserva de {{ $row['name'] }}?" aria-label="Cancelar a reserva de {{ $row['name'] }}">Cancelar</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        @endif
    @endif
</div>
