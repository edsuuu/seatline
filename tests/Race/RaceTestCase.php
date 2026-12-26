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
     * Larga um processo por carga, todos no mesmo instante, e devolve o que cada um respondeu. A carga pode trazer o
     * próprio cenário, para operações diferentes na mesma corrida.
     *
     * @param  list<array<string, mixed>>  $payloads
     * @return list<array<string, mixed>>
     */
    public function race(string $scenario, array $payloads): array
    {
        $processes = [];
        foreach ($payloads as $index => $payload) {
            $payload += ['now' => now()->toIso8601String(), 'racers' => count($payloads)];
            $process = new Process([PHP_BINARY, __DIR__.'/worker.php', $payload['scenario'] ?? $scenario, (string) $index, $this->directory, json_encode($payload, JSON_THROW_ON_ERROR)]);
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

    public function sentMails(): int
    {
        $log = "{$this->directory}/mail.log";

        return file_exists($log) ? count(file($log) ?: []) : 0;
    }

    /**
     * Conferência final de toda corrida: nenhuma mesa com dois quartos iguais, nenhuma reserva com parte dos quartos,
     * nenhum quarto futuro de reserva encerrada, nenhuma mesa tomada por quem não está sentado e nenhuma reserva
     * sentada sem mesa.
     */
    public function assertNoLooseSlots(): void
    {
        $nowSlot = intdiv((int) now()->getTimestamp(), 900);
        $labels = DB::table('dining_tables')->pluck('label', 'id');

        $repeated = DB::table('table_slots')->select('table_id', 'slot')->groupBy('table_id', 'slot')->havingRaw('count(*) > 1')->get()->count();

        $partial = [];
        foreach (DB::table('reservations')->where('status', 'booked')->get() as $reservation) {
            $held = DB::table('table_slots')->where('reservation_id', $reservation->id)->get(['table_id', 'slot'])
                ->map(fn (object $row): string => "{$labels[$row->table_id]}:{$row->slot}")->sort()->values()->all();
            $expected = [];
            foreach (explode('+', $reservation->table_label) as $label) {
                foreach (range((int) $reservation->start_slot, $reservation->start_slot + $reservation->slot_count - 1) as $slot) {
                    $expected[] = "{$label}:{$slot}";
                }
            }
            sort($expected);
            if ($held !== $expected) {
                $partial[] = $reservation->id;
            }
        }

        $finished = DB::table('table_slots')
            ->join('reservations', 'reservations.id', '=', 'table_slots.reservation_id')
            ->whereIn('reservations.status', ['completed', 'cancelled', 'no_show'])
            ->where('slot', '>=', $nowSlot)
            ->count();
        $wronglySeated = DB::table('dining_tables')
            ->join('reservations', 'reservations.id', '=', 'dining_tables.seated_reservation_id')
            ->where('reservations.status', '<>', 'seated')
            ->count();
        $standing = DB::table('reservations')
            ->where('status', 'seated')
            ->whereNotIn('id', DB::table('dining_tables')->whereNotNull('seated_reservation_id')->select('seated_reservation_id'))
            ->count();

        expect([
            'repeated' => $repeated, 'partial' => $partial, 'finished' => $finished, 'wronglySeated' => $wronglySeated, 'standing' => $standing,
        ])->toBe(['repeated' => 0, 'partial' => [], 'finished' => 0, 'wronglySeated' => 0, 'standing' => 0]);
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
