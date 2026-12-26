@props(['address'])
<div class="grid gap-2" x-data="reveal">
    <x-qr-code :address="$address" label="Código QR da página deste grupo na fila" class="mx-auto w-full max-w-64" />
    <p class="text-note">O grupo aponta a câmera do celular para o código e acompanha a fila por ali.</p>
    <a class="inline-flex min-h-11 items-center text-note wrap-anywhere" href="{{ $address }}" target="_blank" rel="noopener">Abrir a página do grupo</a>
</div>
