Olá, {!! $guestName !!}.

Sua reserva está confirmada:

{!! $when !!}
{{ $partySize }} {{ $partySize === 1 ? 'pessoa' : 'pessoas' }}

Para ver ou cancelar a reserva, abra:
{!! $address !!}

O cancelamento por este link vai até {{ $cancelUntilMinutes }} min antes do horário. Quem tem o link pode cancelar a reserva: não repasse.

{!! $venueName !!}
@if (! is_null($venuePhone))
Telefone: {!! $venuePhone !!}
@endif
