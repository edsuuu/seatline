@props(['id', 'name'])
<div class="grid grid-cols-2 gap-2">
    <button type="button" class="button button-primary col-span-2" wire:click="seatGroup({{ $id }})" wire:loading.attr="disabled" aria-label="Sentar {{ $name }}">Sentar</button>
    <button type="button" class="button px-2" wire:click="undoCall({{ $id }})" aria-label="Desfazer a chamada de {{ $name }}">Desfazer</button>
    <button type="button" class="button px-2" wire:click="removeGroup({{ $id }})" wire:confirm="Tirar {{ $name }} da fila? A mesa volta a ficar livre." aria-label="Tirar da fila: {{ $name }}">Tirar da fila</button>
</div>
