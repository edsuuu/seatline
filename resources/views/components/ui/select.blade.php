@props(['label', 'name'])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <select id="{{ $name }}" name="{{ $name }}" {{ $attributes->class(['control']) }}>{{ $slot }}</select>
    <x-ui.error :name="$name" />
</div>
