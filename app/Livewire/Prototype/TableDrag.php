<?php

declare(strict_types=1);

namespace App\Livewire\Prototype;

use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Prova do csp_safe com arrastar, antes do editor da planta. Sai quando o FloorEditor existir.
 */
final class TableDrag extends Component
{
    public int $x = 40;

    public int $y = 40;

    public function move(int $x, int $y): void
    {
        $this->x = max(0, min(320, $x));
        $this->y = max(0, min(160, $y));
    }

    public function render(): View
    {
        return view('livewire.prototype.table-drag');
    }
}
