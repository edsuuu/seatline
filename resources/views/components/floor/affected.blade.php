@props(['affected', 'what', 'confirm'])
<div class="grid gap-3 border border-brass p-3" role="alert">
    <p><strong>{{ $what }} tem reserva marcada.</strong> Se sair de uso, elas continuam valendo aqui. Para trocar a mesa de uma, abra o dia dela em Reservas e toque em Alterar.</p>
    <ul class="grid gap-2">
        @foreach ($affected as $reservation)
            <li wire:key="affected-{{ $reservation['id'] }}">
                <span class="block font-semibold wrap-anywhere">{{ $reservation['name'] }}, {{ $reservation['party'] }}</span>
                <span class="block text-note text-ink-soft">{{ $reservation['when'] }}</span>
            </li>
        @endforeach
    </ul>
    <button type="button" class="button button-primary" wire:click="{{ $confirm }}">Tirar de uso mesmo assim</button>
    <button type="button" class="button" wire:click="keepPending">Manter em uso</button>
</div>
