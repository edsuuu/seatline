<?php

declare(strict_types=1);

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::middleware('web')->prefix('painel')->name('staff.')->group(__DIR__.'/../routes/staff.php'),
    )
    ->withCommands([__DIR__.'/../app/Console'])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->authenticateSessions();
        $middleware->encryptCookies(except: ['theme']);
        $middleware->redirectGuestsTo(fn (): string => route('staff.login'));
        $middleware->redirectUsersTo(fn (): string => route('staff.floor'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A mensagem da QueryException traz os valores gravados (nome, e-mail, telefone). No log entra só o SQL sem eles.
        $exceptions->report(function (QueryException $exception): false {
            Log::channel('seatline')->error('[ERROR] database query failed', [
                'exception' => $exception::class,
                'code' => $exception->getCode(),
                'sql' => $exception->getSql(),
            ]);

            return false;
        });
    })->create();
