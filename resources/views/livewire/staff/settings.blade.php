<div class="grid gap-10">
    <h1 class="text-menu">Ajustes da casa</h1>

    @if (! $isInstalled)
        <p>A casa ainda não foi criada. Rode <code>php artisan seatline:install</code>.</p>
    @else
        <x-ui.outcome :notice="$notice" :problem="$problem" />

        <section class="grid gap-6" aria-labelledby="periods-title">
            <div>
                <h2 id="periods-title">Turnos</h2>
                <p class="text-ink-soft">Só dentro de um turno a casa aceita reserva. Horas no fuso {{ $timezone }}.</p>
            </div>
            <div class="grid items-start gap-10 lg:grid-cols-2 lg:gap-14">
                <div>
                    @if (empty($periods)) <p>Nenhum turno. Sem ele, a página de reserva diz que a casa ainda não abriu.</p> @endif
                    <ul>
                        @foreach ($periods as $period)
                            <li class="grid gap-3 border-t border-brass py-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-center" wire:key="period-{{ $period['id'] }}">
                                <div class="min-w-0">
                                    <p class="font-semibold wrap-anywhere">{{ $period['name'] }}, {{ $period['hours'] }}</p>
                                    <p>{{ $period['days'] }}</p>
                                    <p class="text-ink-soft">Última reserva {{ $period['lastSeating'] }} min antes de fechar</p>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button type="button" class="button" wire:click="edit({{ $period['id'] }})" aria-label="Mudar o turno {{ $period['name'] }}, {{ $period['hours'] }}">Mudar</button>
                                    <button type="button" class="button" wire:click="removePeriod({{ $period['id'] }})" wire:confirm="{{ $period['removeQuestion'] }}" aria-label="Retirar o turno {{ $period['name'] }}, {{ $period['hours'] }}">Retirar</button>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <form class="grid gap-4" wire:submit="savePeriod" novalidate>
                    <h3>{{ empty($periodIds) ? 'Novo turno' : 'Mudar o turno' }}</h3>
                    <x-ui.input label="Nome do turno" name="periodName" type="text" maxlength="40" autocomplete="off" wire:model="periodName" />
                    <div class="grid grid-cols-2 items-start gap-3">
                        <x-ui.input label="Abre às" name="opensAt" type="time" step="900" wire:model="opensAt" />
                        <x-ui.input label="Fecha às" name="closesAt" type="time" step="900" wire:model="closesAt" />
                    </div>
                    <p class="text-note text-ink-soft">Fechar antes da hora de abrir quer dizer no dia seguinte.</p>
                    <x-ui.input label="Última reserva, minutos antes de fechar" name="lastSeatingMinutes" type="number" inputmode="numeric" min="0" max="720" wire:model="lastSeatingMinutes" />
                    <fieldset>
                        <legend class="group-label">Dias</legend>
                        <div class="grid grid-cols-2 gap-x-3 sm:grid-cols-3">
                            @foreach ($weekdayNames as $value => $name)
                                <label class="flex min-h-11 items-center gap-2"><input type="checkbox" class="size-6 accent-accent" value="{{ $value }}" wire:model="weekdays">{{ $name }}</label>
                            @endforeach
                        </div>
                        <x-ui.error name="weekdays" />
                    </fieldset>
                    <div class="flex flex-wrap gap-3">
                        <button class="button button-primary" wire:loading.attr="disabled" wire:target="savePeriod">Salvar turno</button>
                        @if (! empty($periodIds)) <button type="button" class="button" wire:click="clearPeriod">Desistir da mudança</button> @endif
                    </div>
                </form>
            </div>
        </section>

        <form class="grid gap-10 border-t border-brass pt-8" wire:submit="save" novalidate>
            <div class="grid items-start gap-10 lg:grid-cols-2 lg:gap-x-14">
                <section class="grid gap-4">
                    <h2>Casa</h2>
                    <x-ui.input label="Nome da casa" name="values.name" type="text" maxlength="120" autocomplete="off" wire:model="values.name" />
                    <x-ui.input label="Telefone que o cliente vê" name="values.phone" type="tel" maxlength="30" autocomplete="off" wire:model="values.phone" />
                    <x-venue.number label="Dias até apagar nome e contato dos clientes" name="retention_days" />
                </section>

                <section class="grid gap-4">
                    <h2>Tolerâncias</h2>
                    <x-venue.number label="Minutos que a reserva espera por quem atrasou" name="reservation_tolerance_minutes" />
                    <label class="flex min-h-11 items-center gap-3"><input type="checkbox" class="size-6 shrink-0 accent-accent" wire:model="values.auto_no_show">Marcar a falta sozinho quando esse tempo acabar</label>
                    <x-venue.number label="Minutos que a mesa espera por quem foi chamado da fila" name="call_tolerance_minutes" />
                </section>

                <section class="grid gap-4">
                    <h2>Reserva pelo link</h2>
                    <x-ui.select label="Um horário a cada" name="values.offer_interval_minutes" wire:model="values.offer_interval_minutes">
                        <option value="15">15 minutos</option>
                        <option value="30">30 minutos</option>
                    </x-ui.select>
                    <div class="grid items-end gap-4 sm:grid-cols-2">
                        <x-venue.number label="Antecedência mínima, em minutos" name="min_notice_minutes" />
                        <x-venue.number label="Quantos dias à frente" name="horizon_days" />
                        <x-venue.number label="Máximo de pessoas" name="max_party_online" />
                        <x-venue.number label="Reservas ativas por contato" name="max_active_per_contact" />
                    </div>
                    <x-venue.number label="Cancelar pelo link até quantos minutos antes" name="cancel_until_minutes" />
                </section>

                <section class="grid gap-4">
                    <div>
                        <h2>Permanência na mesa, em minutos</h2>
                        <p class="text-ink-soft">Quanto tempo cada reserva segura a mesa. A espera da fila usa estes números até haver medidas da casa.</p>
                    </div>
                    <div class="grid grid-cols-2 items-end gap-4">
                        <x-venue.number label="1 ou 2 pessoas" name="stay_minutes_small" />
                        <x-venue.number label="3 ou 4 pessoas" name="stay_minutes_medium" />
                        <x-venue.number label="5 ou 6 pessoas" name="stay_minutes_large" />
                        <x-venue.number label="7 ou mais" name="stay_minutes_xlarge" />
                    </div>
                </section>
            </div>
            <button class="button button-primary justify-self-start" wire:loading.attr="disabled" wire:target="save">Salvar ajustes</button>
        </form>
    @endif
</div>
