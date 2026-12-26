<?php

declare(strict_types=1);

namespace App\Console;

use App\Domain\NightSimulation;
use App\Domain\WaitEstimator;
use Illuminate\Console\Command;

final class WaitBenchmarkCommand extends Command
{
    private const int HISTORY_NIGHTS = 30;

    /** Giro médio de uma mesa, em minutos, para o número único que serve de comparação. */
    private const int AVERAGE_STAY = 80;

    /** Ritmo da noite, mínimo dentro da faixa e máximo acima do teto, em %. */
    private const array SCENARIOS = [
        'no ritmo do histórico' => [1.0, 75.0, 20.0],
        '15% mais lenta' => [1.15, 65.0, 100.0],
        '15% mais rápida' => [0.85, 65.0, 100.0],
    ];

    protected $signature = 'seatline:wait-benchmark {--nights=40 : noites simuladas por cenário} {--seed=20261223}';

    protected $description = 'Mede, em noites simuladas, quantas esperas caem dentro da faixa mostrada na entrada';

    public function handle(): int
    {
        $simulation = new NightSimulation((int) $this->option('seed'));
        $measured = [[], [], [], []];
        for ($night = 0; $night < self::HISTORY_NIGHTS; $night++) {
            foreach ($simulation->run()['stays'] as $band => $stays) {
                array_push($measured[$band], ...$stays);
            }
        }
        $this->line('Histórico: '.implode(' / ', array_map(count(...), $measured)).' permanências medidas em '.self::HISTORY_NIGHTS.' noites.');

        $estimator = new WaitEstimator($measured, NightSimulation::PLANNED);
        $rows = [];
        $isHonest = true;
        foreach (self::SCENARIOS as $name => [$pace, $minimumInside, $maximumAbove]) {
            $waits = [];
            for ($night = 0; $night < max(1, (int) $this->option('nights')); $night++) {
                array_push($waits, ...$simulation->run($pace, $estimator)['waits']);
            }

            $total = max(1, count($waits));
            $inside = 100 * count(array_filter($waits, fn (array $wait): bool => $wait['low'] <= $wait['waited'] && $wait['waited'] <= $wait['high'])) / $total;
            $above = 100 * count(array_filter($waits, fn (array $wait): bool => $wait['waited'] > $wait['high'])) / $total;
            $single = 100 * count(array_filter($waits, fn (array $wait): bool => abs($wait['waited'] - $wait['position'] * self::AVERAGE_STAY / NightSimulation::TABLES) <= 5)) / $total;
            $widths = array_map(fn (array $wait): int => $wait['high'] - $wait['low'], $waits);
            sort($widths);

            $passed = $inside >= $minimumInside && $above <= $maximumAbove;
            $isHonest = $isHonest && $passed;
            $rows[] = [
                $name,
                count($waits),
                sprintf('%.0f%% (mínimo %.0f%%)', $inside, $minimumInside),
                sprintf('%.0f%%', $above).($maximumAbove < 100 ? sprintf(' (máximo %.0f%%)', $maximumAbove) : ''),
                ($widths[intdiv(count($widths), 2)] ?? 0).' min',
                sprintf('%.0f%%', $single),
                $passed ? 'passou' : 'reprovou',
            ];
        }

        $this->table(['Noite', 'Esperas', 'Dentro da faixa', 'Acima do teto', 'Largura mediana', 'Número único em ±5 min', 'Resultado'], $rows);

        return $isHonest ? self::SUCCESS : self::FAILURE;
    }
}
