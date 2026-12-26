@props(['label', 'name', 'hint' => null])
<x-ui.input :label="$label" :name="'values.'.$name" type="number" inputmode="numeric" min="0" :wire:model="'values.'.$name" :hint="$hint" />
