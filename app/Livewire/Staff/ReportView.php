<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Services\Shift\ShiftBoardService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Só os totais. Os avisos com reenviar e o detalhe entram na etapa das telas da fila.
 */
final class ReportView extends Component
{
    public function render(ShiftBoardService $shiftBoardService): View
    {
        $report = $shiftBoardService->report();
        $periods = [];
        foreach (is_null($report) ? [] : ['Esta noite' => $report['tonight'], 'Últimos 30 dias' => $report['last_days']] as $title => $totals) {
            $periods[] = [
                'title' => $title,
                'lines' => [
                    ['label' => 'Reservas', 'value' => (string) $totals['reservations']],
                    ['label' => 'Reservas em que ninguém veio', 'value' => (string) $totals['no_shows']],
                    ['label' => 'Grupos chamados da fila', 'value' => (string) $totals['calls']],
                    ['label' => 'Chamadas em que ninguém veio', 'value' => (string) $totals['call_no_shows']],
                    [
                        'label' => 'Esperas dentro da faixa mostrada',
                        'value' => $totals['quoted_waits'] === 0 ? 'nenhum caso' : "{$totals['quoted_waits_inside']} de {$totals['quoted_waits']}",
                    ],
                ],
            ];
        }

        return view('livewire.staff.report-view', ['periods' => $periods]);
    }
}
