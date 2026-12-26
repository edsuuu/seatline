<?php

declare(strict_types=1);

namespace App\Console\Dev;

use App\Domain\SeatingPlan;
use App\Domain\WaitlistStatus;
use App\Exceptions\BookingException;
use App\Livewire\Staff\DoorQueue;
use App\Livewire\Staff\FloorView;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use App\Services\Shift\ShiftBoardService;
use App\Services\Waitlist\JoinData;
use App\Services\Waitlist\WaitlistService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Vive uma noite inventada na casa de exemplo, minuto a minuto, pelos mesmos serviços que o painel usa, e grava o que as
 * telas do salão mostram a cada 10 minutos. Roda num banco em memória: a casa desta pasta não é lida nem mudada.
 *
 * @phpstan-type Planned array{id: int, arrives_at: int, party: int}
 */
final class RecordNightCommand extends Command
{
    private const int SEED = 21;

    private const string DAY = '2026-11-13';

    private const int FIRST_MINUTE = 18 * 60 + 30;

    private const int FIRST_STEP = 19 * 60;

    private const int LAST_STEP = 23 * 60 + 30;

    private const int STEP_MINUTES = 10;

    private const array MEDIAN_STAYS = [66, 84, 100, 116];

    /** @var list<array{string, int, string, int|null}> hora, pessoas, nome e atraso em minutos; nulo para quem não vem */
    private const array BOOKINGS = [
        ['18:30', 2, 'Lia', 2], ['18:30', 4, 'Rui', 6], ['18:30', 2, 'Nina', 9], ['18:30', 6, 'Olga', 4],
        ['19:00', 2, 'Davi', 3], ['19:00', 4, 'Inês', 0], ['19:00', 8, 'Bento', 8], ['19:30', 2, 'Tito', 5],
        ['19:30', 4, 'Elis', 12], ['20:00', 2, 'Zeca', 4], ['20:00', 4, 'Hugo', null], ['20:30', 2, 'Aldo', 1],
        ['20:30', 4, 'Vera', 7], ['21:00', 10, 'Mara', 6], ['21:00', 2, 'Ciro', 3], ['21:30', 4, 'Dora', 2],
    ];

    /** @var list<array{string, int, string}> hora em que entra na fila, pessoas e nome */
    private const array QUEUE = [
        ['19:05', 2, 'Ana'], ['19:20', 4, 'Caio'], ['19:25', 2, 'Bia'], ['19:40', 5, 'Raul'], ['19:55', 2, 'Sara'],
        ['20:05', 3, 'Igor'], ['20:10', 2, 'Lara'], ['20:20', 4, 'Noel'], ['20:35', 2, 'Yara'], ['20:40', 3, 'Otto'],
        ['20:50', 2, 'Gil'], ['20:55', 6, 'Rosa'], ['21:00', 2, 'Teo'], ['21:05', 4, 'Cleo'], ['21:20', 2, 'Malu'],
    ];

    /** Quem desiste pelo link, e quem é chamado e não aparece. */
    private const string GIVES_UP = 'Raul';

    private const string MISSES_CALL = 'Sara';

    protected $signature = 'seatline:record-night';

    protected $description = 'Grava em site/media/night.json uma noite da casa de exemplo, para a página do projeto';

    private Randomizer $randomizer;

    /** @var array<int, Planned> */
    private array $coming = [];

    /** @var array<int, int> reserva sentada => minuto em que o grupo levanta */
    private array $leaving = [];

    /** @var array<int, int> entrada chamada => minuto em que o grupo chega à mesa */
    private array $walking = [];

    public function handle(ReservationService $reservationService, WaitlistService $waitlistService, ShiftBoardService $shiftBoardService): int
    {
        if (app()->isProduction()) {
            $this->error('Só fora de produção.');

            return self::FAILURE;
        }

        $this->randomizer = new Randomizer(new Mt19937(self::SEED));
        $this->openHouse();
        $this->bookNight($reservationService);

        $steps = [];
        for ($minute = self::FIRST_MINUTE; $minute <= self::LAST_STEP; $minute++) {
            $this->clockAt($minute);
            $this->release($minute, $reservationService);
            $this->callSilently('seatline:tick');
            $this->seatBooked($minute, $reservationService, $shiftBoardService);
            $this->join($minute, $waitlistService);
            $this->answerCalls($minute, $waitlistService);
            $this->callNext($minute, $waitlistService);

            if ($minute >= self::FIRST_STEP && $minute % self::STEP_MINUTES === 0) {
                $steps[] = $this->step($minute);
            }
        }

        $night = [
            'house' => Venue::query()->firstOrFail()->name,
            'bookings' => array_count_values(array_column(self::BOOKINGS, 0)),
            'steps' => $steps,
            'report' => $shiftBoardService->report()['tonight'] ?? [],
        ];
        File::ensureDirectoryExists(base_path('site/media'));
        File::put(base_path('site/media/night.json'), json_encode($night, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n");
        $this->info(count($steps).' horas da noite gravadas em site/media/night.json. '.json_encode($night['report'], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }

    private function openHouse(): void
    {
        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'database.default' => 'sqlite',
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.database' => ':memory:',
            'cache.default' => 'array',
            'mail.default' => 'array',
            'session.driver' => 'array',
            'seatline.demo_password' => bin2hex(random_bytes(12)),
        ]);
        DB::purge('sqlite');

        $this->clockAt(17 * 60);
        fake()->seed(self::SEED);
        $this->callSilently('migrate', ['--force' => true]);
        $this->callSilently('db:seed', ['--class' => DatabaseSeeder::class, '--force' => true]);

        // O histórico de 30 noites fica, porque é dele que sai a estimativa. A noite de hoje é a deste comando.
        DB::table('notices')->delete();
        DB::table('table_slots')->delete();
        Reservation::query()->where('business_date', '>=', self::DAY)->delete();
    }

    private function bookNight(ReservationService $reservationService): void
    {
        foreach (self::BOOKINGS as [$time, $party, $name, $delay]) {
            $minute = $this->minuteOf($time);
            $reservation = $reservationService->book(new BookingData(
                businessDate: self::DAY,
                startSlot: intdiv($this->instantOf($minute), 900),
                partySize: $party,
                guestName: $name,
                source: $party > 8 ? 'staff' : 'public',
            ));
            if (! is_null($delay)) {
                $this->coming[] = ['id' => $reservation->id, 'arrives_at' => $minute + $delay, 'party' => $party];
            }
        }
    }

    private function release(int $minute, ReservationService $reservationService): void
    {
        foreach ($this->leaving as $reservationId => $leavesAt) {
            if ($leavesAt <= $minute) {
                $reservationService->release($reservationId);
                unset($this->leaving[$reservationId]);
            }
        }
    }

    /**
     * Quem reservou senta ao chegar. Com a mesa ainda ocupada, a recepção muda a reserva para uma livre que o painel
     * oferece; se não há, o grupo espera na porta.
     */
    private function seatBooked(int $minute, ReservationService $reservationService, ShiftBoardService $shiftBoardService): void
    {
        foreach ($this->coming as $index => $planned) {
            if ($planned['arrives_at'] > $minute) {
                continue;
            }

            $conflict = array_find($shiftBoardService->board()['conflicts'] ?? [], fn (array $conflict): bool => $conflict['reservation_id'] === $planned['id']);
            try {
                if (! empty($conflict['free_units'])) {
                    $reservationService->move($planned['id'], $conflict['free_units'][0]['table_ids']);
                }
                $reservationService->seat($planned['id']);
            } catch (BookingException) {
                continue;
            }

            $this->leaving[$planned['id']] = $this->leavesAt($minute, $planned['party']);
            unset($this->coming[$index]);
        }
    }

    private function join(int $minute, WaitlistService $waitlistService): void
    {
        foreach (self::QUEUE as [$time, $party, $name]) {
            if ($this->minuteOf($time) === $minute) {
                $waitlistService->join(new JoinData($name, $party));
            }
        }
    }

    private function answerCalls(int $minute, WaitlistService $waitlistService): void
    {
        foreach ($this->walking as $entryId => $arrivesAt) {
            if ($arrivesAt > $minute) {
                continue;
            }

            $waitlistService->seat($entryId);
            $entry = WaitlistEntry::query()->findOrFail($entryId);
            $this->leaving[(int) $entry->reservation_id] = $this->leavesAt($minute, $entry->party_size);
            unset($this->walking[$entryId]);
        }
    }

    /**
     * A recepção chama um grupo por minuto, o primeiro para quem o painel sugere uma mesa.
     */
    private function callNext(int $minute, WaitlistService $waitlistService): void
    {
        foreach ($waitlistService->queue() as $place) {
            $entry = $place['entry'];
            if ($entry->status === WaitlistStatus::Waiting && $entry->guest_name === self::GIVES_UP && $entry->waitedMinutes() >= 45) {
                $waitlistService->leave($entry->id);

                continue;
            }
            if (is_null($place['suggestion'])) {
                continue;
            }

            $waitlistService->call($entry->id, $place['suggestion']['table_ids']);
            if ($entry->guest_name !== self::MISSES_CALL) {
                $this->walking[$entry->id] = $minute + $this->randomizer->getInt(2, 6);
            }

            return;
        }
    }

    /**
     * O que as telas do salão mostram agora, pelos dados que elas mesmas entregam à vista.
     *
     * @return array<string, mixed>
     */
    private function step(int $minute): array
    {
        $floor = Livewire::test(FloorView::class);
        $door = Livewire::test(DoorQueue::class);

        $tables = [];
        foreach ($floor->viewData('tables') as $table) {
            $tables[$table['label']] = [$table['state'], $table['sign']];
        }

        $labels = DiningTable::query()->pluck('label', 'id');
        $joins = [];
        foreach ($floor->viewData('joins') as $join) {
            if ($join['isVisible']) {
                $joins[] = "{$labels[$join['from']]}+{$labels[$join['to']]}";
            }
        }

        $queue = [];
        foreach ([...$door->viewData('called'), ...$door->viewData('waiting')] as $place) {
            $queue[] = [
                'position' => $place['position'],
                'name' => $place['name'],
                'party' => $place['party'],
                'waited' => $place['waited'],
                'detail' => isset($place['tableLabel']) ? "Chamado para a mesa {$place['tableLabel']}" : "Espera de {$place['range']}",
                'isCalled' => isset($place['tableLabel']),
            ];
        }

        return ['time' => sprintf('%02d:%02d', intdiv($minute, 60), $minute % 60), 'tables' => $tables, 'joins' => $joins, 'queue' => $queue];
    }

    private function leavesAt(int $minute, int $party): int
    {
        $stay = (int) round(self::MEDIAN_STAYS[SeatingPlan::band($party)] * $this->randomizer->getInt(80, 125) / 100);

        // A página termina com a casa vazia às 23:30.
        return min($minute + $stay, self::LAST_STEP - $this->randomizer->getInt(2, 25));
    }

    private function minuteOf(string $time): int
    {
        [$hours, $minutes] = explode(':', $time);

        return (int) $hours * 60 + (int) $minutes;
    }

    private function instantOf(int $minute): int
    {
        return (int) Carbon::parse(self::DAY, 'America/Sao_Paulo')->addMinutes($minute)->getTimestamp();
    }

    private function clockAt(int $minute): void
    {
        Carbon::setTestNow(Carbon::createFromTimestamp($this->instantOf($minute)));
    }
}
