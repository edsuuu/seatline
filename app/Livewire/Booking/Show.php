<?php

declare(strict_types=1);

namespace App\Livewire\Booking;

use App\Domain\ReservationStatus;
use App\Domain\SlotClock;
use App\Exceptions\BookingException;
use App\Models\Reservation;
use App\Models\Venue;
use App\Services\Booking\ReservationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Show extends Component
{
    #[Locked]
    public int $reservationId;

    public string $problem = '';

    // Só o segredo errado conta para o limite: o link certo nunca é barrado.
    public function mount(string $token): void
    {
        $reservation = Reservation::findByToken($token);
        if (! is_null($reservation)) {
            $this->reservationId = $reservation->id;

            return;
        }

        $key = 'wrong-link:'.request()->ip();
        abort_if(RateLimiter::tooManyAttempts($key, (int) config('seatline.limits.wrong_link_per_hour')), 429);
        RateLimiter::hit($key, 3600);
        abort(404);
    }

    public function cancel(ReservationService $reservationService): void
    {
        $this->reset('problem');

        try {
            $reservationService->cancel($this->reservationId, true);
        } catch (BookingException $exception) {
            $this->problem = $exception->getMessage();
        }
    }

    public function render(): View
    {
        $reservation = Reservation::query()->findOrFail($this->reservationId);
        $venue = Venue::query()->firstOrFail();
        $start = $reservation->start_slot * SlotClock::SLOT_SECONDS;
        $calendarDate = $venue->clock()->localDate($start);
        $isBooked = $reservation->status === ReservationStatus::Booked;
        $deadline = $start - $venue->cancel_until_minutes * 60;

        return view('livewire.booking.show', [
            'venueName' => $venue->name,
            'venuePhone' => $venue->phone,
            'phoneLink' => $venue->phoneLink(),
            'guestName' => $reservation->guest_name,
            'party' => Reservation::partyLabel($reservation->party_size),
            'dateLabel' => Carbon::parse($calendarDate)->isoFormat('dddd, D [de] MMMM'),
            // Depois da meia-noite, a data do calendário já não é a do jantar.
            'serviceDayLabel' => $calendarDate === $reservation->business_date ? null : Carbon::parse($reservation->business_date)->isoFormat('dddd'),
            'timeLabel' => $venue->clock()->timeLabel($reservation->start_slot),
            'isBooked' => $isBooked,
            'isCancelled' => $reservation->status === ReservationStatus::Cancelled,
            'canCancel' => $isBooked && now()->getTimestamp() <= $deadline,
            'cancelMinutes' => $venue->cancel_until_minutes,
            'statusLabel' => match ($reservation->status) {
                ReservationStatus::Booked => 'Confirmada',
                ReservationStatus::Seated => 'Grupo na mesa',
                ReservationStatus::Completed => 'Concluída',
                ReservationStatus::Cancelled => 'Cancelada',
                ReservationStatus::NoShow => 'Não compareceu',
            },
        ]);
    }
}
