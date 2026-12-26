<?php

declare(strict_types=1);

namespace Tests\Race;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Corrida com processos reais: banco em arquivo (ou o servidor do ambiente) e sem RefreshDatabase, porque a
 * transação do teste esconderia as linhas dos outros processos.
 */
abstract class RaceTestCase extends TestCase
{
    public const int PROCESSES = 40;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/seatline-race-'.bin2hex(random_bytes(6));
        mkdir($this->directory);

        if (in_array(getenv('DB_CONNECTION'), [false, 'sqlite'], true)) {
            $this->setEnvironment('DB_DATABASE', "{$this->directory}/race.sqlite");
            touch("{$this->directory}/race.sqlite");
        }

        parent::setUp();
        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::disconnect();
        parent::tearDown();

        foreach (glob("{$this->directory}/*") ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    /**
     * Larga um processo por carga, todos no mesmo instante, e devolve o que cada um respondeu.
     *
     * @param  list<array<string, mixed>>  $payloads
     * @return list<array<string, mixed>>
     */
    public function race(string $scenario, array $payloads): array
    {
        $processes = [];
        foreach ($payloads as $index => $payload) {
            $payload += ['now' => now()->toIso8601String(), 'racers' => count($payloads)];
            $process = new Process([PHP_BINARY, __DIR__.'/worker.php', $scenario, (string) $index, $this->directory, json_encode($payload, JSON_THROW_ON_ERROR)]);
            $process->setTimeout(120);
            $process->start();
            $processes[] = $process;
        }

        try {
            $this->waitForFiles('ready', count($payloads));
            touch("{$this->directory}/go");

            $results = [];
            foreach ($processes as $process) {
                while ($process->isRunning()) {
                    usleep(2000);
                }
                $results[] = $process->isSuccessful()
                    ? json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR)
                    : ['outcome' => 'crashed', 'exitCode' => $process->getExitCode(), 'error' => $process->getErrorOutput().$process->getOutput()];
            }

            return $results;
        } finally {
            foreach ($processes as $process) {
                $process->stop(0);
            }
            foreach (glob("{$this->directory}/{ready,checked,go}*", GLOB_BRACE) ?: [] as $file) {
                unlink($file);
            }
        }
    }

    /**
     * Nenhuma reserva com parte dos quartos, nenhum quarto futuro de reserva encerrada, nenhuma mesa tomada por
     * quem não está sentado. A mesa com dois quartos iguais o próprio banco impede.
     */
    public function assertNoLooseSlots(): void
    {
        $partial = DB::table('reservations')
            ->whereIn('status', ['booked'])
            ->whereRaw('(select count(*) from table_slots where reservation_id = reservations.id) <> slot_count')
            ->count();
        $finished = DB::table('table_slots')
            ->join('reservations', 'reservations.id', '=', 'table_slots.reservation_id')
            ->whereIn('reservations.status', ['completed', 'cancelled', 'no_show'])
            ->where('slot', '>=', intdiv((int) now()->getTimestamp(), 900))
            ->count();
        $wronglySeated = DB::table('dining_tables')
            ->join('reservations', 'reservations.id', '=', 'dining_tables.seated_reservation_id')
            ->where('reservations.status', '<>', 'seated')
            ->count();

        expect([$partial, $finished, $wronglySeated])->toBe([0, 0, 0]);
    }

    private function waitForFiles(string $prefix, int $expected): void
    {
        $deadline = microtime(true) + 90;
        while (count(glob("{$this->directory}/{$prefix}.*") ?: []) < $expected) {
            if (microtime(true) > $deadline) {
                throw new RuntimeException("Só parte dos {$expected} processos chegou em {$prefix}.");
            }
            usleep(5000);
        }
    }

    private function setEnvironment(string $name, string $value): void
    {
        putenv("{$name}={$value}");
        $_ENV[$name] = $_SERVER[$name] = $value;
    }
}
