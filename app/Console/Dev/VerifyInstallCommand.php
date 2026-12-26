<?php

declare(strict_types=1);

namespace App\Console\Dev;

use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Instala do zero numa pasta temporária, como quem acabou de clonar, e confere as duas portas de entrada por HTTP. Não
 * lê nem escreve na casa desta pasta, por isso roda até sem .env.
 */
final class VerifyInstallCommand extends Command
{
    private const int PORT = 4370;

    private const int BOOT_SECONDS = 60;

    protected $signature = 'seatline:verify-install';

    protected $description = 'Clona o último commit numa pasta temporária, roda composer setup, sobe a casa de exemplo na porta 4370 e confere as páginas';

    public function handle(): int
    {
        if ($this->isPortOpen()) {
            $this->error('A porta '.self::PORT.' está ocupada.');

            return self::FAILURE;
        }

        $directory = sys_get_temp_dir().'/seatline-install-'.bin2hex(random_bytes(6));
        // O .env e o ambiente daqui não podem vazar: a cópia tem de se virar com o .env.example.
        $inherited = File::exists(base_path('.env')) ? array_keys(Dotenv::parse(File::get(base_path('.env')))) : [];
        $environment = array_fill_keys([...$inherited, 'APP_ENV', 'APP_KEY', 'DB_CONNECTION', 'DB_DATABASE'], false);
        $server = new Process(['composer', 'dev'], $directory, $environment, null, null);

        try {
            // Só o que está em commit: é o que outra pessoa recebe.
            new Process(['git', 'clone', '--quiet', '--no-hardlinks', '--depth=1', 'file://'.base_path(), $directory])->mustRun();
            new Process(['composer', 'setup', '--no-interaction'], $directory, $environment, null, 900)
                ->mustRun(fn (string $type, string $output) => $this->output->write($output));

            $server->start();
            $this->check($server);
        } catch (ProcessFailedException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } finally {
            if ($server->isRunning()) {
                $this->stopTree((int) $server->getPid());
            }
            File::deleteDirectory($directory);
        }

        if ($this->isPortOpen() || is_dir($directory)) {
            $this->error('Sobrou processo na porta '.self::PORT." ou a pasta {$directory}.");

            return self::FAILURE;
        }

        $this->info('Instalação conferida. Nenhum processo nem pasta sobrou.');

        return self::SUCCESS;
    }

    private function check(Process $server): void
    {
        $deadline = microtime(true) + self::BOOT_SECONDS;
        while (! $this->isPortOpen()) {
            if (! $server->isRunning() || microtime(true) > $deadline) {
                throw new RuntimeException('O servidor não subiu: '.$server->getErrorOutput());
            }
            usleep(200_000);
        }

        foreach (['/reservar' => 'Casa Lamparim', '/painel' => 'Entrar'] as $path => $text) {
            try {
                $response = Http::timeout(30)->get('http://127.0.0.1:'.self::PORT.$path);
            } catch (ConnectionException $exception) {
                throw new RuntimeException("{$path} não respondeu: {$exception->getMessage()}", previous: $exception);
            }

            if (! $response->ok() || ! str_contains($response->body(), $text)) {
                throw new RuntimeException("{$path} respondeu {$response->status()} sem \"{$text}\".");
            }
            $this->info("{$path}: {$response->status()}, com \"{$text}\".");
        }
    }

    /**
     * Encerra o processo e os filhos dele pelo PID. O composer dev abre o agendador e o servidor, e o servidor abre outro.
     */
    private function stopTree(int $pid): void
    {
        $pids = [$pid];
        for ($index = 0; $index < count($pids); $index++) {
            $children = new Process(['pgrep', '-P', (string) $pids[$index]]);
            $children->run();
            $pids = [...$pids, ...array_map(intval(...), preg_split('/\s+/', $children->getOutput(), flags: PREG_SPLIT_NO_EMPTY) ?: [])];
        }

        new Process(['kill', ...array_map(strval(...), $pids)])->run();
        $deadline = microtime(true) + 10;
        while ($this->isPortOpen() && microtime(true) < $deadline) {
            usleep(100_000);
        }
        new Process(['kill', '-9', ...array_map(strval(...), $pids)])->run();
    }

    private function isPortOpen(): bool
    {
        try {
            $socket = fsockopen('127.0.0.1', self::PORT, $code, $message, 0.5);
        } catch (Throwable) {
            // Laravel transforma o aviso de conexão recusada em exceção: é a resposta esperada com a porta livre.
            return false;
        }

        return $socket !== false && fclose($socket);
    }
}
