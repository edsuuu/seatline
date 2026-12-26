@props(['place'])
<button type="button" class="grid w-full grid-cols-[2rem_minmax(0,1fr)] gap-x-2 py-2.5 text-left hover:underline" wire:click="toggle({{ $place['id'] }})" aria-expanded="{{ $place['isOpen'] ? 'true' : 'false' }}">
    <span class="font-title text-title font-semibold tabular-nums"><span class="sr-only">Posição </span>{{ $place['position'] }}</span>
    <span class="min-w-0">
        <span class="block font-semibold wrap-anywhere">{{ $place['name'] }}</span>
        <span class="block text-note text-ink-soft">{{ $place['party'] }}, esperando há {{ $place['waited'] }} min</span>
        {{ $slot }}
    </span>
</button>
