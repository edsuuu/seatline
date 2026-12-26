<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\BookingException;
use Closure;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

trait WritesInTransaction
{
    /**
     * Impasse e falha de serialização repetem até 3 vezes. Dentro de outra transação o impasse sobe como
     * DeadlockException, e quem repete é a de fora.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws BookingException
     * @throws UniqueConstraintViolationException
     */
    private function transaction(string $operation, Closure $callback): mixed
    {
        try {
            return DB::transaction($callback, 3);
        } catch (BookingException|UniqueConstraintViolationException|DeadlockException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            // Sem a mensagem: a de banco traz os valores gravados, que são dado pessoal.
            Log::channel('seatline')->error('[ERROR] write failed', [
                'operation' => $operation,
                'exception' => $exception::class,
                'code' => $exception->getCode(),
                'file' => $exception->getFile(),
                'line' => $exception->getLine(),
            ]);

            throw BookingException::failed();
        }
    }
}
