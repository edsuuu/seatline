Olá, {!! $guestName !!}.

Você está na fila, grupo de {{ $partySize }} {{ $partySize === 1 ? 'pessoa' : 'pessoas' }}.
@if (! is_null($low))
Espera estimada na entrada: de {{ $low }} a {{ $high }} min.
@if ($isInitial)
É uma estimativa inicial: a casa ainda tem poucas medidas para o tamanho do seu grupo.
@endif
@endif

Acompanhe a sua posição e a espera de agora em:
{!! $address !!}

{!! $venueName !!}
@if (! is_null($venuePhone))
Telefone: {!! $venuePhone !!}
@endif
