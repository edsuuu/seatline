@props(['label', 'name', 'hint' => null])
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" {{ $attributes->class(['control']) }} @error($name) aria-invalid="true" aria-describedby="{{ $name }}-error" @enderror>
    @if (! is_null($hint)) <p class="text-note text-ink-soft">{{ $hint }}</p> @endif
    <x-ui.error :name="$name" />
</div>
