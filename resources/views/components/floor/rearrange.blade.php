@props(['id', 'partySize', 'targets'])
<form class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2" wire:submit="move({{ $id }})">
    <x-ui.select label="Mover para" name="moveTo" wire:model="moveTo">
        <option value="">{{ empty($targets) ? 'Nenhuma mesa livre serve' : 'Escolha a mesa' }}</option>
        @foreach ($targets as $target)
            <option value="{{ $target['value'] }}">{{ $target['label'] }}</option>
        @endforeach
    </x-ui.select>
    <button class="button" @disabled(empty($targets))>Mover</button>
</form>

<form class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2" wire:submit="resize({{ $id }})">
    <x-ui.input label="Número de pessoas" name="newPartySize" type="number" inputmode="numeric" min="1" max="200" placeholder="{{ $partySize }}" wire:model="newPartySize" />
    <button class="button">Mudar</button>
</form>
