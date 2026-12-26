<?php

declare(strict_types=1);

use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

it('creates the house and the first manager in production without showing the password', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    $password = 'segredo-digitado-9';
    $log = $this->captureLog();

    $this->artisan('seatline:install')
        ->expectsQuestion('Nome da casa', 'Casa Teste')
        ->expectsQuestion('Fuso', 'America/Sao_Paulo')
        ->expectsQuestion('Nome do gerente', 'Gerente')
        ->expectsQuestion('E-mail do gerente', 'Gerente@Example.test')
        ->expectsQuestion('Senha (mínimo de 12 caracteres)', $password)
        ->expectsQuestion('Repita a senha', $password)
        ->doesntExpectOutputToContain($password)
        ->assertSuccessful();

    $user = User::query()->firstOrFail();
    expect(Venue::query()->firstOrFail()->name)->toBe('Casa Teste')
        ->and($user->email)->toBe('gerente@example.test')
        ->and($user->role)->toBe('manager')
        ->and(Hash::check($password, $user->password))->toBeTrue()
        ->and(json_encode($log->getRecords(), JSON_THROW_ON_ERROR))->not->toContain($password);

    $this->get('/reservar')->assertOk()->assertSee('ainda não abriu reservas');
    $this->actingAs($user)->get('/painel')->assertOk()->assertSee(['O salão ainda não tem mesas', 'Montar a planta']);

    $this->artisan('seatline:install')->assertFailed();
});

it('refuses a bad timezone, a short password and different passwords', function (string $timezone, string $password, string $repeated): void {
    $command = $this->artisan('seatline:install')
        ->expectsQuestion('Nome da casa', 'Casa Teste')
        ->expectsQuestion('Fuso', $timezone)
        ->expectsQuestion('Nome do gerente', 'Gerente')
        ->expectsQuestion('E-mail do gerente', 'gerente@example.test');
    if ($password !== '') {
        $command->expectsQuestion('Senha (mínimo de 12 caracteres)', $password);
    }
    if ($repeated !== '') {
        $command->expectsQuestion('Repita a senha', $repeated);
    }
    $command->assertFailed()->run();

    expect(Venue::query()->count())->toBe(0)->and(User::query()->count())->toBe(0);
})->with([['Marte/Base', '', ''], ['America/Sao_Paulo', 'curta', ''], ['America/Sao_Paulo', 'segredo-digitado-9', 'segredo-digitado-8']]);

it('creates another access and changes its password', function (): void {
    $answers = fn (string $password) => $this->artisan('seatline:user')
        ->expectsQuestion('E-mail', 'porta@example.test')
        ->expectsQuestion('Nome', 'Recepção')
        ->expectsQuestion('Papel', 'host')
        ->expectsQuestion('Senha (mínimo de 12 caracteres)', $password)
        ->expectsQuestion('Repita a senha', $password)
        ->assertSuccessful()
        ->run();

    $answers('primeira-senha-1');
    $answers('segunda-senha-2');

    $user = User::query()->sole();
    expect($user->role)->toBe('host')->and(Hash::check('segunda-senha-2', $user->password))->toBeTrue();
});

it('builds an example house that is entirely made up', function (): void {
    config(['seatline.demo_password' => null]);
    Artisan::call('db:seed');

    expect(DiningTable::query()->count())->toBe(12)
        ->and(ServicePeriod::query()->count())->toBe(14)
        ->and(Artisan::output())->toMatch('/gerente@example\.test  senha: \S{16}/')
        ->and(Reservation::query()->count())->toBeGreaterThan(0)
        ->and(Reservation::query()->where('guest_email', 'not like', '%@example.test')->count())->toBe(0)
        ->and(Reservation::query()->where('guest_phone', 'not like', '(00)%')->count())->toBe(0);
});

it('refuses to build the example house in production', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');

    expect(fn () => Artisan::call('db:seed', ['--force' => true]))->toThrow(RuntimeException::class)
        ->and(Venue::query()->count())->toBe(0);
});
