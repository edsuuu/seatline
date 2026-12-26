@props(['card'])
<aside class="door" wire:key="card-{{ $card['table']['id'] }}" aria-labelledby="table-card">
    <div class="grid gap-5 py-4 lg:py-0">
        <div class="flex items-start justify-between gap-3 lg:flex-col">
            <button type="button" class="button order-2 lg:order-1" x-on:click="close"><x-icon.arrow-left />Voltar para a porta</button>
            <div class="order-1 lg:order-2">
                <h2 id="table-card" class="text-menu outline-none" tabindex="-1">Mesa {{ $card['table']['label'] }}</h2>
                <p>{{ $card['table']['words'] }}, até {{ $card['table']['max_seats'] }} lugares</p>
            </div>
        </div>

        @if (! is_null($card['open']))
            <section class="grid gap-3 border-t border-line pt-4" wire:key="open-{{ $card['open']['id'] }}">
                <div>
                    <h3 class="wrap-anywhere">{{ $card['open']['name'] }}</h3>
                    <p>{{ $card['open']['party'] }}, das {{ $card['open']['time'] }} às {{ $card['open']['until'] }}</p>
                    @if ($card['open']['pastNoShows'] > 0)
                        <p class="flex items-center gap-2 font-semibold"><x-icon.user-x />{{ $card['open']['pastNoShows'] === 1 ? 'Já faltou 1 vez' : 'Já faltou '.$card['open']['pastNoShows'].' vezes' }}</p>
                    @endif
                    @if (! is_null($card['open']['notes'])) <p class="wrap-anywhere text-ink-soft">{{ $card['open']['notes'] }}</p> @endif
                </div>

                @if ($card['open']['isCalled'])
                    <p>Chamado da fila. A mesa espera por ele até o fim da tolerância.</p>
                @else
                    @if ($card['open']['isSeated'])
                        <button type="button" class="button button-primary" wire:click="release({{ $card['open']['id'] }})" wire:loading.attr="disabled">Liberar mesa</button>
                    @else
                        <button type="button" class="button button-primary" wire:click="seat({{ $card['open']['id'] }})" wire:loading.attr="disabled">Sentar</button>
                    @endif

                    <form class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2" wire:submit="move({{ $card['open']['id'] }})">
                        <x-ui.select label="Mover para" name="moveTo" wire:model="moveTo">
                            <option value="">{{ empty($card['targets']) ? 'Nenhuma mesa livre serve' : 'Escolha a mesa' }}</option>
                            @foreach ($card['targets'] as $target)
                                <option value="{{ $target['value'] }}">{{ $target['label'] }}</option>
                            @endforeach
                        </x-ui.select>
                        <button class="button" @disabled(empty($card['targets']))>Mover</button>
                    </form>

                    <form class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2" wire:submit="resize({{ $card['open']['id'] }})">
                        <x-ui.input label="Número de pessoas" name="newPartySize" type="number" inputmode="numeric" min="1" max="200" placeholder="{{ $card['open']['partySize'] }}" wire:model="newPartySize" />
                        <button class="button">Mudar</button>
                    </form>

                    @if (! $card['open']['isSeated'])
                        <div class="grid grid-cols-2 gap-2">
                            <button type="button" class="button" wire:click="noShow({{ $card['open']['id'] }})" wire:confirm="Marcar que {{ $card['open']['name'] }} não veio? A mesa volta a ficar livre.">Não veio</button>
                            <button type="button" class="button" wire:click="cancel({{ $card['open']['id'] }})" wire:confirm="Cancelar a reserva de {{ $card['open']['name'] }}?">Cancelar reserva</button>
                        </div>
                    @endif
                @endif
            </section>
        @endif

        @if (! empty($card['others']))
            <section class="grid gap-1 border-t border-line pt-4">
                <h3>Também nesta mesa</h3>
                <ul>
                    @foreach ($card['others'] as $other)
                        <li wire:key="other-{{ $other['id'] }}">
                            <button type="button" class="grid min-h-11 w-full grid-cols-[3.5rem_minmax(0,1fr)] items-center gap-2 text-left hover:underline" wire:click="open({{ $other['id'] }})">
                                <span class="font-semibold tabular-nums">{{ $other['time'] }}</span>
                                <span class="min-w-0 wrap-anywhere">{{ $other['name'] }}, {{ $other['party'] }}</span>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($card['canWalkIn'])
            <form class="grid gap-3 border-t border-line pt-4" wire:submit="seatWalkIn">
                <h3>Chegou sem reserva</h3>
                <div class="grid grid-cols-[6rem_minmax(0,1fr)] items-start gap-2">
                    <x-ui.input label="Pessoas" name="walkInSize" type="number" inputmode="numeric" min="1" max="{{ $card['table']['max_seats'] }}" wire:model="walkInSize" />
                    <x-ui.input label="Nome, se quiser" name="walkInName" type="text" maxlength="120" autocomplete="off" wire:model="walkInName" />
                </div>
                <button @class(['button', 'button-primary' => is_null($card['open'])]) wire:loading.attr="disabled">Sentar sem reserva</button>
            </form>
        @endif

        @if ($card['table']['isOutOfUse'])
            <p class="border-t border-line pt-4">Esta mesa está fora de uso. Um gerente pode voltar a usá-la na edição da planta.</p>
        @endif
    </div>
</aside>
