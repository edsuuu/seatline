{{-- Salão parado, só desenho: não mostra a casa de verdade. --}}
<svg {{ $attributes->class(['pointer-events-none']) }} viewBox="0 0 560 720" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
    @foreach ($tables as $table)
        <g class="dining-table" data-state="{{ $table['state'] }}" transform="translate({{ $table['x'] }} {{ $table['y'] }})">
            @foreach ($table['chairs'] as $chair)
                <rect class="chair" x="-13" y="-4" width="26" height="8" rx="4" transform="translate({{ $chair['x'] }} {{ $chair['y'] }}) rotate({{ $chair['angle'] }})" />
            @endforeach
            @if ($table['shape'] === 'round')
                <circle class="top" cx="{{ $table['width'] / 2 }}" cy="{{ $table['height'] / 2 }}" r="{{ $table['width'] / 2 }}" />
            @else
                <rect class="top" width="{{ $table['width'] }}" height="{{ $table['height'] }}" rx="4" />
            @endif
        </g>
    @endforeach
</svg>
