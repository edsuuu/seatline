@props(['clock'])
<section class="night-clock" wire:key="night-clock" aria-label="Relógio da noite">
    <div class="flex min-h-11 items-center justify-between gap-3">
        <output class="font-title text-title font-semibold" for="night-clock" x-ref="clockLabel" data-live="{{ $clock['nowLabel'] }}">{{ $clock['nowLabel'] }}</output>
        @if (! is_null($clock['selectedLabel'])) <span class="hidden text-note text-ink-soft sm:block">Só as reservas da mesa {{ $clock['selectedLabel'] }}</span> @endif
        <button type="button" class="button" x-ref="clockReturn" x-on:click="returnToNow" hidden>Voltar para agora</button>
    </div>
    <svg class="clock-marks max-md:-mt-4" width="100%" height="52" aria-hidden="true">
        @foreach ($clock['pins'] as $pin)
            <line x1="{{ $pin['x'] }}%" x2="{{ $pin['x'] }}%" y1="52" y2="{{ $pin['top'] }}" />
            <circle cx="{{ $pin['x'] }}%" cy="{{ $pin['top'] }}" r="4" />
            <text class="hidden md:block" x="{{ $pin['x'] }}%" y="{{ $pin['top'] - 8 }}">{{ $pin['count'] }}</text>
        @endforeach
        @foreach ($clock['bars'] as $bar)
            <rect x="{{ $bar['x'] }}%" y="24" width="{{ $bar['width'] }}%" height="20" rx="3" @if ($bar['isPresent']) data-present @endif />
        @endforeach
    </svg>
    <p class="sr-only">
        @foreach ($clock['pins'] as $pin) {{ $pin['time'] }}: {{ $pin['count'] === 1 ? '1 reserva' : $pin['count'].' reservas' }}. @endforeach
    </p>
    <input
        type="range" id="night-clock" class="clock-range" x-ref="clock"
        min="0" max="{{ $clock['last'] }}" step="{{ $clock['step'] }}" value="{{ $clock['nowValue'] }}"
        aria-label="Hora mostrada na planta" aria-valuetext="{{ $clock['nowLabel'] }}"
        data-opens="{{ $clock['opens'] }}" data-now="{{ $clock['nowValue'] }}" data-is-open="{{ $clock['isOpen'] ? 'yes' : 'no' }}" data-steps="{{ $clock['stepsJson'] }}"
        x-on:input="slide" x-on:change="settle" x-on:keydown="turn"
    >
    <svg class="clock-marks" width="100%" height="20" aria-hidden="true">
        @foreach ($clock['hours'] as $hour)
            <text x="{{ $hour['x'] }}%" y="15">{{ $hour['label'] }}</text>
        @endforeach
    </svg>
</section>
