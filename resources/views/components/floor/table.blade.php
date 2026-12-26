@props(['table'])
<g
    {{ $attributes->class(['dining-table']) }}
    data-table-id="{{ $table['id'] }}"
    data-label="{{ $table['label'] }}"
    data-state="{{ $table['state'] }}"
    transform="translate({{ $table['x'] }} {{ $table['y'] }})"
    tabindex="0"
    role="button"
    aria-pressed="{{ $table['isSelected'] ? 'true' : 'false' }}"
    aria-label="{{ $table['name'] }}, {{ $table['words'] }}"
>
    <rect class="ring" x="-19" y="-19" width="{{ $table['width'] + 38 }}" height="{{ $table['height'] + 38 }}" rx="8" />
    @foreach ($table['chairs'] as $chair)
        <rect class="chair" x="-13" y="-4" width="26" height="8" rx="4" transform="translate({{ $chair['x'] }} {{ $chair['y'] }}) rotate({{ $chair['angle'] }})" />
    @endforeach
    @if ($table['shape'] === 'round')
        <circle class="top" cx="{{ $table['width'] / 2 }}" cy="{{ $table['height'] / 2 }}" r="{{ $table['width'] / 2 }}" />
    @else
        <rect class="top" width="{{ $table['width'] }}" height="{{ $table['height'] }}" rx="4" />
    @endif
    <g transform="translate({{ $table['width'] / 2 }} {{ $table['height'] / 2 }})">
        <use class="sign-icon" href="#sign-{{ $table['state'] }}" x="-8" y="-35" width="16" height="16" />
        <text class="number" y="6">{{ $table['label'] }}</text>
        <text class="sign" y="25">{{ $table['sign'] }}</text>
    </g>
    @if ($table['isTroubled'])
        <g class="trouble" transform="translate({{ $table['width'] - 4 }} 4)">
            <circle r="16" />
            <x-icon.triangle-alert x="-9" y="-10" width="18" height="18" />
        </g>
    @endif
</g>
