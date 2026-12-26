<?php

declare(strict_types=1);

namespace Database\Seeders\Scenarios;

use App\Domain\SlotClock;
use App\Models\Closure;
use App\Models\DiningTable;
use App\Models\Notice;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Booking\TableHoldService;
use App\Services\Waitlist\WaitQuoteService;

/**
 * Porta cheia na sexta 13/11/2026 às 20:05: 40 grupos esperando, a mesa 5 chamada, a 6 com a chamada vencida que o
 * relógio ainda não viu, a 12 livre. Só a permanência de 1 ou 2 pessoas tem 30 medidas; a das outras é estimada.
 */
final class LineSeeder extends Scenario
{
    private const int WAITING = 40;

    private Venue $venue;

    private string $today;

    private int $now;

    private int $openSlot;

    private int $periodId;

    public function __construct(private readonly TableHoldService $tableHoldService, private readonly WaitQuoteService $waitQuoteService) {}

    protected function build(): void
    {
        $this->now = now()->getTimestamp();
        $this->venue = Venue::factory()->create(['last_tick_at' => $this->now])->refresh();
        $this->openEveryNight(60, 90);
        $this->today = $this->venue->businessDate($this->now);
        $this->openSlot = SlotClock::slotAt($this->venue->clock()->startOfDay($this->today)) + 72;
        $this->periodId = ServicePeriod::query()->where('weekday', 5)->firstOrFail()->id;

        $tables = [];
        foreach (range(1, 12) as $number) {
            $row = intdiv($number - 1, 4);
            $tables[$number] = $this->table($number, $row === 1 ? 'square' : 'round', 60 + (($number - 1) % 4) * 150, 50 + $row * 150, $row === 1 ? 4 : 2);
        }

        $this->measuredStays();
        foreach ($tables as $number => $table) {
            if (! in_array($number, [5, 6, 12], true)) {
                $this->seated($table, 2 + $number % 5);
            }
        }

        $this->called($tables[5], 'e2e-called', 'Rui Tavares', 7);
        $this->called($tables[6], 'e2e-expired', 'Nair Fontoura', -1);
        foreach (['e2e-left' => 'left', 'e2e-removed' => 'removed', 'e2e-seated' => 'seated'] as $token => $status) {
            $this->entry(2, 50, ['status' => $status, 'closed_at' => $this->now - 300], $token);
        }
        $missed = Reservation::factory()->create(['source' => 'waitlist', 'status' => 'cancelled', 'business_date' => $this->today, 'table_label' => '12']);
        $this->entry(2, 50, ['guest_name' => 'Ivo Sampaio', 'status' => 'no_show', 'called_at' => $this->now - 900, 'closed_at' => $this->now - 300, 'reservation_id' => $missed->id], 'e2e-missed');
        $entry = $this->entry(2, 45, ['guest_name' => CrowdedNightSeeder::LONG_NAME, 'guest_email' => 'maria.antonia@example.test'], 'e2e-waiting');
        $this->entry(4, 42, [], 'e2e-initial');
        for ($number = 2; $number < self::WAITING; $number++) {
            $this->entry([2, 2, 4, 1, 3][$number % 5], 42 - $number, []);
        }

        $this->closedDay();
        $this->notices($entry);
    }

    private function measuredStays(): void
    {
        $start = $this->openSlot * SlotClock::SLOT_SECONDS;
        foreach (range(1, 40) as $number) {
            $day = 1 + $number % 20;
            $seatedAt = $start - $day * 86400;
            Reservation::factory()->create([
                'party_size' => 2, 'start_slot' => $this->openSlot - $day * 96, 'business_date' => $this->venue->clock()->dateAfter($this->today, -$day),
                'service_period_id' => $this->periodId, 'status' => 'completed', 'table_label' => '1',
                'seated_at' => $seatedAt, 'left_at' => $seatedAt + (55 + $number % 30) * 60,
            ]);
        }
    }

    private function seated(DiningTable $table, int $quarters): void
    {
        $start = $this->openSlot + $quarters;
        $reservation = $this->reservation($table, $start, $table->max_seats, ['status' => 'seated', 'seated_at' => $start * SlotClock::SLOT_SECONDS + 60]);
        $table->update(['seated_reservation_id' => $reservation->id]);
    }

    private function called(DiningTable $table, string $token, string $guestName, int $minutesLeft): void
    {
        $reservation = $this->reservation($table, SlotClock::slotAt($this->now), 3, ['status' => 'booked', 'source' => 'waitlist', 'guest_name' => $guestName]);
        $this->entry(3, 55, [
            'guest_name' => $guestName,
            'status' => 'called',
            'called_at' => $this->now + ($minutesLeft - 10) * 60,
            'call_expires_at' => $this->now + $minutesLeft * 60,
            'reservation_id' => $reservation->id,
        ], $token);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function reservation(DiningTable $table, int $startSlot, int $partySize, array $values): Reservation
    {
        $reservation = Reservation::factory()->create([
            ...Reservation::newToken(),
            'party_size' => $partySize,
            'start_slot' => $startSlot,
            'slot_count' => $this->venue->staySlots($partySize),
            'business_date' => $this->today,
            'service_period_id' => $this->periodId,
            'table_label' => $table->label,
            ...$values,
        ]);
        $this->tableHoldService->hold($reservation->id, [$table->id], $startSlot, $reservation->slot_count);

        return $reservation;
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function entry(int $partySize, int $minutesAgo, array $values, ?string $token = null): WaitlistEntry
    {
        $quote = $this->waitQuoteService->quote($partySize);

        return WaitlistEntry::factory()->create([
            ...(is_null($token) ? WaitlistEntry::newToken() : ['token_hash' => hash('sha256', $token), 'token_encrypted' => $token]),
            'party_size' => $partySize,
            'guest_email' => null,
            'business_date' => $this->today,
            'joined_at' => $this->now - $minutesAgo * 60,
            'quoted_low_minutes' => $quote['low'] ?? null,
            'quoted_high_minutes' => $quote['high'] ?? null,
            'quote_is_initial' => $quote['is_initial'] ?? false,
            ...$values,
        ]);
    }

    private function closedDay(): void
    {
        $sunday = $this->venue->clock()->dateAfter($this->today, 2);
        $start = SlotClock::slotAt($this->venue->clock()->startOfDay($sunday)) + 80;
        foreach (['1', '5'] as $label) {
            $this->reservationOn($sunday, $start, $label);
        }
        Closure::query()->create(['starts_on' => $sunday, 'ends_on' => $sunday, 'reason' => 'Festa fechada']);
        Closure::query()->create(['starts_on' => '2026-12-24', 'ends_on' => '2026-12-26']);
    }

    private function reservationOn(string $date, int $startSlot, string $label): void
    {
        $table = DiningTable::query()->where('label', $label)->firstOrFail();
        $this->reservation($table, $startSlot, $table->max_seats, [
            'status' => 'booked',
            'business_date' => $date,
            'service_period_id' => ServicePeriod::query()->where('weekday', 0)->firstOrFail()->id,
        ]);
    }

    private function notices(WaitlistEntry $entry): void
    {
        $reservations = Reservation::query()->where('business_date', $this->today)->where('source', '!=', 'waitlist')->orderBy('id')->limit(3)->get();
        $states = [
            ['status' => 'sent', 'attempts' => 1, 'sent_at' => $this->now],
            ['status' => 'link_only'],
            ['status' => 'pending', 'attempts' => 2, 'last_error' => 'TransportException'],
        ];
        foreach ($reservations as $index => $reservation) {
            Notice::query()->create(['kind' => 'reservation_confirmed', 'next_attempt_at' => $this->now, 'reservation_id' => $reservation->id, ...$states[$index]]);
        }
        Notice::query()->create(['kind' => 'waitlist_joined', 'next_attempt_at' => $this->now, 'waitlist_entry_id' => $entry->id, 'status' => 'failed', 'attempts' => 5, 'last_error' => 'TransportException']);
    }
}
