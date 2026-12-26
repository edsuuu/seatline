<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class ThemeController
{
    private const int YEAR_MINUTES = 525600;

    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate(['theme' => ['required', 'in:dark,light']]);

        return back()->cookie('theme', $validated['theme'], self::YEAR_MINUTES);
    }
}
