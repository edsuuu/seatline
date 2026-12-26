<div class="grid flex-1 gap-10 lg:grid-cols-2 lg:gap-16">
    <div class="grid content-start gap-8 lg:content-center">
        <header>
            <h1 class="text-menu">{{ $venueName }}</h1>
            @if ($isOpen) <p class="mt-2 text-ink-soft">Entre na fila e acompanhe a sua vez pelo celular.</p> @endif
        </header>

        @if (! $isOpen)
            <div class="grid max-w-prose gap-2">
                <h2>A fila ainda não abriu</h2>
                <p>Fale com a recepção, na porta.</p>
            </div>
        @else
            <form wire:submit="join" novalidate class="grid gap-6">
                <fieldset>
                    <legend class="group-label mb-1">Quantas pessoas</legend>
                    <div class="flex flex-wrap gap-2">
                        @for ($size = 1; $size <= $largestParty; $size++)
                            <x-ui.plate small wire:key="party-{{ $size }}" name="partySize" value="{{ $size }}" wire:model="partySize" :label="$size" aria-label="{{ $size === 1 ? '1 pessoa' : $size.' pessoas' }}" />
                        @endfor
                    </div>
                    <p class="mt-2 text-note text-ink-soft">Mais de {{ $largestParty }}? Fale com a recepção.</p>
                    <x-ui.error name="partySize" />
                </fieldset>
                <x-ui.input label="Seu nome" name="guestName" type="text" autocomplete="name" maxlength="120" required wire:model="guestName" hint="É por ele que a recepção chama." />
                <x-ui.input label="E-mail, se quiser" name="guestEmail" type="email" autocomplete="email" maxlength="255" wire:model="guestEmail" hint="Avisamos também por aqui quando a mesa estiver pronta." />
                <div class="bait" aria-hidden="true">
                    <label for="website">Site</label>
                    <input id="website" type="text" tabindex="-1" autocomplete="off" wire:model="website">
                </div>
                <button class="button button-primary" wire:loading.attr="disabled" wire:target="join">
                    <span wire:loading.remove wire:target="join">Entrar na fila</span>
                    <span class="hidden" wire:loading.class.remove="hidden" wire:target="join">Entrando…</span>
                </button>
                <noscript><p class="font-semibold">Sem JavaScript, peça para a recepção incluir seu grupo.</p></noscript>
            </form>
        @endif
    </div>
    <x-floor.still class="hidden h-full max-h-200 w-full lg:block" />
</div>
