<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Domain\WaitlistStatus;
use App\Exceptions\BookingException;
use App\Models\Reservation;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\JoinData;
use App\Services\Waitlist\WaitlistService;
use App\Services\Waitlist\WaitQuoteService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * A fila na coluna da porta.
 *
 * @phpstan-import-type Place from WaitlistService
 * @phpstan-import-type Range from \App\Domain\WaitEstimator
 */
final class DoorQueue extends Component
{
    use HandlesQueue;

    private const int SHOWN_GROUPS = 8;

    private const int MISSED_CALL_MINUTES = 10;

    public ?int $openId = null;

    public bool $isShowingCode = false;

    public bool $isShowingAll = false;

    public bool $isAdding = false;

    public string $callTo = '';

    public string $guestName = '';

    public string $guestEmail = '';

    public int|string $partySize = 2;

    public function toggle(int $entryId): void
    {
        $isOpen = $this->openId === $entryId;
        $this->reset('openId', 'isShowingCode', 'callTo', 'notice', 'problem');
        $this->openId = $isOpen ? null : $entryId;
    }

    public function toggleCode(): void
    {
        $this->isShowingCode = ! $this->isShowingCode;
    }

    public function toggleAll(): void
    {
        $this->isShowingAll = ! $this->isShowingAll;
    }

    public function toggleForm(): void
    {
        $isAdding = ! $this->isAdding;
        $this->reset('guestName', 'guestEmail', 'partySize', 'notice', 'problem');
        $this->resetValidation();
        $this->isAdding = $isAdding;
    }

    public function callToChosen(WaitlistService $waitlistService): void
    {
        $this->callGroup((int) $this->openId, $this->callTo, $waitlistService);
    }

    public function seatAtChosen(WaitlistService $waitlistService): void
    {
        $targets = $this->tableIdsFrom($this->callTo);
        if (empty($targets)) {
            $this->reset('notice');
            $this->problem = 'Escolha a mesa.';

            return;
        }

        $this->perform(fn () => $waitlistService->seat((int) $this->openId, $targets), 'Grupo na mesa.');
        $this->dispatch('queue-changed');
    }

    public function add(WaitlistService $waitlistService): void
    {
        $this->guestName = mb_trim($this->guestName);
        $this->guestEmail = mb_strtolower(mb_trim($this->guestEmail));
        $this->validate(
            [
                'guestName' => ['required', 'string', 'max:120'],
                'guestEmail' => ['nullable', 'email', 'max:255'],
                'partySize' => ['required', 'integer', 'min:1', 'max:200'],
            ],
            ['guestName.*' => 'Diga o nome do grupo.', 'guestEmail.*' => 'Confira o e-mail.', 'partySize.*' => 'Diga quantas pessoas vêm.'],
        );

        try {
            $entry = $waitlistService->join(new JoinData($this->guestName, (int) $this->partySize, $this->guestEmail === '' ? null : $this->guestEmail, source: 'staff'));
        } catch (BookingException $exception) {
            $this->addError('partySize', $exception->getMessage());

            return;
        }

        $this->toggleForm();
        $this->openId = $entry->id;
        $this->isShowingCode = true;
        $this->notice = 'Grupo na fila. Mostre o código para ele acompanhar pelo celular.';
        $this->dispatch('queue-changed');
    }

    /**
     * @param  Place  $place
     * @param  Range|null  $range
     * @return array<string, mixed>
     */
    private function placeView(array $place, ?array $range): array
    {
        $entry = $place['entry'];
        $isOpen = $this->openId === $entry->id;
        $units = [];
        foreach ($isOpen ? $place['units'] : [] as $unit) {
            $units[] = ['value' => implode(',', $unit['table_ids']), 'label' => "Mesa {$unit['label']}, até {$unit['max_seats']} lugares"];
        }

        return [
            'id' => $entry->id,
            'position' => $place['position'],
            'name' => $entry->guest_name ?? 'Grupo sem nome',
            'party' => Reservation::partyLabel($entry->party_size),
            'waited' => $entry->waitedMinutes(),
            'range' => is_null($range) ? null : "{$range['low']} a {$range['high']} min",
            'callMinutes' => $entry->callMinutesLeft(),
            'isOpen' => $isOpen,
            'units' => $units,
            'suggestion' => is_null($place['suggestion']) ? null : ['tableIds' => implode(',', $place['suggestion']['table_ids']), 'label' => $place['suggestion']['label']],
            'address' => $isOpen && $this->isShowingCode ? $entry->address() : null,
        ];
    }

    /**
     * Chamadas que venceram há pouco, com o próximo que cabe na mesa que voltou.
     *
     * @param  list<Place>  $queue
     * @return list<array<string, mixed>>
     */
    private function missedCalls(array $queue, string $businessDate): array
    {
        $entries = WaitlistEntry::query()
            ->where('business_date', $businessDate)
            ->where('status', WaitlistStatus::NoShow)
            ->whereNotNull('reservation_id')
            ->where('closed_at', '>=', now()->getTimestamp() - self::MISSED_CALL_MINUTES * 60)
            ->orderByDesc('closed_at')
            ->limit(2)
            ->get();
        $labels = Reservation::query()->whereKey($entries->pluck('reservation_id'))->pluck('table_label', 'id');

        $missed = [];
        foreach ($entries as $entry) {
            $label = (string) $labels[$entry->reservation_id];
            $next = null;
            foreach ($queue as $place) {
                $unit = array_find($place['units'], fn (array $unit): bool => $unit['label'] === $label && $unit['min_seats'] <= $place['entry']->party_size);
                if (! is_null($unit)) {
                    $next = ['id' => $place['entry']->id, 'name' => $place['entry']->guest_name ?? 'Grupo sem nome', 'tableIds' => implode(',', $unit['table_ids'])];

                    break;
                }
            }

            $missed[] = ['id' => $entry->id, 'name' => $entry->guest_name ?? 'Grupo sem nome', 'tableLabel' => $label, 'next' => $next];
        }

        return $missed;
    }

    public function render(WaitlistService $waitlistService, WaitQuoteService $waitQuoteService): View
    {
        $venue = Venue::query()->firstOrFail();
        $queue = $waitlistService->queue();
        $ranges = $waitQuoteService->ranges();
        $tableLabels = Reservation::query()->whereKey(array_filter(array_map(fn (array $place): ?int => $place['entry']->reservation_id, $queue)))->pluck('table_label', 'id');

        $called = [];
        $waiting = [];
        foreach ($queue as $place) {
            $view = $this->placeView($place, $ranges[$place['entry']->id] ?? null);
            if ($place['entry']->status === WaitlistStatus::Called) {
                $called[] = [...$view, 'tableLabel' => $tableLabels[$place['entry']->reservation_id] ?? ''];

                continue;
            }

            $waiting[] = $view;
        }

        $hidden = max(0, count($waiting) - self::SHOWN_GROUPS);
        $shown = $this->isShowingAll
            ? $waiting
            : array_values(array_filter($waiting, fn (array $view, int $index): bool => $index < self::SHOWN_GROUPS || $view['isOpen'], ARRAY_FILTER_USE_BOTH));

        return view('livewire.staff.door-queue', [
            'called' => $called,
            'waiting' => $shown,
            'hidden' => $hidden,
            'missed' => $this->missedCalls($queue, $venue->businessDate(now()->getTimestamp())),
        ]);
    }
}
