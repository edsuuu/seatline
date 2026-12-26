{{-- A mesa do grupo: apagada enquanto espera, acesa quando chamam. --}}
@props(['size', 'chairs', 'figure', 'unit' => null, 'label', 'isLit' => false])
<svg {{ $attributes->class(['pointer-events-none']) }} viewBox="-20 -20 {{ $size + 40 }} {{ $size + 40 }}" role="img" aria-label="{{ $label }}">
    <g class="dining-table" data-state="{{ $isLit ? 'seated' : 'free' }}">
        @foreach ($chairs as $chair)
            <rect class="chair" x="-13" y="-4" width="26" height="8" rx="4" transform="translate({{ $chair['x'] }} {{ $chair['y'] }}) rotate({{ $chair['angle'] }})" />
        @endforeach
        <circle class="top" cx="{{ $size / 2 }}" cy="{{ $size / 2 }}" r="{{ $size / 2 }}" />
        <text class="font-title text-[4.75rem] font-semibold" x="{{ $size / 2 }}" y="{{ is_null($unit) ? 106 : 96 }}">{{ $figure }}</text>
        @if (! is_null($unit)) <text class="text-[1.25rem] font-semibold" x="{{ $size / 2 }}" y="126">{{ $unit }}</text> @endif
    </g>
</svg>
