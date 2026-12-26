<?php

declare(strict_types=1);

namespace App\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

final class UserCommand extends Command
{
    use AsksPassword;

    protected $signature = 'seatline:user';

    protected $description = 'Cria um acesso ou troca a senha e o papel de um que já existe';

    public function handle(): int
    {
        $email = mb_strtolower(mb_trim((string) $this->ask('E-mail')));
        if (Validator::make(['email' => $email], ['email' => ['required', 'email', 'max:255']])->fails()) {
            $this->error('E-mail inválido.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();
        $name = mb_trim((string) $this->ask('Nome', $user?->name));
        if ($name === '') {
            $this->error('Nome inválido.');

            return self::FAILURE;
        }

        $role = $this->choice('Papel', ['host' => 'recepção', 'manager' => 'gerente'], $user->role ?? 'host');
        $password = $this->askPassword();
        if (is_null($password)) {
            return self::FAILURE;
        }

        User::query()->updateOrCreate(['email' => $email], ['name' => $name, 'role' => $role, 'password' => $password]);
        $this->info(is_null($user) ? 'Acesso criado.' : 'Acesso atualizado.');

        return self::SUCCESS;
    }
}
