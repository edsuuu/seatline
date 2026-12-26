<div class="grid flex-1 content-start gap-8">
    <header>
        <h1 class="text-menu">{{ $venueName ?? 'Reservas' }}</h1>
        @if ($isOpen) <p class="text-ink-soft">Reserve sua mesa</p> @endif
    </header>

    @if (! $isOpen)
        <div class="grid max-w-prose gap-2">
            <h2>Esta casa ainda não abriu reservas</h2>
            @if (is_null($venuePhone))
                <p>Volte outro dia ou fale direto com a casa.</p>
            @else
                <p>Volte outro dia ou ligue para a casa: <a class="inline-flex min-h-6 items-center" href="{{ $phoneLink }}">{{ $venuePhone }}</a></p>
            @endif
        </div>
    @else
        <form wire:submit="confirm" novalidate class="grid items-start gap-10 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)] lg:gap-16">
            <div class="grid gap-8">
                <div class="grid gap-8 xl:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                    <x-ui.input label="Dia" name="date" type="date" min="{{ $firstDate }}" max="{{ $lastDate }}" required wire:model.live="date" :hint="$dateLabel" />

                    <fieldset>
                        <legend class="group-label mb-1">Pessoas</legend>
                        <div class="flex flex-wrap gap-2">
                            @for ($size = 1; $size <= $maximumParty; $size++)
                                <x-ui.plate small wire:key="party-{{ $size }}" name="partySize" value="{{ $size }}" wire:model.live="partySize" :label="$size" aria-label="{{ $size === 1 ? '1 pessoa' : $size.' pessoas' }}" />
                            @endfor
                        </div>
                        <p class="mt-2 text-note text-ink-soft">
                            @if (is_null($venuePhone))
                                Mais de {{ $maximumParty }}? Fale direto com a casa.
                            @else
                                Mais de {{ $maximumParty }}? Ligue para a casa: <a class="inline-flex min-h-6 items-center text-ink" href="{{ $phoneLink }}">{{ $venuePhone }}</a>
                            @endif
                        </p>
                        <x-ui.error name="partySize" />
                    </fieldset>
                </div>

                <div class="grid gap-6">
                    <p class="hidden" wire:loading.class.remove="hidden" wire:target="date,partySize,showNextDay" role="status">Procurando horários livres…</p>
                    <div class="grid gap-6" wire:loading.class="opacity-60" wire:target="date,partySize,showNextDay">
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
                            <div class="grid justify-items-start gap-3">
                                <h2>Nenhum horário livre</h2>
                                <p>Para {{ $partyLabel }}, a casa está lotada ou fechada neste dia. Tente outro dia ou menos pessoas.</p>
                                @if ($canShowNextDay) <button type="button" class="button" wire:click="showNextDay">Ver o dia seguinte</button> @endif
                            </div>
                        @endforelse
                        <x-ui.error name="startSlot" />
                    </div>
                </div>
            </div>

            <div class="grid gap-4 border-t border-brass pt-6 lg:border-t-0 lg:border-l lg:pt-0 lg:pl-12">
                <div aria-live="polite">
                    <h2>{{ is_null($chosenTime) ? 'Escolha um horário' : $chosenTime }}</h2>
                    <p>{{ $partyLabel }}{{ $dateLabel === '' ? '' : ', '.$dateLabel }}</p>
                </div>
                <x-ui.input label="Nome" name="guestName" type="text" autocomplete="name" maxlength="120" required wire:model="guestName" />
                <x-ui.input label="E-mail" name="guestEmail" type="email" autocomplete="email" maxlength="255" wire:model="guestEmail" hint="A confirmação chega por aqui." />
                <x-ui.input label="Telefone" name="guestPhone" type="tel" autocomplete="tel" maxlength="30" wire:model="guestPhone" hint="Basta um dos dois." />
                <div class="bait" aria-hidden="true">
                    <label for="website">Site</label>
                    <input id="website" type="text" tabindex="-1" autocomplete="off" wire:model="website">
                </div>
                <button class="button button-primary" wire:loading.attr="disabled" wire:target="confirm">
                    <span wire:loading.remove wire:target="confirm">Confirmar reserva</span>
                    <span class="hidden" wire:loading.class.remove="hidden" wire:target="confirm">Confirmando…</span>
                </button>
            </div>
        </form>
    @endif
</div>
