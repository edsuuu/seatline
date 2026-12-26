<div>
    <h1>{{ $venueName }}</h1>
    <p>{{ $guestName }}, sua reserva:</p>
    <dl>
        <dt>Situação</dt><dd>{{ $statusLabel }}</dd>
        <dt>Dia</dt><dd>{{ $dateLabel }}</dd>
        <dt>Horário</dt><dd>{{ $timeLabel }}</dd>
        <dt>Pessoas</dt><dd>{{ $partySize }}</dd>
    </dl>
    <p>Guarde o endereço desta página: é o link da sua reserva.</p>
    @if (! is_null($venuePhone))
        <p>Telefone da casa: {{ $venuePhone }}</p>
    @endif
</div>
