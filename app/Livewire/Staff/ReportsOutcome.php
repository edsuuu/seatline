<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Exceptions\BookingException;
use Closure;

trait ReportsOutcome
{
    public string $notice = '';

    public string $problem = '';

    /**
     * Roda a ação e deixa na tela o que aconteceu: a confirmação ou o motivo da recusa.
     *
     * @param  Closure(): mixed  $action
     */
    private function perform(Closure $action, string $success): bool
    {
        $this->reset('notice', 'problem');

        try {
            $action();
        } catch (BookingException $exception) {
            $this->problem = $exception->getMessage();

            return false;
        }

        $this->notice = $success;

        return true;
    }
}
