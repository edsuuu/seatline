<section class="grid gap-3" aria-labelledby="queue-title" wire:poll.5s.visible>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 id="queue-title">Fila de espera</h3>
        <button type="button" class="button px-3" wire:click="toggleForm" aria-expanded="{{ $isAdding ? 'true' : 'false' }}">
            @if ($isAdding) <x-icon.x />Fechar @else <x-icon.plus />Incluir grupo @endif
        </button>
    </div>

    <x-ui.outcome :notice="$notice" :problem="$problem" />

    @if ($isAdding)
        <form class="grid gap-3 border-b border-line pb-4" wire:submit="add" novalidate>
            <div class="grid grid-cols-[minmax(0,1fr)_5.5rem] items-start gap-2">
                <x-ui.input label="Nome do grupo" name="guestName" type="text" maxlength="120" autocomplete="off" wire:model="guestName" />
                <x-ui.input label="Pessoas" name="partySize" type="number" inputmode="numeric" min="1" max="200" wire:model="partySize" />
            </div>
            <x-ui.input label="E-mail, se quiser aviso" name="guestEmail" type="email" maxlength="255" autocomplete="off" wire:model="guestEmail" />
            <button class="button button-primary" wire:loading.attr="disabled" wire:target="add">Pôr na fila</button>
        </form>
    @endif

    @foreach ($missed as $miss)
        <x-ui.notice icon="user-x" wire:key="missed-{{ $miss['id'] }}" data-missed>
            <p><strong class="wrap-anywhere">{{ $miss['name'] }}</strong> não veio na chamada. Mesa {{ $miss['tableLabel'] }} voltou.</p>
            @if (! is_null($miss['next']))
                <button type="button" class="button mt-2 wrap-anywhere" wire:click="callGroup({{ $miss['next']['id'] }}, '{{ $miss['next']['tableIds'] }}')" wire:loading.attr="disabled">Chamar {{ $miss['next']['name'] }}</button>
            @endif
        </x-ui.notice>
    @endforeach

    @if (! empty($called))
        <div class="grid gap-1">
            <h4 class="group-label">Chamados</h4>
            <ul>
                @foreach ($called as $place)
                    <li class="grid gap-2 border-b border-line pb-3" wire:key="called-{{ $place['id'] }}">
                        <x-waitlist.place :place="$place">
                            <span class="flex items-center gap-2 text-note font-semibold">
                                <x-icon.bell-ring />Mesa {{ $place['tableLabel'] }}, {{ $place['callMinutes'] === 0 ? 'tempo esgotado' : 'tolerância de mais '.$place['callMinutes'].' min' }}
                            </span>
                        </x-waitlist.place>
                        @if ($place['isOpen'])
                            <x-waitlist.call-actions :id="$place['id']" :name="$place['name']" />
                        @else
                            <button type="button" class="button" wire:click="seatGroup({{ $place['id'] }})" wire:loading.attr="disabled" aria-label="Sentar {{ $place['name'] }}">Sentar</button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (empty($waiting))
        <p class="text-ink-soft">{{ empty($called) ? 'Ninguém na fila.' : 'Ninguém mais esperando.' }}</p>
    @else
        <ol>
            @foreach ($waiting as $place)
                <li class="border-b border-line" wire:key="place-{{ $place['id'] }}">
                    <x-waitlist.place :place="$place">
                        <span class="block text-note">{{ is_null($place['range']) ? 'Sem estimativa agora' : 'Espera de '.$place['range'] }}</span>
                    </x-waitlist.place>
                    @if (! is_null($place['suggestion']) && ! $place['isOpen'])
                        <button type="button" class="button mb-3 w-full" wire:click="callGroup({{ $place['id'] }}, '{{ $place['suggestion']['tableIds'] }}')" wire:loading.attr="disabled" aria-label="Chamar para a mesa {{ $place['suggestion']['label'] }}: {{ $place['name'] }}">Chamar para a mesa {{ $place['suggestion']['label'] }}</button>
                    @endif
                    @if ($place['isOpen'])
                        <div class="grid gap-3 pb-4">
                            @if (empty($place['units']))
                                <p>Nenhuma mesa livre recebe este grupo agora.</p>
                            @else
                                <form class="grid grid-cols-2 gap-2" wire:submit="callToChosen">
                                    <div class="col-span-2">
                                        <x-ui.select label="Mesa" name="callTo" wire:model="callTo">
                                            <option value="">Escolha a mesa</option>
                                            @foreach ($place['units'] as $unit)
                                                <option value="{{ $unit['value'] }}">{{ $unit['label'] }}</option>
                                            @endforeach
                                        </x-ui.select>
                                    </div>
                                    <button class="button button-primary" wire:loading.attr="disabled">Chamar</button>
                                    <button type="button" class="button px-2" wire:click="seatAtChosen" wire:loading.attr="disabled">Sentar já</button>
                                </form>
                            @endif
                            <div class="grid grid-cols-2 gap-2">
                                <button type="button" class="button px-2" wire:click="toggleCode" aria-expanded="{{ is_null($place['address']) ? 'false' : 'true' }}"><x-icon.qr-code />Código</button>
                                <button type="button" class="button px-2" wire:click="removeGroup({{ $place['id'] }})" wire:confirm="Tirar {{ $place['name'] }} da fila?">Tirar da fila</button>
                            </div>
                            @if (! is_null($place['address'])) <x-waitlist.code :address="$place['address']" /> @endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ol>
        @if ($hidden > 0)
            <button type="button" class="button" wire:click="toggleAll">{{ $isShowingAll ? 'Mostrar só os primeiros' : 'Mostrar mais '.$hidden }}</button>
        @endif
    @endif
</section>
