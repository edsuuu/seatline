<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Domain\SlotClock;
use App\Models\DiningTable;
use App\Services\Booking\ReservationService;

/**
 * Mover e mudar o número de pessoas, iguais na ficha da mesa e na lista de Reservas.
 */
trait RearrangesReservations
{
    use ReportsOutcome;

    public string $moveTo = '';

    public int|string $newPartySize = '';

    public function resize(int $reservationId, ReservationService $reservationService): void
    {
        if ($this->perform(fn () => $reservationService->resize($reservationId, (int) $this->newPartySize), 'Número de pessoas mudado.')) {
            $this->reset('newPartySize');
        }
    }

    /**
     * @return list<int> mesas para onde foi, ou nenhuma se foi recusada
     */
    private function moveReservation(int $reservationId, string $tableIds, ReservationService $reservationService): array
    {
        $targets = DiningTable::idsFrom($tableIds);
        if (empty($targets)) {
            $this->reset('notice');
            $this->problem = 'Escolha para onde mover.';

            return [];
        }

        if (! $this->perform(fn () => $reservationService->move($reservationId, $targets), 'Reserva movida para a mesa '.DiningTable::labelFor($targets).'.')) {
            return [];
        }

        $this->reset('moveTo');

        return $targets;
    }

    /**
     * Para onde a reserva pode ir, menos a mesa em que já está.
     *
     * @param  array{id: int, start_slot: int, end_slot: int, party_size: int, ...}  $row
     * @param  list<int>  $tableIds
     * @return list<array{value: string, label: string}>
     */
    private function moveTargets(array $row, array $tableIds, ReservationService $reservationService): array
    {
        $nowSlot = SlotClock::slotAt(now()->getTimestamp());
        $targets = [];
        foreach ($reservationService->freeUnits(max($nowSlot, $row['start_slot']), max($nowSlot + 1, $row['end_slot']), $row['party_size'], $row['id']) as $unit) {
            if ($unit['table_ids'] !== $tableIds) {
                $targets[] = ['value' => implode(',', $unit['table_ids']), 'label' => "Mesa {$unit['label']}, até {$unit['max_seats']} lugares"];
            }
        }

        return $targets;
    }
}
