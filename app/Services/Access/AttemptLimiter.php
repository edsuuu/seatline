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
}
