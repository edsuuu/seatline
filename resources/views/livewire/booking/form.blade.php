<div>
    <h1>{{ $venueName ?? 'Reservas' }}</h1>

    @if (! $isOpen)
        <p>Esta casa ainda não abriu reservas.</p>
    @else
        <form wire:submit="confirm" novalidate>
            <div class="fields">
                <label>
                    Data
                    <input type="date" wire:model.live="date" min="{{ $firstDate }}" max="{{ $lastDate }}" required>
                </label>
                <label>
                    Pessoas
                    <input type="number" wire:model.live.debounce.300ms="partySize" min="1" max="{{ $maximumParty }}" inputmode="numeric" required>
                </label>
            </div>
            @error('date') <p class="problem" role="alert">{{ $message }}</p> @enderror
            @error('partySize') <p class="problem" role="alert">{{ $message }}</p> @enderror

            @forelse ($periods as $periodName => $starts)
                <fieldset wire:key="period-{{ $periodName }}">
                    <legend>{{ $periodName }}</legend>
                    <div class="times">
                        @foreach ($starts as $start)
                            <label class="time" wire:key="start-{{ $start['slot'] }}">
                                <input type="radio" name="startSlot" wire:model="startSlot" value="{{ $start['slot'] }}">
                                <span>{{ $start['label'] }}</span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @empty
                <p>Nenhum horário livre para esta data e este número de pessoas. Pelo link, o máximo é {{ $maximumParty }}.</p>
            @endforelse
            @error('startSlot') <p class="problem" role="alert">{{ $message }}</p> @enderror

            <div class="fields">
                <label>
                    Nome
                    <input type="text" wire:model="guestName" autocomplete="name" maxlength="120" required>
                </label>
                <label>
                    E-mail
                    <input type="email" wire:model="guestEmail" autocomplete="email" maxlength="255">
                </label>
                <label>
                    Telefone
                    <input type="tel" wire:model="guestPhone" autocomplete="tel" maxlength="30">
                </label>
            </div>
            @error('guestName') <p class="problem" role="alert">{{ $message }}</p> @enderror
            @error('guestEmail') <p class="problem" role="alert">{{ $message }}</p> @enderror
            @error('guestPhone') <p class="problem" role="alert">{{ $message }}</p> @enderror

            <button type="submit" wire:loading.attr="disabled" wire:target="confirm">Confirmar reserva</button>
        </form>
    @endif
</div>
