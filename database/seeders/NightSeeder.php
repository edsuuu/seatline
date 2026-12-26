<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\SeatingPlan;
use App\Domain\SlotClock;
use App\Models\DiningTable;
use App\Models\Notice;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Booking\TableHoldService;
use App\Services\Waitlist\WaitQuoteService;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Movimento inventado da casa de exemplo: 30 noites de histórico, a noite de hoje cheia e a de amanhã começando.
 * Escreve direto, sem passar por book(), porque o passado não pode ser reservado; os quartos saem do TableHoldService.
 */
final class NightSeeder extends Seeder
{
    /** @var array<array-key, list<int>> inícios por mesa ou junção, em quartos de hora depois da abertura */
    private const array TONIGHT = [
        '1' => [0, 8, 16], '2' => [2, 10, 18], '3' => [0], '11' => [4], '12' => [2, 8, 16],
        '4' => [0, 8, 16], '5' => [2], '6' => [0, 8, 16],
        // A mesa 7 fica livre até as 22:00, e as que só têm o primeiro grupo giram para a fila.
        '7' => [16],
        '8' => [0, 8], '9' => [0], '8+9' => [16], '10' => [0, 10, 20],
    ];

    private const array MEDIAN_STAYS = [72, 92, 112, 132];

    public function __construct(private readonly TableHoldService $tableHoldService, private readonly WaitQuoteService $waitQuoteService) {}

    public function run(): void
    {
        $venue = Venue::query()->firstOrFail();
        $clock = $venue->clock();
        $now = now()->getTimestamp();
        $today = $venue->businessDate($now);

        $guests = [];
        for ($number = 0; $number < 90; $number++) {
            $guests[] = Reservation::factory()->raw();
        }
        for ($days = 30; $days >= 1; $days--) {
            $this->pastNight($venue, $clock->dateAfter($today, -$days), $guests);
        }

        $this->bookedNight($venue, $today, self::TONIGHT, $now);
        $this->bookedNight($venue, $clock->dateAfter($today, 1), ['1' => [8], '4' => [6], '8' => [8], '10' => [10]], $now);
        $this->queue($today, $now);
    }

    /**
     * @param  non-empty-list<array<array-key, mixed>>  $guests
     */
    private function pastNight(Venue $venue, string $date, array $guests): void
    {
        [$periodId, $opens] = $this->dinner($venue, $date);
        $reservations = [];
        foreach (DiningTable::query()->orderBy('id')->get() as $table) {
            foreach ([0, 9, 18] as $quarters) {
                $party = fake()->numberBetween(max($table->min_seats, $table->max_seats - 1), $table->max_seats);
                $seatedAt = $opens + $quarters * SlotClock::SLOT_SECONDS + fake()->numberBetween(0, 14) * 60;
                $status = fake()->randomElement([...array_fill(0, 17, 'completed'), 'no_show', 'no_show', 'cancelled']);
                $guest = fake()->randomElement($guests);
                $isCompleted = $status === 'completed';
                $stay = $this->stay($party);
                $reservations[] = [
                    ...$guest,
                    'contact_hash' => Reservation::contactHash($guest['guest_email'], $guest['guest_phone']),
                    'source' => fake()->randomElement(['public', 'public', 'staff']),
                    'party_size' => $party,
                    'start_slot' => SlotClock::slotAt($opens) + $quarters,
                    'slot_count' => $venue->staySlots($party),
                    'business_date' => $date,
                    'service_period_id' => $periodId,
                    'status' => $status,
                    'table_label' => $table->label,
                    'seated_at' => $isCompleted ? $seatedAt : null,
                    'left_at' => $isCompleted ? $seatedAt + $stay * 60 : null,
                    'no_show_at' => $status === 'no_show' ? $seatedAt + 900 : null,
                    'cancelled_at' => $status === 'cancelled' ? $opens - 7200 : null,
                ];
            }
        }
        Reservation::query()->insert($reservations);

        $entries = [];
        foreach (range(1, 5) as $number) {
            $joinedAt = $opens + 3600 + $number * 1500;
            $low = 5 * fake()->numberBetween(2, 6);
            $waited = $low + fake()->numberBetween(-5, 45);
            $entries[] = WaitlistEntry::factory()->raw([
                'guest_name' => fake()->firstName(),
                'party_size' => fake()->numberBetween(1, 6),
                'business_date' => $date,
                'status' => $number === 5 ? 'no_show' : 'seated',
                'joined_at' => $joinedAt,
                'called_at' => $joinedAt + $waited * 60,
                'seated_at' => $number === 5 ? null : $joinedAt + ($waited + 3) * 60,
                'closed_at' => $number === 5 ? $joinedAt + ($waited + 10) * 60 : null,
                'quoted_low_minutes' => $low,
                'quoted_high_minutes' => $low + 40,
            ]);
        }
        WaitlistEntry::query()->insert($entries);
    }

    /**
     * Cada reserva no estado que a hora de agora pede: concluída, na mesa ou por chegar.
     *
     * @param  array<array-key, list<int>>  $plan
     */
    private function bookedNight(Venue $venue, string $date, array $plan, int $now): void
    {
        [$periodId, $opens] = $this->dinner($venue, $date);
        $tables = DiningTable::query()->orderBy('id')->get();

        foreach ($plan as $label => $starts) {
            $labels = explode('+', (string) $label);
            $tableIds = [];
            $seats = 0;
            foreach ($tables->whereIn('label', $labels) as $table) {
                $tableIds[] = $table->id;
                $seats += $table->max_seats;
            }

            foreach ($starts as $index => $quarters) {
                $party = max(1, $seats - $index % 2);
                $slotCount = $venue->staySlots($party);
                $start = $opens + $quarters * SlotClock::SLOT_SECONDS;
                $isOver = $start + $slotCount * SlotClock::SLOT_SECONDS <= $now;
                $isSeated = ! $isOver && $start < $now;
                $leftAt = $isOver ? $start + ($slotCount - 1) * SlotClock::SLOT_SECONDS : null;

                $reservation = Reservation::factory()->create([
                    ...Reservation::newToken(),
                    'source' => count($labels) > 1 || $party > $venue->max_party_online ? 'staff' : 'public',
                    'party_size' => $party,
                    'start_slot' => SlotClock::slotAt($start),
                    'slot_count' => $slotCount,
                    'business_date' => $date,
                    'service_period_id' => $periodId,
                    'status' => $isOver ? 'completed' : ($isSeated ? 'seated' : 'booked'),
                    'table_label' => (string) $label,
                    'seated_at' => $isOver || $isSeated ? min($now, $start + 180) : null,
                    'left_at' => $leftAt,
                ]);
                $reservation->update(['contact_hash' => Reservation::contactHash($reservation->guest_email, $reservation->guest_phone)]);

                $this->tableHoldService->hold($reservation->id, $tableIds, $reservation->start_slot, $isOver ? $slotCount - 1 : $slotCount);
                if ($isSeated) {
                    DiningTable::query()->whereKey($tableIds)->update(['seated_reservation_id' => $reservation->id]);
                }

                Notice::query()->create([
                    'kind' => 'reservation_confirmed', 'status' => 'sent', 'attempts' => 1,
                    'next_attempt_at' => $now, 'sent_at' => $now, 'reservation_id' => $reservation->id,
                ]);
            }
        }
    }

    // Só com a casa aberta: fila de porta fechada não existe.
    private function queue(string $today, int $now): void
    {
        $venue = Venue::query()->firstOrFail();
        [, $opens, $closes] = $this->dinner($venue, $today);
        if ($now < $opens || $now >= $closes) {
            return;
        }

        foreach ([[2, 18], [4, 11], [2, 4]] as [$party, $minutesAgo]) {
            $quote = $this->waitQuoteService->quote($party);
            WaitlistEntry::factory()->create([
                ...WaitlistEntry::newToken(),
                'party_size' => $party,
                'guest_email' => null,
                'business_date' => $today,
                'joined_at' => $now - $minutesAgo * 60,
                'quoted_low_minutes' => $quote['low'] ?? null,
                'quoted_high_minutes' => $quote['high'] ?? null,
                'quote_is_initial' => $quote['is_initial'] ?? false,
            ]);
        }
    }

    /**
     * @return array{int, int, int} id do turno, abertura e fechamento
     */
    private function dinner(Venue $venue, string $date): array
    {
        $periods = ServicePeriod::forDomain();
        $found = array_find($periods, fn (array $period): bool => $period['name'] === 'Jantar' && ! is_null($venue->clock()->window($period, $date)));
        $window = is_null($found) ? null : $venue->clock()->window($found, $date);
        if (is_null($found) || is_null($window)) {
            throw new RuntimeException("Sem jantar em {$date}.");
        }

        return [$found['id'], $window['opens'], $window['closes']];
    }

    private function stay(int $partySize): int
    {
        return (int) round(self::MEDIAN_STAYS[SeatingPlan::band($partySize)] * fake()->randomFloat(2, 0.7, 1.4));
    }
}
