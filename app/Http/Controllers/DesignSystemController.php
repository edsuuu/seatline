<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\FloorPlan;
use Illuminate\Contracts\View\View;

/**
 * Página de trabalho, fora de produção: os papéis de cor e cada componente em cada estado.
 */
final class DesignSystemController
{
    /** @var list<array{string, string, string, string, string}> estado, forma, sinal, palavras e nome */
    private const array STATES = [
        ['free', 'round', 'livre', 'livre', 'Livre'],
        ['reserved', 'square', '20:30', 'reservada às 20:30', 'Reservada'],
        ['late', 'round', '19:45', 'atrasada, reserva das 19:45', 'Atrasada'],
        ['called', 'square', '8 min', 'chamada, 8 min para chegar', 'Chamada'],
        ['seated', 'round', '40 min', 'ocupada há 40 min', 'Ocupada'],
        ['overdue', 'square', '+15 min', 'virando, passou 15 min do previsto', 'Virando'],
        ['out_of_use', 'round', 'fora', 'fora de uso', 'Fora de uso'],
    ];

    public function __invoke(): View
    {
        $tables = [];
        foreach (self::STATES as $index => [$state, $shape, $sign, $words, $title]) {
            [$width, $height] = FloorPlan::size($shape, 4);
            $tables[] = [
                'title' => $title,
                'plan' => ['x' => -30, 'y' => -30, 'width' => $width + 60, 'height' => $height + 60],
                'table' => [
                    'id' => $index + 1, 'label' => (string) ($index + 1), 'name' => 'Mesa '.($index + 1),
                    'shape' => $shape, 'x' => 0, 'y' => 0, 'width' => $width, 'height' => $height,
                    'chairs' => FloorPlan::chairs($shape, $width, $height, 4),
                    'state' => $state, 'sign' => $sign, 'words' => $words, 'isSelected' => false, 'isTroubled' => $state === 'overdue',
                ],
            ];
        }

        return view('design-system', [
            'tables' => $tables,
            'colors' => ['ground' => 'fundo', 'ink' => 'texto', 'ink-soft' => 'texto suave', 'accent' => 'destaque', 'on-accent' => 'sobre o destaque', 'line' => 'linha', 'brass' => 'contorno de mesa', 'on-lit' => 'número na mesa acesa'],
        ]);
    }
}
