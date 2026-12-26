@props(['icon' => 'triangle-alert'])
<div {{ $attributes->class(['notice']) }}>
    <x-dynamic-component :component="'icon.'.$icon" />
    <div class="min-w-0 flex-1">{{ $slot }}</div>
</div>
