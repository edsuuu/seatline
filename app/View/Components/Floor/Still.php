<?php

declare(strict_types=1);

namespace App\View\Components\Floor;

use App\Domain\FloorPlan;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class Still extends Component
{
    /** @var list<array{string, int, int, int, bool}> forma, x, y, lugares e se está acesa */
    private const array TABLES = [
        ['round', 60, 60, 2, true], ['round', 238, 60, 2, false], ['round', 416, 60, 2, true],
        ['square', 54, 222, 4, false], ['square', 232, 222, 4, true], ['square', 410, 222, 4, false],
        ['rect', 60, 396, 6, true], ['rect', 330, 396, 6, false],
        ['round', 60, 570, 2, false], ['round', 238, 570, 2, true], ['round', 416, 570, 2, true],
    ];

    /** @var list<array<string, mixed>> */
    public array $tables = [];

    public function __construct()
    {
        foreach (self::TABLES as [$shape, $x, $y, $seats, $isLit]) {
            [$width, $height] = FloorPlan::size($shape, $seats);
            $this->tables[] = [
                'shape' => $shape, 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height,
                'chairs' => FloorPlan::chairs($shape, $width, $height, $seats),
                'state' => $isLit ? 'seated' : 'free',
            ];
        }
    }

    public function render(): View
    {
        return view('components.floor.still');
    }
}
