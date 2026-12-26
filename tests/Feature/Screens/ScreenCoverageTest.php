<?php

declare(strict_types=1);

use Illuminate\Routing\Route as RegisteredRoute;
use Illuminate\Support\Facades\Route;

it('keeps every screen in the list that the browser tests walk through', function (): void {
    preg_match_all("/address: '([^'?]+)/", (string) file_get_contents(base_path('e2e/support/screens.ts')), $listed);

    $missing = [];
    foreach (Route::getRoutes()->getRoutesByMethod()['GET'] as $route) {
        /** @var RegisteredRoute $route */
        $isScreen = ! preg_match('#^(/|up|livewire-|storage/)#', $route->uri());
        $pattern = '#^/'.preg_replace('/\\\\\{[^}]+\\\\\}/', '[^/]+', preg_quote($route->uri(), '#')).'$#';
        if ($isScreen && empty(preg_grep($pattern, $listed[1]))) {
            $missing[] = $route->uri();
        }
    }

    expect($missing)->toBe([]);
});
