<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Gate::define('manage-venue', fn (User $user): bool => $user->role === 'manager');

        RateLimiter::for('booking', fn (Request $request): Limit => Limit::perHour((int) config('seatline.limits.booking_per_hour'))->by("address:{$request->ip()}"));
        // Na porta todos chegam pelo mesmo endereço: o limite por endereço é alto e o por sessão é que segura o abuso.
        RateLimiter::for('waitlist-join', fn (Request $request): array => [
            Limit::perHour((int) config('seatline.limits.join_per_hour_address'))->by("address:{$request->ip()}"),
            Limit::perHour((int) config('seatline.limits.join_per_hour_session'))->by("session:{$request->session()->getId()}"),
        ]);

        $fakeNow = (string) config('seatline.fake_now');
        if ($fakeNow !== '' && ! $this->app->isProduction()) {
            Carbon::setTestNow(Carbon::parse($fakeNow));
        }

        $demoStart = (string) config('seatline.demo_start');
        if ($demoStart !== '' && ! $this->app->isProduction()) {
            $this->startDemoClock(Carbon::parse($demoStart));
        }
    }

    /**
     * O relógio parte de $start e anda no passo normal. O servidor, o agendador e os comandos precisam ver a mesma hora:
     * o instante real em que o primeiro deles começou é a data de um arquivo vazio.
     */
    private function startDemoClock(Carbon $start): void
    {
        $marker = storage_path("framework/demo-clock-{$start->getTimestamp()}");
        if (! file_exists($marker)) {
            touch($marker);
        }

        $offset = $start->getTimestamp() - (int) filemtime($marker);
        Carbon::setTestNow(fn (Carbon $now): Carbon => $now->addSeconds($offset));
        // Com o relógio no passado, um cookie de sessão com validade já nasceria vencido.
        config(['session.expire_on_close' => true]);
    }
}
