<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Illuminate\Support\Carbon;

const DEMO_START = '2025-11-14T20:05:00-03:00';

beforeEach(function (): void {
    $this->marker = storage_path('framework/demo-clock-'.Carbon::parse(DEMO_START)->getTimestamp());
    $this->travelBack();
    config(['seatline.demo_start' => DEMO_START, 'seatline.fake_now' => null, 'session.expire_on_close' => false]);
});

afterEach(function (): void {
    if (file_exists($this->marker)) {
        unlink($this->marker);
    }
});

it('starts the demo clock at the chosen time and keeps it running for every process', function (): void {
    // Outro processo começou há dez minutos.
    touch($this->marker, time() - 600);

    new AppServiceProvider($this->app)->boot();

    expect(abs(now()->getTimestamp() - Carbon::parse(DEMO_START)->addMinutes(10)->getTimestamp()))->toBeLessThanOrEqual(2)
        ->and(config('session.expire_on_close'))->toBeTrue();
});

it('ignores the demo clock in production', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');

    new AppServiceProvider($this->app)->boot();

    expect(abs(now()->getTimestamp() - time()))->toBeLessThanOrEqual(2)
        ->and(file_exists($this->marker))->toBeFalse()
        ->and(config('session.expire_on_close'))->toBeFalse();
});
