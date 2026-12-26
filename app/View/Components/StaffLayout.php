<?php

declare(strict_types=1);

namespace App\View\Components;

use App\Models\Venue;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

final class StaffLayout extends Component
{
    public string $venueName;

    public function __construct(public string $title, public bool $isFloor = false)
    {
        $this->venueName = Venue::query()->first()->name ?? 'Seatline';
    }

    public function render(): View
    {
        return view('components.staff-layout');
    }
}
