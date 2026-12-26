<div class="grid gap-8">
    <h1 class="text-menu">Relatório</h1>
    <div class="grid gap-10 lg:grid-cols-2 lg:gap-16">
        @foreach ($periods as $period)
            <section wire:key="period-{{ $period['title'] }}">
                <h2 class="border-b border-brass pb-3">{{ $period['title'] }}</h2>
                <dl>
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
