<div class="grid gap-6">
    <h1 class="text-menu">Criar reserva</h1>

    @if (! $isOpen)
        <p>A casa ainda não tem turnos, então não há horário para reservar.</p>
    @elseif (! is_null($saved))
        <div class="grid max-w-3xl justify-items-start gap-4 border-t border-brass pt-6" role="status">
            <h2 class="wrap-anywhere">Reserva de {{ $saved['name'] }} anotada</h2>
            <p>{{ $saved['when'] }}, {{ $saved['party'] }}, mesa {{ $saved['tableLabel'] }}.</p>
            <x-ui.input label="Link para mandar ao cliente" name="address" type="text" readonly value="{{ $saved['address'] }}" />
            <div class="flex flex-wrap gap-3">
                <button type="button" class="button button-primary" wire:click="startAnother">Criar outra reserva</button>
                <a class="button" href="{{ route('staff.reservations', ['dia' => $date]) }}">Ver as reservas do dia</a>
            </div>
        </div>
    @else
        <form wire:submit="save" novalidate class="grid items-start gap-8 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-12">
            <div class="grid gap-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.input label="Dia" name="date" type="date" min="{{ $firstDate }}" max="{{ $lastDate }}" wire:model.live="date" :hint="$dateLabel" />
                    <x-ui.input label="Pessoas" name="partySize" type="number" inputmode="numeric" min="1" max="200" wire:model.live.debounce.400ms="partySize" hint="Aqui não vale o máximo do link." />
                </div>

                <div class="grid gap-5" wire:loading.class="opacity-60" wire:target="date,partySize">
                    @forelse ($periods as $periodName => $starts)
                        <fieldset wire:key="period-{{ $periodName }}">
                            <legend class="mb-3 font-title text-title font-semibold">{{ $periodName }}</legend>
                            <div class="flex flex-wrap gap-3">
                                @foreach ($starts as $start)
                                    <x-ui.plate wire:key="start-{{ $start['slot'] }}" name="startSlot" value="{{ $start['slot'] }}" wire:model.live="startSlot" :label="$start['time']" :detail="$start['detail']" />
                                @endforeach
                            </div>
                        </fieldset>
                    @empty
                        <p>Nenhum horário com mesa livre para esse número de pessoas neste dia.</p>
                    @endforelse
                    <x-ui.error name="startSlot" />
                </div>

                <x-ui.select label="Mesa" name="tableIds" wire:model="tableIds">
                    <option value="">A menor que serve</option>
                    @foreach ($units as $unit)
                        <option value="{{ $unit['value'] }}">{{ $unit['label'] }}</option>
                    @endforeach
                </x-ui.select>
            </div>

            <div class="grid gap-4">
                <x-ui.input label="Nome" name="guestName" type="text" maxlength="120" autocomplete="off" wire:model="guestName" />
                <x-ui.input label="Telefone" name="guestPhone" type="tel" maxlength="30" autocomplete="off" wire:model="guestPhone" />
                <x-ui.input label="E-mail" name="guestEmail" type="email" maxlength="255" autocomplete="off" wire:model="guestEmail" hint="Com e-mail, a confirmação vai para o cliente." />
                <div class="field">
                    <label for="notes">Observação para a casa</label>
                    <textarea id="notes" class="control" rows="3" maxlength="500" wire:model="notes"></textarea>
                    <x-ui.error name="notes" />
                </div>
                <button class="button button-primary" wire:loading.attr="disabled" wire:target="save">Criar reserva</button>
            </div>
        </form>
    @endif
</div>
