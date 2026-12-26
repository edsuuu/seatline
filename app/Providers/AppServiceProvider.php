<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Model::shouldBeStrict(! $this->app->isProduction());

        Gate::define('manage-venue', fn (User $user): bool => $user->role === 'manager');

        $fakeNow = (string) config('seatline.fake_now');
        if ($fakeNow !== '' && ! $this->app->isProduction()) {
            Carbon::setTestNow(Carbon::parse($fakeNow));
        }
    }
}
