<?php

declare(strict_types=1);

namespace App\Services\Booking;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Único lugar que escreve em table_slots. A chave primária (table_id, slot) é a garantia de que uma mesa
 * nunca tem dois grupos no mesmo quarto de hora.
 */
final class TableHoldService
{
    /**
     * Chame dentro de uma transação: a violação da chave tem de desfazer também a reserva.
     *
     * @param  list<int>  $tableIds
     *
     * @throws UniqueConstraintViolationException
     */
    public function hold(int $reservationId, array $tableIds, int $startSlot, int $slotCount): void
    {
        sort($tableIds);

        $rows = [];
        foreach ($tableIds as $tableId) {
            for ($slot = $startSlot; $slot < $startSlot + $slotCount; $slot++) {
                $rows[] = ['table_id' => $tableId, 'slot' => $slot, 'reservation_id' => $reservationId];
            }
        }

        DB::table('table_slots')->insert($rows);
    }

    public function releaseFrom(int $reservationId, int $slot): void
    {
        DB::table('table_slots')->where('reservation_id', $reservationId)->where('slot', '>=', $slot)->delete();
    }

    /**
     * Quartos ocupados entre dois quartos, com os dois incluídos.
     *
     * @return array<int, array<int, true>>
     */
    public function busy(int $firstSlot, int $lastSlot): array
    {
        $busy = [];
        foreach (DB::table('table_slots')->whereBetween('slot', [$firstSlot, $lastSlot])->get(['table_id', 'slot']) as $row) {
            $busy[(int) $row->table_id][(int) $row->slot] = true;
        }

        return $busy;
    }

    /**
     * Quartos que já não importam para ninguém. O histórico fica em reservations.
     */
    public function forgetBefore(int $slot): int
    {
        return DB::table('table_slots')->where('slot', '<', $slot)->delete();
    }

    /**
     * Mesas de uma reserva que ainda não sentou: as do último quarto dela. Os quartos passados podem ser de outra
     * mesa, quando a reserva atrasada foi movida.
     *
     * @return list<int>
     */
    public function tableIds(int $reservationId): array
    {
        $tableIds = [];
        $rows = DB::table('table_slots')
            ->where('reservation_id', $reservationId)
            ->where('slot', DB::table('table_slots')->where('reservation_id', $reservationId)->max('slot'))
            ->orderBy('table_id')
            ->pluck('table_id');
        foreach ($rows as $tableId) {
            $tableIds[] = (int) $tableId;
        }

        return $tableIds;
    }
}
