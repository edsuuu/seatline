<div class="grid gap-8">
    <h1 class="text-menu">Relatório</h1>
    @if (empty($periods)) <p>A casa ainda não foi criada. Rode <code>php artisan seatline:install</code>.</p> @endif
    <div class="grid gap-10 lg:grid-cols-2 lg:gap-16">
        @foreach ($periods as $period)
            <section class="grid content-start gap-4" wire:key="period-{{ $period['title'] }}">
                <h2 class="border-b border-brass pb-3">{{ $period['title'] }}</h2>
                <div>
                    <h3>Acerto da espera</h3>
                    @if (! is_null($period['accuracy'])) <p class="font-title text-menu font-semibold">{{ $period['accuracy'] }}</p> @endif
                    <p class="mt-1">{{ $period['accuracyNote'] }}</p>
                </div>
                <dl class="border-t border-line">
                    @foreach ($period['lines'] as $line)
                        <div class="flex items-baseline justify-between gap-4 border-b border-line py-3">
                            <dt>{{ $line['label'] }}</dt>
                            <dd class="text-title font-semibold whitespace-nowrap tabular-nums">{{ $line['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endforeach
    </div>
</div>
