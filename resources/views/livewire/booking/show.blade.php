<div class="grid flex-1 gap-10 lg:grid-cols-2">
    <div class="grid content-start gap-6 lg:content-center">
        <p class="font-title text-title font-semibold">{{ $venueName }}</p>
        <div>
            <h1 class="text-menu">{{ $isCancelled ? 'Reserva cancelada' : $timeLabel }}</h1>
            <p>{{ $dateLabel }}@if ($isCancelled), {{ $timeLabel }}@endif</p>
            @if (! is_null($serviceDayLabel)) <p class="text-ink-soft">Vale pela noite de {{ $serviceDayLabel }}, depois da meia-noite.</p> @endif
        </div>
        <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-6 gap-y-3 border-y border-brass py-5">
            <dt class="text-ink-soft">Situação</dt><dd class="font-semibold">{{ $statusLabel }}</dd>
            <dt class="text-ink-soft">Nome</dt><dd class="wrap-anywhere">{{ $guestName }}</dd>
            <dt class="text-ink-soft">Grupo</dt><dd>{{ $party }}</dd>
            @if (! is_null($venuePhone))
                <dt class="text-ink-soft">Casa</dt><dd><a class="inline-flex min-h-6 items-center" href="{{ $phoneLink }}">{{ $venuePhone }}</a></dd>
            @endif
        </dl>

        @if ($problem !== '') <x-ui.notice role="alert">{{ $problem }}</x-ui.notice> @endif

        @if ($canCancel)
            <p>Guarde o endereço desta página: é por ele que você vê ou cancela a reserva. O cancelamento vai até {{ $cancelMinutes }} min antes.</p>
            <button type="button" class="button justify-self-start" wire:click="cancel" wire:confirm="Cancelar esta reserva? A mesa volta para outros clientes." wire:loading.attr="disabled">Cancelar reserva</button>
        @elseif ($isBooked)
            <p>O cancelamento pelo link ia até {{ $cancelMinutes }} min antes do horário. {{ is_null($venuePhone) ? 'Para desistir, fale com a casa.' : 'Para desistir, ligue para a casa.' }}</p>
        @elseif ($isCancelled)
            <a class="button button-primary justify-self-start" href="{{ route('booking.form') }}">Fazer outra reserva</a>
        @endif
    </div>
    <x-floor.still class="hidden h-full max-h-200 w-full lg:block" />
</div>
