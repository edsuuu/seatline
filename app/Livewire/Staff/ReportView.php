<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Services\Shift\ShiftBoardService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class ReportView extends Component
{
    // Com menos casos que isto, a porcentagem diz mais do que se sabe.
    private const int ENOUGH_CASES = 10;

    /**
     * @param  array<string, int>  $totals
     * @return array<string, mixed>
     */
    private function periodView(string $title, array $totals): array
    {
        $cases = $totals['quoted_waits'];
        $inside = $totals['quoted_waits_inside'];

        return [
            'title' => $title,
            'accuracy' => $cases === 0 ? null : "{$inside} de {$cases}",
            'accuracyNote' => match (true) {
                $cases === 0 => 'Ainda não houve espera para medir.',
                $cases < self::ENOUGH_CASES => 'esperas terminaram dentro da faixa mostrada na entrada. São poucos casos para tirar conclusão.',
                default => 'esperas terminaram dentro da faixa mostrada na entrada, '.round(100 * $inside / $cases).'%.',
            },
            'lines' => [
                ['label' => 'Reservas', 'value' => $totals['reservations']],
                ['label' => 'Reservas em que ninguém veio', 'value' => $totals['no_shows']],
                ['label' => 'Grupos chamados da fila', 'value' => $totals['calls']],
                ['label' => 'Chamadas em que ninguém veio', 'value' => $totals['call_no_shows']],
            ],
        ];
    }

    public function render(ShiftBoardService $shiftBoardService): View
    {
        $report = $shiftBoardService->report();

        return view('livewire.staff.report-view', [
            'periods' => is_null($report) ? [] : [
                $this->periodView('Esta noite', $report['tonight']),
                $this->periodView('Últimos 30 dias', $report['last_days']),
            ],
        ]);
    }
}
