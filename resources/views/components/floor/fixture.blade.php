@props(['fixture'])
<rect class="ring" x="-6" y="-6" width="{{ $fixture['width'] + 12 }}" height="{{ $fixture['height'] + 12 }}" rx="4" />
<rect width="{{ $fixture['width'] }}" height="{{ $fixture['height'] }}" rx="2" />
<text
    x="{{ $fixture['width'] / 2 }}" y="{{ $fixture['height'] / 2 }}"
    @if ($fixture['height'] > $fixture['width']) transform="rotate(-90 {{ $fixture['width'] / 2 }} {{ $fixture['height'] / 2 }})" @endif
>{{ $fixture['label'] }}</text>
