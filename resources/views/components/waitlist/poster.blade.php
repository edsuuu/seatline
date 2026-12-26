<div class="grid gap-6">
    <div class="flex flex-wrap items-end justify-between gap-4 print:hidden" x-data="poster">
        <div>
            <h1 class="text-menu">Cartaz da porta</h1>
            <p>Imprima e deixe na altura dos olhos. O código leva para a página de entrada na fila.</p>
        </div>
        <button type="button" class="button button-primary" x-on:click="print"><x-icon.printer />Imprimir</button>
    </div>

    {{-- Papel é claro: a folha usa o tema claro mesmo com o painel no escuro. --}}
    <article data-theme="light" class="menu-card mx-auto grid w-full max-w-3xl content-center justify-items-center gap-8 px-6 py-12 text-center text-ink sm:px-12 sm:py-16 print:min-h-[90vh]">
        <p class="font-title text-title font-semibold wrap-anywhere">{{ $venueName }}</p>
        <h2 class="text-menu print:text-7xl">Entre na fila pelo celular</h2>
        <x-qr-code :address="$address" label="Código QR para entrar na fila" class="w-full max-w-96" />
        <p class="max-w-md text-title">Aponte a câmera para o código e diga seu nome e quantas pessoas vieram. A página mostra a sua posição e avisa quando a mesa estiver pronta.</p>
        <p class="wrap-anywhere">{{ $shortAddress }}</p>
        <p class="border-t border-brass pt-6">Sem celular? A recepção inclui você.</p>
    </article>
</div>
