<?php

declare(strict_types=1);

namespace App\Console;

use App\Models\User;
use App\Models\Venue;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class InstallCommand extends Command
{
    use AsksPassword;

    protected $signature = 'seatline:install';

    protected $description = 'Cria a casa e o primeiro gerente';

    public function handle(): int
    {
        if (Venue::query()->exists()) {
            $this->error('A casa já existe. Para criar ou trocar um acesso, use seatline:user.');

            return self::FAILURE;
        }

        $input = [
            'venueName' => mb_trim((string) $this->ask('Nome da casa')),
            'timezone' => mb_trim((string) $this->ask('Fuso', 'America/Sao_Paulo')),
            'managerName' => mb_trim((string) $this->ask('Nome do gerente')),
            'email' => mb_strtolower(mb_trim((string) $this->ask('E-mail do gerente'))),
        ];
        $validator = Validator::make($input, [
            'venueName' => ['required', 'max:255'],
            'timezone' => ['required', 'timezone:all'],
            'managerName' => ['required', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
        ], [
            'venueName.*' => 'Nome da casa inválido.',
            'timezone.*' => 'Fuso inválido. Exemplo: America/Sao_Paulo.',
            'managerName.*' => 'Nome do gerente inválido.',
            'email.*' => 'E-mail inválido ou já usado.',
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $password = $this->askPassword();
        if (is_null($password)) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($input, $password): void {
            Venue::query()->create(['name' => $input['venueName'], 'timezone' => $input['timezone']]);
            User::query()->create([
                'name' => $input['managerName'],
                'email' => $input['email'],
                'password' => $password,
                'role' => 'manager',
            ]);
        });

        $this->info('Casa criada. Entre em '.route('staff.floor').' com o e-mail do gerente.');

        return self::SUCCESS;
    }
}
