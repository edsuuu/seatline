<div wire:poll.5s>
    @if (is_null($venueName))
        <h1>Salão</h1>
        <p>A casa ainda não foi criada. Rode <code>php artisan seatline:install</code>.</p>
    @else
        <h1>{{ $venueName }}, {{ $nowLabel }}</h1>

        <div aria-live="polite">
            @if ($notice !== '') <p class="notice">{{ $notice }}</p> @endif
            @if ($problem !== '') <p class="problem">{{ $problem }}</p> @endif
        </div>

        <h2>Mesas</h2>
        @if (empty($tables))
            <p>Nenhuma mesa cadastrada.</p>
        @endif
        <ul class="tables">
            @foreach ($tables as $table)
                <li wire:key="table-{{ $table['id'] }}" data-table="{{ $table['label'] }}">
                    <strong>Mesa {{ $table['label'] }}</strong>
                    <span>{{ $table['seats'] }} lugares</span>
                    <span>
                        @if (! $table['isActive'])
                            fora de uso
                        @elseif (! is_null($table['seatedMinutes']))
                            ocupada há {{ $table['seatedMinutes'] }} min
                        @elseif (! is_null($table['nextTime']))
                            reservada às {{ $table['nextTime'] }}
                        @else
                            livre
                        @endif
                    </span>
                </li>
            @endforeach
        </ul>

        <h2>Reservas de hoje</h2>
        @if (empty($reservations))
            <p>Nenhuma reserva para hoje.</p>
        @endif
        <ul class="reservations">
            @foreach ($reservations as $reservation)
                <li wire:key="reservation-{{ $reservation['id'] }}">
                    <span>{{ $reservation['timeLabel'] }} · {{ $reservation['guestName'] }} · {{ $reservation['partySize'] }} pessoas · mesa {{ $reservation['tableLabel'] }}</span>
                    @if ($reservation['isSeated'])
                        <button type="button" wire:click="release({{ $reservation['id'] }})" aria-label="Liberar a mesa de {{ $reservation['guestName'] }}">Liberar</button>
                    @else
                        <button type="button" wire:click="seat({{ $reservation['id'] }})" aria-label="Sentar {{ $reservation['guestName'] }}">Sentar</button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    <button type="button" wire:click="logout">Sair</button>
</div>
