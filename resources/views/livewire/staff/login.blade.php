<div>
    <h1>Entrar no painel</h1>
    <form wire:submit="login" novalidate>
        <div class="fields">
            <label>
                E-mail
                <input type="email" wire:model="email" autocomplete="username" required>
            </label>
            <label>
                Senha
                <input type="password" wire:model="password" autocomplete="current-password" required>
            </label>
        </div>
        @error('email') <p class="problem" role="alert">{{ $message }}</p> @enderror
        @error('password') <p class="problem" role="alert">{{ $message }}</p> @enderror
        <button type="submit" wire:loading.attr="disabled">Entrar</button>
    </form>
</div>
