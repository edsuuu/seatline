<?php

declare(strict_types=1);

namespace App\Console\Dev;

use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use PDO;
use PDOException;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * PostgreSQL descartável para testes, com os binários que o pacote embedded-postgres traz do npm.
 */
final class WithPostgresCommand extends Command
{
    private const int PORT = 4371;

    protected $signature = 'seatline:with-postgres {line* : comando a rodar, depois de --}';

    protected $description = 'Sobe um PostgreSQL de teste na porta 4371, roda o comando com o banco apontado para ele e encerra';

    public function handle(): int
    {
        $binaries = glob(base_path('node_modules/@embedded-postgres/*/native/bin')) ?: [];
        if (app()->isProduction() || empty($binaries)) {
            $this->error('Só fora de produção e com o pacote embedded-postgres instalado (npm ci).');

            return self::FAILURE;
        }

        $directory = sys_get_temp_dir().'/seatline-pg-'.bin2hex(random_bytes(6));
        mkdir($directory, 0700);
        $server = new Process([
            "{$binaries[0]}/postgres", '-D', "{$directory}/data", '-p', (string) self::PORT, '-k', $directory,
            '-c', 'listen_addresses=127.0.0.1', '-c', 'fsync=off', '-c', 'max_connections=120',
            // Ninguém lê a saída do servidor durante o comando: com o cano cheio de avisos de chave repetida, ele para.
            '-c', 'log_min_messages=fatal',
        ], timeout: null);

        try {
            new Process(["{$binaries[0]}/initdb", '-D', "{$directory}/data", '-U', 'seatline', '-A', 'trust', '-E', 'UTF8', '--locale=C'])->mustRun();
            $server->start();
            $this->createDatabase($server);

            // O .env e o ambiente desta aplicação não podem vazar para o comando: a suíte usa o .env.testing.
            $inherited = File::exists(base_path('.env')) ? array_fill_keys(array_keys(Dotenv::parse(File::get(base_path('.env')))), false) : [];
            $command = new Process((array) $this->argument('line'), base_path(), [
                ...$inherited,
                'APP_ENV' => false,
                'DB_CONNECTION' => 'pgsql',
                'DB_HOST' => '127.0.0.1',
                'DB_PORT' => (string) self::PORT,
                'DB_DATABASE' => 'seatline',
                'DB_USERNAME' => 'seatline',
            ], null, null);

            return $command->run(fn (string $type, string $output) => $this->output->write($output));
        } finally {
            $server->stop(10, SIGINT);
            File::deleteDirectory($directory);
        }
    }

    private function createDatabase(Process $server): void
    {
        $deadline = microtime(true) + 20;
        while ($server->isRunning() && microtime(true) < $deadline) {
            try {
                new PDO('pgsql:host=127.0.0.1;port='.self::PORT.';dbname=postgres', 'seatline')->exec('CREATE DATABASE seatline');

                return;
            } catch (PDOException) {
                // Ainda subindo.
                usleep(200_000);
            }
        }

        throw new RuntimeException('O PostgreSQL não subiu: '.$server->getErrorOutput());
    }
}
