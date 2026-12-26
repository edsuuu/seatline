<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Domain\ReservationStatus;
use App\Domain\SlotClock;
use App\Exceptions\BookingException;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Booking\ReservationService;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

final class FloorView extends Component
{
    public string $notice = '';

    public string $problem = '';

    public function seat(int $reservationId, ReservationService $reservationService): void
    {
        $this->perform(fn () => $reservationService->seat($reservationId), 'Grupo na mesa.');
    }

    public function release(int $reservationId, ReservationService $reservationService): void
    {
        $this->perform(fn () => $reservationService->release($reservationId), 'Mesa liberada.');
    }

    public function logout(): void
    {
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();
        $this->redirectRoute('staff.login');
    }

    public function render(): View
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            return view('livewire.staff.floor-view', ['venueName' => null, 'tables' => [], 'reservations' => []]);
        }

        $clock = $venue->clock();
        $now = now()->getTimestamp();
        $businessDate = $clock->businessDate($now, ServicePeriod::forDomain());

        $reservations = [];
        $upcoming = [];
        $rows = Reservation::query()
            ->where('business_date', $businessDate)
            ->whereIn('status', [ReservationStatus::Booked, ReservationStatus::Seated])
            ->orderBy('start_slot')
            ->orderBy('id')
            ->get();
        foreach ($rows as $row) {
            $isSeated = $row->status === ReservationStatus::Seated;
            $timeLabel = $clock->timeLabel($row->start_slot);
            $reservations[] = [
                'id' => $row->id,
                'guestName' => $row->guest_name,
                'partySize' => $row->party_size,
                'tableLabel' => $row->table_label,
                'timeLabel' => $timeLabel,
                'isSeated' => $isSeated,
            ];
            if (! $isSeated) {
                $upcoming[$row->table_label] ??= $timeLabel;
            }
        }

        $tables = [];
        foreach (DiningTable::query()->with('seatedReservation')->orderBy('id')->get() as $table) {
            $seated = $table->seatedReservation;
            $tables[] = [
                'id' => $table->id,
                'label' => $table->label,
                'seats' => $table->max_seats,
                'isActive' => $table->is_active,
                'seatedMinutes' => is_null($seated) ? null : intdiv($now - (int) $seated->seated_at, 60),
                'nextTime' => $upcoming[$table->label] ?? null,
            ];
        }

        return view('livewire.staff.floor-view', [
            'venueName' => $venue->name,
            'nowLabel' => $clock->timeLabel(SlotClock::slotAt($now)),
            'tables' => $tables,
            'reservations' => $reservations,
        ]);
    }

    /**
     * @param  Closure(): void  $action
     */
    private function perform(Closure $action, string $success): void
    {
        $this->reset('notice', 'problem');

        try {
            $action();
            $this->notice = $success;
        } catch (BookingException $exception) {
            $this->problem = $exception->getMessage();
        }
    }
}
