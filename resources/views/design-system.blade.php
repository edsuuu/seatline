<x-guest-layout title="Componentes">
    <div class="grid gap-12">
        <h1 class="text-menu">Componentes do Seatline</h1>
        <section class="grid gap-4">
            <h2>Cores</h2>
            <ul class="grid grid-cols-2 gap-4 md:grid-cols-4">
                @foreach ($colors as $token => $role)
                    <li class="grid gap-2">
                        <span @class([
                            'h-16 border border-ink-soft',
                            'bg-ground' => $token === 'ground', 'bg-ink' => $token === 'ink', 'bg-ink-soft' => $token === 'ink-soft', 'bg-accent' => $token === 'accent',
                            'bg-on-accent' => $token === 'on-accent', 'bg-line' => $token === 'line', 'bg-brass' => $token === 'brass', 'bg-on-lit' => $token === 'on-lit',
                        ])></span>
                        <span>{{ $role }}<br><code class="text-ink-soft">{{ $token }}</code></span>
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="grid gap-4">
            <h2>Contraste</h2>
            <ul id="contrast" class="grid gap-2 md:grid-cols-2">
                <li class="bg-ground p-3 text-ink">Texto sobre o fundo</li>
                <li class="bg-ground p-3 text-ink-soft">Texto suave sobre o fundo</li>
                <li class="bg-ground p-3 text-accent">Destaque sobre o fundo</li>
                <li class="bg-ground p-3 text-brass">Contorno de mesa sobre o fundo</li>
                <li class="bg-accent p-3 text-on-accent">Texto sobre o destaque</li>
                <li class="bg-ink p-3 text-on-lit">Número sobre a mesa acesa</li>
                <li class="bg-line p-3 text-ink">Texto sobre a linha, nos elementos fixos</li>
            </ul>
        </section>
        <section class="grid gap-4">
            <h2>Mesa</h2>
            <ul class="grid grid-cols-2 gap-4 sm:grid-cols-4 lg:grid-cols-7">
                @foreach ($tables as $sample)
                    <li class="grid justify-items-center gap-2">
                        <x-floor.plan :plan="$sample['plan']" :label="$sample['title']" class="min-h-0! min-w-0!"><x-floor.table :table="$sample['table']" /></x-floor.plan>
                        {{ $sample['title'] }}
                    </li>
                @endforeach
            </ul>
        </section>
        <section class="grid gap-4">
            <h2>Botões e avisos</h2>
            <div class="flex flex-wrap gap-3">
                <button type="button" class="button button-primary">Sentar</button>
                <button type="button" class="button">Mover</button>
                <button type="button" class="button" disabled>Mover</button>
            </div>
            <x-ui.notice>Mesa 4 ainda ocupada: libere ou mova.</x-ui.notice>
            <x-ui.notice icon="check">Grupo na mesa.</x-ui.notice>
        </section>
        <section class="grid gap-4 sm:grid-cols-2">
            <x-ui.input label="Nome" name="sample-name" type="text" hint="Uma dica curta." />
            <x-ui.select label="Mesa" name="sample-table"><option>A menor que serve</option></x-ui.select>
            <div class="flex flex-wrap gap-3">
                <x-ui.plate name="sample" value="1" label="19:30" checked />
                <x-ui.plate name="sample" value="2" label="20:00" />
                <x-ui.plate name="sample" value="3" label="01:15" detail="depois de o relógio voltar" />
            </div>
        </section>
    </div>
</x-guest-layout>
