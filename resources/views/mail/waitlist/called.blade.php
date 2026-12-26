Olá, {!! $guestName !!}.

Sua mesa está pronta. Apresente-se na recepção: ela fica guardada por {{ $minutes }} min a partir da chamada.

O tempo que falta aparece em:
{!! $address !!}

{!! $venueName !!}
@if (! is_null($venuePhone))
Telefone: {!! $venuePhone !!}
@endif
