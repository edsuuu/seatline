<?php

declare(strict_types=1);

// Um corredor. Uso: worker.php <cenário> <número> <pasta> <carga em JSON>. Sobe a aplicação, avisa que está
// pronto, espera a largada e responde uma linha de JSON.

use App\Exceptions\BookingException;
use App\Models\Reservation;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use App\Services\Booking\TableHoldService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require __DIR__.'/../../vendor/autoload.php';

[, $scenario, $index, $directory, $json] = $argv;
$payload = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
date_default_timezone_set($payload['timezone'] ?? 'UTC');
Carbon::setTestNow(Carbon::parse($payload['now']));
DB::connection()->getPdo();

$waitFor = function (string $pattern, int $expected) use ($directory): void {
    $deadline = microtime(true) + 90;
    while (count(glob("{$directory}/{$pattern}") ?: []) < $expected) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException("barreira {$pattern} não abriu");
        }
        usleep(500);
    }
};

$insertReservation = fn (): int => Reservation::query()->create([
    'source' => 'staff',
    'guest_name' => "Grupo {$index}",
    'party_size' => 2,
    'start_slot' => $payload['slot'],
    'slot_count' => $payload['slotCount'],
    'business_date' => $payload['date'],
    'status' => 'booked',
    'table_label' => '1',
])->id;

// Conta os envios de verdade, somando todos os processos.
Event::listen(MessageSent::class, fn () => file_put_contents("{$directory}/mail.log", "enviado\n", FILE_APPEND | LOCK_EX));

touch("{$directory}/ready.{$index}");
$waitFor('go', 1);

try {
    $result = match ($scenario) {
        // Pelo serviço, como a tela faz.
        'book' => ['outcome' => 'booked', 'reservationId' => app(ReservationService::class)->book(new BookingData(
            businessDate: $payload['date'],
            startSlot: $payload['slot'],
            partySize: $payload['partySize'],
            guestName: "Grupo {$index}",
            guestEmail: $payload['guestEmail'] ?? "grupo{$index}@example.test",
            idempotencyKey: $payload['idempotencyKey'] ?? null,
            source: $payload['source'] ?? 'public',
            tableIds: $payload['tableIds'] ?? null,
        ))->id],

        // Sem a trava da casa e sem consulta antes: só a chave única segura.
        'hold' => DB::transaction(function () use ($insertReservation, $payload): array {
            $reservationId = $insertReservation();
            app(TableHoldService::class)->hold($reservationId, [$payload['tableId']], $payload['slot'], $payload['slotCount']);

            return ['outcome' => 'booked', 'reservationId' => $reservationId];
        }, 10),

        // Consulta e depois grava, com uma barreira no meio para todos lerem "livre" antes do primeiro gravar.
        'check-then-write' => (function () use ($payload, $index, $directory, $waitFor): array {
            $isFree = DB::table($payload['table'])->where('table_id', $payload['tableId'])->where('slot', $payload['slot'])->doesntExist();
            touch("{$directory}/checked.{$index}");
            $waitFor('checked.*', $payload['racers']);
            if (! $isFree) {
                return ['outcome' => 'refused'];
            }
            DB::table($payload['table'])->insert(['table_id' => $payload['tableId'], 'slot' => $payload['slot'], 'reservation_id' => $payload['reservationIds'][$index]]);

            return ['outcome' => 'booked'];
        })(),

        // Morre com a transação aberta, depois de gravar reserva e quartos.
        'die-midway' => DB::transaction(function () use ($insertReservation, $payload): never {
            app(TableHoldService::class)->hold($insertReservation(), [$payload['tableId']], $payload['slot'], $payload['slotCount']);
            posix_kill(getmypid(), SIGKILL);
            exit(1);
        }),

        'seat' => (function () use ($payload): array {
            app(ReservationService::class)->seat($payload['reservationId']);

            return ['outcome' => 'seated'];
        })(),

        // Qualquer método de serviço, com os argumentos da carga.
        'invoke' => (function () use ($payload): array {
            app($payload['service'])->{$payload['method']}(...$payload['arguments']);

            return ['outcome' => 'done'];
        })(),

        'tick' => ['outcome' => Artisan::call('seatline:tick') === 0 ? 'done' : 'failed'],

        'release' => (function () use ($payload): array {
            app(ReservationService::class)->release($payload['reservationId']);

            return ['outcome' => 'released'];
        })(),
    };
} catch (UniqueConstraintViolationException) {
    $result = ['outcome' => 'refused'];
} catch (BookingException $exception) {
    $result = ['outcome' => 'refused', 'message' => $exception->getMessage()];
}

echo json_encode($result, JSON_THROW_ON_ERROR);
