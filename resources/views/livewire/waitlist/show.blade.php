<div class="grid flex-1 content-start items-center gap-6 lg:grid-cols-2 lg:content-center lg:gap-16" @if ($isActive) wire:poll.10s @endif>
    <div class="grid gap-4 text-center" role="status">
        <p class="font-title text-title font-semibold">{{ $venueName }}</p>
        <h1 @class(['text-menu' => ! $isWaiting])>{{ $title }}</h1>
        @if ($isWaiting)
            <x-waitlist.table class="mx-auto w-full max-w-72 lg:max-w-md" :size="$tableSize" :chairs="$chairs" :figure="$position.'º'" :label="'Posição '.$position" />
        @elseif ($isCalled)
            <x-waitlist.table class="mx-auto w-full max-w-72 lg:max-w-md" is-lit :size="$tableSize" :chairs="$chairs" :figure="$callMinutes" unit="min" :label="$callMinutes === 1 ? 'Falta 1 minuto' : 'Faltam '.$callMinutes.' minutos'" />
        @endif
    </div>

    <div class="grid gap-6">
        @if ($isWaiting)
            <div>
                <h2>Espera a partir de agora</h2>
                @if (is_null($range))
                    <p>Ainda não dá para estimar. Pergunte à recepção.</p>
                @else
                    <p class="font-title text-menu font-semibold">{{ $range }}</p>
                    @if ($isInitial) <p class="mt-2">É uma estimativa inicial: a casa ainda mediu poucos grupos do tamanho do seu.</p> @endif
                @endif
            </div>
            <p>Um grupo menor pode ser chamado antes do seu, quando vaga uma mesa em que só ele cabe. Isso não muda a sua posição.</p>
        @else
            <p class="max-w-prose">{{ $message }}</p>
            @if ($isCalled && $callMinutes > 0) <p class="font-title text-title font-semibold">Guardada até {{ $callEnds }}</p> @endif
        @endif

        <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-3 border-y border-brass py-5">
            <dt class="text-ink-soft">Nome</dt><dd class="wrap-anywhere">{{ $guestName }}</dd>
            <dt class="text-ink-soft">Grupo</dt><dd>{{ $party }}</dd>
            <dt class="text-ink-soft">Entrou às</dt><dd>{{ $joinedAt }}</dd>
            @if (! is_null($venuePhone))
                <dt class="text-ink-soft">Casa</dt><dd><a class="inline-flex min-h-6 items-center" href="{{ $phoneLink }}">{{ $venuePhone }}</a></dd>
            @endif
        </dl>

        @if ($problem !== '') <x-ui.notice role="alert">{{ $problem }}</x-ui.notice> @endif

        @if ($isActive)
            <p class="text-ink-soft">Visto às {{ $updatedAt }}. A página se atualiza sozinha; se parar, toque em atualizar.</p>
            <div class="grid grid-cols-2 gap-3 sm:flex">
                <a class="button" href="{{ $address }}"><x-icon.refresh-cw />Atualizar</a>
                <button type="button" class="button" wire:click="leave" wire:confirm="Sair da fila? Para voltar, você entra no fim dela." wire:loading.attr="disabled" wire:target="leave">Sair da fila</button>
            </div>
            <noscript><p>Sem JavaScript, para sair da fila fale com a recepção.</p></noscript>
        @elseif ($canJoinAgain)
            <a class="button button-primary justify-self-start" href="{{ route('waitlist.join') }}">Entrar na fila de novo</a>
        @endif
    </div>
</div>
