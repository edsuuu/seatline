<?php

declare(strict_types=1);

namespace App\View\Components\Waitlist;

use App\Models\Venue;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\View\Component;

/**
 * Folha para imprimir e pôr na porta, com o QR da entrada na fila.
 */
final class Poster extends Component
{
    public string $venueName;

    public string $address;

    public string $shortAddress;

    public function __construct()
    {
        $this->venueName = Venue::query()->first()->name ?? 'Seatline';
        $this->address = route('waitlist.join');
        $this->shortAddress = Str::after($this->address, '://');
    }

    public function render(): View
    {
        return view('components.waitlist.poster');
    }
}
