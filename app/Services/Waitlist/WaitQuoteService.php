<?php

declare(strict_types=1);

namespace App\Services\Waitlist;

use App\Domain\ReservationStatus;
use App\Domain\SeatingPlan;
use App\Domain\SlotClock;
use App\Domain\WaitEstimator;
use App\Domain\WaitlistStatus;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Monta a entrada do estimador com o salão de agora e mede o acerto das faixas mostradas.
 *
 * @phpstan-import-type Unit from SeatingPlan
 * @phpstan-import-type Range from WaitEstimator
 * @phpstan-import-type Occupant from WaitEstimator
 * @phpstan-import-type Upcoming from WaitEstimator
 *
 * @phpstan-type Room array{minute: int, business_date: string, units: list<Unit>, occupants: list<Occupant>, upcoming: list<Upcoming>, queue: array<int, int>}
 */
final class WaitQuoteService
{
    private const string CACHE_KEY = 'wait-ranges';

    private const int HISTORY_DAYS = 60;

    /** Mesa esquecida aberta até o dia seguinte não é permanência. */
    private const int LONGEST_STAY_MINUTES = 360;

    /**
     * Faixa de todos os que esperam, por entrada da fila. O resultado vale para o mesmo minuto e o mesmo salão, então
     * duas consultas seguidas veem a mesma faixa.
     *
     * @return array<int, Range|null>
     */
    public function ranges(): array
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            return [];
        }

        $room = $this->room($venue);
        if (empty($room['queue'])) {
            return [];
        }

        // Uma chave só, com a impressão do salão dentro: chave por salão encheria a tabela de cache.
        $fingerprint = hash('sha256', json_encode($room, JSON_THROW_ON_ERROR));
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached) && $cached['fingerprint'] === $fingerprint) {
            return $cached['ranges'];
        }

        $ranges = array_combine(array_keys($room['queue']), $this->estimate($venue, $room, array_values($room['queue'])));
        Cache::put(self::CACHE_KEY, ['fingerprint' => $fingerprint, 'ranges' => $ranges], 60);

        return $ranges;
    }

    /**
     * Faixa de quem entra agora, no fim da fila.
     *
     * @return Range|null
     */
    public function quote(int $partySize): ?array
    {
        $venue = Venue::query()->firstOrFail();
        $room = $this->room($venue);
        $ranges = $this->estimate($venue, $room, [...array_values($room['queue']), $partySize]);

        return $ranges[count($ranges) - 1];
    }

    /**
     * Quantas esperas reais caíram dentro da faixa mostrada na entrada, entre dois dias de serviço.
     *
     * @return array{cases: int, hits: int}
     */
    public function accuracy(string $fromDate, string $toDate): array
    {
        $cases = 0;
        $hits = 0;
        $entries = WaitlistEntry::query()
            ->whereBetween('business_date', [$fromDate, $toDate])
            ->whereNotNull('quoted_low_minutes')
            ->where(fn ($query) => $query->whereNotNull('called_at')->orWhereNotNull('seated_at'))
            ->get(['joined_at', 'called_at', 'seated_at', 'quoted_low_minutes', 'quoted_high_minutes']);

        foreach ($entries as $entry) {
            $waited = intdiv((int) ($entry->called_at ?? $entry->seated_at) - $entry->joined_at, 60);
            $cases++;
            if ($entry->quoted_low_minutes <= $waited && $waited <= $entry->quoted_high_minutes) {
                $hits++;
            }
        }

        return ['cases' => $cases, 'hits' => $hits];
    }

    /**
     * @param  Room  $room
     * @param  list<int>  $queue
     * @return list<Range|null>
     */
    private function estimate(Venue $venue, array $room, array $queue): array
    {
        $estimator = new WaitEstimator($this->measuredStays($room['business_date'], $venue), $venue->stayMinutes());

        return $estimator->ranges(
            $room['units'],
            $room['occupants'],
            $room['upcoming'],
            $queue,
            $this->tonight($room['business_date'], $room['minute']),
            crc32("{$room['business_date']} {$room['minute']}"),
        );
    }

    /**
     * @return Room
     */
    private function room(Venue $venue): array
    {
        $now = now()->getTimestamp();
        $minute = intdiv($now, 60);
        $nowSlot = SlotClock::slotAt($now);
        $businessDate = $venue->businessDate($now);

        $occupants = [];
        foreach (DiningTable::query()->with('seatedReservation')->whereNotNull('seated_reservation_id')->orderBy('id')->get() as $table) {
            $seated = $table->seatedReservation;
            if (is_null($seated)) {
                continue;
            }

            $occupants[$seated->id] ??= [
                'table_ids' => [],
                'band' => SeatingPlan::band($seated->party_size),
                'minutes' => max(0, $minute - intdiv((int) $seated->seated_at, 60)),
            ];
            $occupants[$seated->id]['table_ids'][] = $table->id;
        }

        // Inclui a reserva de apoio de quem foi chamado: a mesa dela já não serve à fila.
        $upcoming = [];
        $rows = DB::table('table_slots')
            ->join('reservations', 'reservations.id', '=', 'table_slots.reservation_id')
            ->where('reservations.status', ReservationStatus::Booked->value)
            ->where('reservations.business_date', '<=', $businessDate)
            ->where('table_slots.slot', '>=', $nowSlot)
            ->distinct()
            ->orderBy('reservations.start_slot')
            ->orderBy('reservations.id')
            ->orderBy('table_slots.table_id')
            ->get(['reservations.id', 'reservations.start_slot', 'reservations.party_size', 'table_slots.table_id']);
        foreach ($rows as $row) {
            $upcoming[$row->id] ??= [
                'table_ids' => [],
                'band' => SeatingPlan::band((int) $row->party_size),
                'starts_in' => max(0, (int) $row->start_slot * 15 - $minute),
            ];
            $upcoming[$row->id]['table_ids'][] = (int) $row->table_id;
        }

        $queue = [];
        $waiting = WaitlistEntry::query()->where('business_date', $businessDate)->where('status', WaitlistStatus::Waiting)->orderBy('id')->get(['id', 'party_size']);
        foreach ($waiting as $entry) {
            $queue[$entry->id] = $entry->party_size;
        }

        return [
            'minute' => $minute,
            'business_date' => $businessDate,
            'units' => DiningTable::units(),
            'occupants' => array_values($occupants),
            'upcoming' => array_values($upcoming),
            'queue' => $queue,
        ];
    }

    /**
     * @return array<int, list<int>>
     */
    private function measuredStays(string $businessDate, Venue $venue): array
    {
        $measured = [];
        $rows = DB::table('reservations')
            ->where('status', ReservationStatus::Completed->value)
            ->whereBetween('business_date', [$venue->clock()->dateAfter($businessDate, -self::HISTORY_DAYS), $businessDate])
            ->whereNotNull('seated_at')
            ->whereNotNull('left_at')
            ->get(['party_size', 'seated_at', 'left_at']);
        foreach ($rows as $row) {
            $minutes = intdiv((int) $row->left_at - (int) $row->seated_at, 60);
            if ($minutes > 0 && $minutes <= self::LONGEST_STAY_MINUTES) {
                $measured[SeatingPlan::band((int) $row->party_size)][] = $minutes;
            }
        }

        return $measured;
    }

    /**
     * @return list<array{band: int, minutes: int, has_left: bool}>
     */
    private function tonight(string $businessDate, int $minute): array
    {
        $tonight = [];
        $rows = Reservation::query()->where('business_date', $businessDate)->whereNotNull('seated_at')->get(['party_size', 'seated_at', 'status']);
        foreach ($rows as $row) {
            $tonight[] = [
                'band' => SeatingPlan::band($row->party_size),
                'minutes' => max(0, $minute - intdiv((int) $row->seated_at, 60)),
                'has_left' => $row->status === ReservationStatus::Completed,
            ];
        }

        return $tonight;
    }
}
