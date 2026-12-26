@props(['name'])
@error($name)
    <p id="{{ $name }}-error" class="field-error" role="alert"><x-icon.triangle-alert class="mt-0.5" />{{ $message }}</p>
@enderror
