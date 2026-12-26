<x-ui.input label="O que é" name="fixtureLabel" type="text" maxlength="30" autocomplete="off" wire:model="fixtureLabel" />
<div class="grid grid-cols-2 items-start gap-2">
    <x-ui.input label="Largura" name="fixtureWidth" type="number" inputmode="numeric" min="20" max="1000" step="10" wire:model="fixtureWidth" />
    <x-ui.input label="Altura" name="fixtureHeight" type="number" inputmode="numeric" min="20" max="1000" step="10" wire:model="fixtureHeight" />
</div>
