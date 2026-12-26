<div class="grid flex-1 gap-10 lg:grid-cols-2">
    <div class="grid content-center gap-8 lg:mx-auto lg:w-full lg:max-w-lg">
        <div>
            <h1 class="text-menu">Seatline</h1>
            <p class="text-ink-soft">Reservas e fila de espera para restaurantes</p>
        </div>
        <form wire:submit="login" novalidate class="grid gap-4">
            <h2>Entrar no painel</h2>
            <x-ui.input label="E-mail" name="email" type="email" autocomplete="username" wire:model="email" />
            <x-ui.input label="Senha" name="password" type="password" autocomplete="current-password" wire:model="password" />
            <button class="button button-primary" wire:loading.attr="disabled">Entrar</button>
        </form>
    </div>
    <x-floor.still class="hidden h-full max-h-200 w-full lg:block" />
</div>
