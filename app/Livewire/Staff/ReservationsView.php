<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Domain\SlotClock;
use App\Models\Reservation;
use App\Models\Venue;
use App\Services\Booking\ReservationService;
use App\Services\Booking\TableHoldService;
use App\Services\Shift\ShiftBoardService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Url;
use Livewire\Component;

final class ReservationsView extends Component
{
    use RearrangesReservations;

    private const array GROUPS = [
        'late' => 'Atrasada',
        'called' => 'Chamada',
        'arriving' => 'Vai chegar',
        'seated' => 'Na mesa',
        'completed' => 'Concluída',
        'cancelled' => 'Cancelada',
        'no_show' => 'Não veio',
    ];

    #[Url(as: 'dia')]
    public string $date = '';

    #[Url(as: 'estado')]
    public string $group = '';

    public ?int $openId = null;

    public function filter(string $group): void
    {
        $this->group = $group;
        $this->close();
    }

    public function updatedDate(): void
    {
        $this->close();
    }

    public function toggle(int $reservationId): void
    {
        $isOpen = $this->openId === $reservationId;
        $this->close();
        $this->openId = $isOpen ? null : $reservationId;
    }

    public function move(int $reservationId, ReservationService $reservationService): void
    {
        $this->moveReservation($reservationId, $this->moveTo, $reservationService);
    }

    public function cancel(int $reservationId, ReservationService $reservationService): void
    {
        $this->close();
        $this->perform(fn () => $reservationService->cancel($reservationId), 'Reserva cancelada.');
    }

    private function close(): void
    {
        $this->reset('openId', 'moveTo', 'newPartySize', 'notice', 'problem');
    }

    public function render(ShiftBoardService $shiftBoardService, ReservationService $reservationService, TableHoldService $tableHoldService): View
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            return view('livewire.staff.reservations-view', ['isInstalled' => false]);
        }

        $today = $venue->businessDate(now()->getTimestamp());
        if (Validator::make(['date' => $this->date], ['date' => ['required', 'date_format:Y-m-d']])->fails()) {
            $this->date = $today;
        }

        $nowSlot = SlotClock::slotAt(now()->getTimestamp());
        $rows = [];
        $change = null;
        $counts = array_fill_keys(array_keys(self::GROUPS), 0);
        foreach ($shiftBoardService->reservations($this->date) as $row) {
            $counts[$row['group']]++;
            if ($this->group !== '' && $row['group'] !== $this->group) {
                continue;
            }

            // Quem está na mesa ou foi chamado está no salão agora, mesmo que o dia dele já tenha virado.
            $isOnFloor = in_array($row['group'], ['called', 'seated'], true) || ($this->date === $today && in_array($row['group'], ['arriving', 'late'], true));
            $canCancel = in_array($row['group'], ['arriving', 'late'], true);
            $canChange = $canCancel && $row['end_slot'] > $nowSlot;
            if ($canChange && $row['id'] === $this->openId) {
                $change = ['id' => $row['id'], 'partySize' => $row['party_size'], 'targets' => $this->moveTargets($row, $tableHoldService->tableIds($row['id']), $reservationService)];
            }

            $rows[] = [
                'id' => $row['id'],
                'time' => $row['time_label'],
                'name' => $row['guest_name'] ?? 'Grupo sem nome',
                'party' => Reservation::partyLabel($row['party_size']),
                'tableLabel' => $row['table_label'],
                'tableId' => $isOnFloor ? $row['table_ids'][0] ?? null : null,
                'group' => $row['group'],
                'groupLabel' => self::GROUPS[$row['group']],
                'pastNoShows' => $row['past_no_shows'],
                'notes' => $row['notes'],
                'canCancel' => $canCancel,
                'canChange' => $canChange,
            ];
        }

        $filters = [['value' => '', 'label' => 'Todas', 'count' => array_sum($counts)]];
        foreach (self::GROUPS as $value => $label) {
            if ($counts[$value] > 0 || $this->group === $value) {
                $filters[] = ['value' => $value, 'label' => $label, 'count' => $counts[$value]];
            }
        }

        return view('livewire.staff.reservations-view', [
            'isInstalled' => true,
            'dateLabel' => Carbon::parse($this->date)->isoFormat('dddd, D [de] MMMM'),
            'isToday' => $this->date === $today,
            'filters' => $filters,
            'rows' => $rows,
            'change' => $change,
            'total' => array_sum($counts),
        ]);
    }
}
