<section class="grid gap-5" aria-labelledby="notices-title">
    <div>
        <h2 id="notices-title">Avisos desta noite</h2>
        <p class="text-ink-soft">Nos últimos 30 dias, {{ $history }}.</p>
    </div>

    <x-ui.outcome :notice="$notice" :problem="$problem" />

    @if (! $hasNotices)
        <p>Nenhum aviso hoje. Cada reserva e cada chamada da fila aparecem aqui, com o texto que foi para o cliente.</p>
    @else
        <div class="flex flex-wrap gap-2" role="group" aria-label="Filtrar avisos por estado">
            @foreach ($filters as $filter)
                <button
                    type="button"
                    wire:key="notice-filter-{{ $filter['value'] }}"
                    wire:click="filter('{{ $filter['value'] }}')"
                    aria-pressed="{{ $status === $filter['value'] ? 'true' : 'false' }}"
                    @class(['button', 'border-ink bg-ink text-on-lit' => $status === $filter['value']])
                >{{ $filter['label'] }} <span class="font-normal tabular-nums">{{ $filter['count'] }}</span></button>
            @endforeach
        </div>

        <ul class="border-t border-brass">
            @foreach ($rows as $row)
                <li class="grid gap-3 border-b border-line py-3" wire:key="notice-{{ $row['id'] }}">
                    <div class="grid items-center gap-x-6 gap-y-2 md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto]">
                        <div class="min-w-0">
                            <p class="font-semibold wrap-anywhere">{{ $row['kind'] }}, {{ $row['name'] }}</p>
                            <p class="text-ink-soft wrap-anywhere">{{ $row['recipient'] }}</p>
                        </div>
                        <div>
                            <p class="flex items-center gap-2 font-semibold"><x-notice.icon :status="$row['status']" />{{ $row['statusLabel'] }}</p>
                            @if (! is_null($row['detail'])) <p class="text-note text-ink-soft">{{ $row['detail'] }}</p> @endif
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button type="button" class="button" wire:click="toggle({{ $row['id'] }})" aria-expanded="{{ $row['isOpen'] ? 'true' : 'false' }}" aria-label="{{ $row['isOpen'] ? 'Fechar' : 'Ver' }} o texto do aviso de {{ $row['name'] }}">{{ $row['isOpen'] ? 'Fechar' : 'Ver texto' }}</button>
                            @if ($row['canResend'])
                                <button type="button" class="button" wire:click="resend({{ $row['id'] }})" wire:loading.attr="disabled" aria-label="Reenviar o aviso de {{ $row['name'] }}">Reenviar</button>
                            @endif
                        </div>
                    </div>
                    @if ($row['isOpen'] && ! is_null($message))
                        <div class="grid max-w-prose gap-2 border border-brass p-4">
                            <p class="font-semibold wrap-anywhere">{{ $message['subject'] }}</p>
                            <p class="whitespace-pre-line wrap-anywhere">{{ $message['text'] }}</p>
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
        @if (empty($rows)) <p>Nenhum aviso neste estado.</p> @endif
        @if ($hidden > 0) <button type="button" class="button justify-self-start" wire:click="showAll">Mostrar mais {{ $hidden }}</button> @endif
    @endif
</section>
