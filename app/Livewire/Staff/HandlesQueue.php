<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Services\Waitlist\WaitlistService;

/**
 * Ações da fila, iguais na coluna da porta e na ficha da mesa.
 */
trait HandlesQueue
{
    use ReportsOutcome;

    public function callGroup(int $entryId, string $tableIds, WaitlistService $waitlistService): void
    {
        $targets = $this->tableIdsFrom($tableIds);
        if (empty($targets)) {
            $this->reset('notice');
            $this->problem = 'Escolha a mesa.';

            return;
        }

        $this->perform(fn () => $waitlistService->call($entryId, $targets), 'Grupo chamado. A mesa fica guardada até o fim da tolerância.');
        $this->dispatch('queue-changed');
    }

    public function seatGroup(int $entryId, WaitlistService $waitlistService): void
    {
        $this->perform(fn () => $waitlistService->seat($entryId), 'Grupo na mesa.');
        $this->dispatch('queue-changed');
    }

    public function undoCall(int $entryId, WaitlistService $waitlistService): void
    {
        $this->perform(fn () => $waitlistService->undoCall($entryId), 'Chamada desfeita. O grupo voltou para o lugar dele na fila.');
        $this->dispatch('queue-changed');
    }

    public function removeGroup(int $entryId, WaitlistService $waitlistService): void
    {
        $this->perform(fn () => $waitlistService->remove($entryId), 'Grupo tirado da fila.');
        $this->dispatch('queue-changed');
    }

    /**
     * @return list<int>
     */
    private function tableIdsFrom(string $value): array
    {
        return preg_match('/^\d{1,9}(,\d{1,9}){0,3}$/', $value) === 1 ? array_map(intval(...), explode(',', $value)) : [];
    }
}
