Olá, {!! $guestName !!}.

Esta reserva foi cancelada:

{!! $when !!}
{{ $partySize }} {{ $partySize === 1 ? 'pessoa' : 'pessoas' }}

Se não foi você, fale com a casa.

{!! $venueName !!}
@if (! is_null($venuePhone))
Telefone: {!! $venuePhone !!}
@endif
