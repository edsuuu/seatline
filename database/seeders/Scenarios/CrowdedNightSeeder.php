<?php

declare(strict_types=1);

namespace Database\Seeders\Scenarios;

use App\Domain\SlotClock;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\TableCombination;
use App\Models\Venue;
use App\Services\Booking\TableHoldService;

/**
 * Casa de 60 mesas com 200 reservas, para rodar na sexta 13/11/2026 às 20:05. Mesa 1 em conflito, 2 virando, 5 e 6
 * atrasadas, 13 e 47 fora de uso, 14, 28 e 42 livres, 21 e 22 juntas.
 */
final class CrowdedNightSeeder extends Scenario
{
    public const string LONG_NAME = 'Maria Antônia de Albuquerque Cavalcanti Figueiredo Montenegro de Vasconcelos';

    private const int TOTAL = 200;

    private Venue $venue;

    private string $today;

    private int $openSlot;

    private int $periodId;

    public function __construct(private readonly TableHoldService $tableHoldService) {}

    protected function build(): void
    {
        $this->venue = Venue::factory()->create([
            'last_tick_at' => now()->getTimestamp(),
            'fixtures' => [
                ['label' => 'Entrada', 'x' => 0, 'y' => 300, 'width' => 26, 'height' => 120],
                ['label' => 'Balcão de drinques', 'x' => 60, 'y' => 800, 'width' => 480, 'height' => 50],
            ],
        ])->refresh();
        $this->openEveryNight(60, 90);
        $now = now()->getTimestamp();
        $this->today = $this->venue->businessDate($now);
        $this->openSlot = SlotClock::slotAt($this->venue->clock()->startOfDay($this->today)) + 72;
        $this->periodId = ServicePeriod::query()->where('weekday', 5)->firstOrFail()->id;

        foreach (range(1, 60) as $number) {
            $row = intdiv($number - 1, 10);
            $isRound = $row % 2 === 0;
            $this->table($number, $isRound ? 'round' : 'square', 60 + (($number - 1) % 10) * 122 + ($isRound ? 6 : 0), 40 + $row * 124, $isRound ? 2 : 4);
        }
        DiningTable::query()->whereIn('label', ['13', '47'])->update(['is_active' => false]);
        $tables = DiningTable::query()->orderBy('id')->get()->keyBy(fn (DiningTable $table): int => (int) $table->label);

        $join = TableCombination::query()->create(['name' => '21+22', 'min_seats' => 3, 'max_seats' => 4]);
        $join->tables()->attach([$tables[21]->id, $tables[22]->id]);
        $this->reservation([$tables[21], $tables[22]], 8, 'seated', ['party_size' => 4]);

        foreach ($tables as $number => $table) {
            if (! in_array($number, [13, 14, 21, 22, 28, 42, 47], true)) {
                $this->evening($number, $table);
            }
        }

        $this->reservation([$tables[14]], 0, 'cancelled', ['token_hash' => hash('sha256', 'e2e-cancelled'), 'token_encrypted' => 'e2e-cancelled', 'cancelled_at' => $now]);
        for ($count = Reservation::query()->where('business_date', $this->today)->count(); $count < self::TOTAL; $count++) {
            $this->reservation([$tables[28]], $count % 20, $count % 3 === 0 ? 'no_show' : 'cancelled', []);
        }
    }

    private function evening(int $number, DiningTable $table): void
    {
        $isStillSeated = in_array($number, [1, 2], true);
        $this->reservation([$table], 0, $isStillSeated ? 'seated' : 'completed', $number === 9 ? ['guest_name' => null, 'source' => 'walk_in'] : []);

        if ($number === 1) {
            $this->reservation([$table], 10, 'booked', ['token_hash' => hash('sha256', 'e2e-late'), 'token_encrypted' => 'e2e-late']);
        } elseif ($number === 5) {
            $contactHash = Reservation::contactHash('maria.antonia@example.test', null);
            $guest = ['guest_name' => self::LONG_NAME, 'guest_email' => 'maria.antonia@example.test', 'contact_hash' => $contactHash];
            foreach (['2026-10-02', '2026-10-16'] as $date) {
                Reservation::factory()->create([...$guest, 'business_date' => $date, 'status' => 'no_show']);
            }
            $this->reservation([$table], 8, 'booked', [...$guest, 'notes' => 'Mesa perto da janela, com cadeira de criança. Uma pessoa não come glúten.']);
        } elseif ($number === 6) {
            $this->reservation([$table], 8, 'booked', []);
        } elseif ($number !== 2) {
            $isLater = $number % 4 === 0;
            $this->reservation([$table], $isLater ? 12 : ($number % 3 === 0 ? 8 : 6), $isLater ? 'booked' : 'seated', []);
        }

        // Três reservas do mesmo contato batem no limite do link; outra é a que o teste abre pelo endereço.
        $this->reservation([$table], 20, 'booked', match ($number) {
            10, 11, 12 => ['guest_email' => 'limite@example.test', 'contact_hash' => Reservation::contactHash('limite@example.test', null)],
            15 => ['guest_name' => self::LONG_NAME, 'token_hash' => hash('sha256', 'e2e-active'), 'token_encrypted' => 'e2e-active'],
            default => [],
        });
    }

    /**
     * @param  list<DiningTable>  $tables
     * @param  array<string, mixed>  $values
     */
    private function reservation(array $tables, int $quarters, string $status, array $values): void
    {
        $partySize = (int) ($values['party_size'] ?? $tables[0]->max_seats);
        $startSlot = $this->openSlot + $quarters;
        $slotCount = $this->venue->staySlots($partySize);
        $startedAt = $startSlot * SlotClock::SLOT_SECONDS + 60;
        $isCompleted = $status === 'completed';

        $reservation = Reservation::factory()->create([
            ...Reservation::newToken(),
            'party_size' => $partySize,
            'start_slot' => $startSlot,
            'slot_count' => $slotCount,
            'business_date' => $this->today,
            'service_period_id' => $this->periodId,
            'status' => $status,
            'table_label' => implode('+', array_map(fn (DiningTable $table): string => $table->label, $tables)),
            'seated_at' => $isCompleted || $status === 'seated' ? $startedAt : null,
            'left_at' => $isCompleted ? $startedAt + 4500 : null,
            ...$values,
        ]);

        if (in_array($status, ['cancelled', 'no_show'], true)) {
            return;
        }

        $tableIds = array_map(fn (DiningTable $table): int => $table->id, $tables);
        $this->tableHoldService->hold($reservation->id, $tableIds, $startSlot, $isCompleted ? 5 : $slotCount);
        if ($status === 'seated') {
            DiningTable::query()->whereKey($tableIds)->update(['seated_reservation_id' => $reservation->id]);
        }
    }
}
