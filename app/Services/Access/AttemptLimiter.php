<?php

declare(strict_types=1);

namespace App\Services\Access;

use App\Exceptions\BookingException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Aplica, em ação do Livewire, os limites com nome registrados no AppServiceProvider. O middleware throttle do Laravel
 * não serve aí: toda ação passa pela mesma rota.
 */
final class AttemptLimiter
{
    /**
     * @throws BookingException
     */
    public function hit(string $name): void
    {
        $limits = Arr::wrap(RateLimiter::limiter($name)?->__invoke(request()));
        foreach ($limits as $limit) {
            $key = "{$name}:{$limit->key}";
            if (RateLimiter::tooManyAttempts($key, $limit->maxAttempts)) {
                throw BookingException::tooManyAttempts((int) ceil(RateLimiter::availableIn($key) / 60));
            }
        }

        foreach ($limits as $limit) {
            RateLimiter::hit("{$name}:{$limit->key}", $limit->decaySeconds);
        }
    }

    /**
     * Segredo de cliente que não existe. Só ele conta para o limite: o link certo nunca é barrado.
     */
    public function refuseLink(): never
    {
        $key = 'wrong-link:'.request()->ip();
        abort_if(RateLimiter::tooManyAttempts($key, (int) config('seatline.limits.wrong_link_per_hour')), 429);
        RateLimiter::hit($key, 3600);
        abort(404);
    }
}
