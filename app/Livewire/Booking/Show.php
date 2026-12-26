<?php

declare(strict_types=1);

namespace App\Livewire\Booking;

use App\Domain\ReservationStatus;
use App\Models\Reservation;
use App\Models\Venue;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Show extends Component
{
    #[Locked]
    public int $reservationId;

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

    public function render(): View
    {
        $reservation = Reservation::query()->findOrFail($this->reservationId);
        $venue = Venue::query()->firstOrFail();

        return view('livewire.booking.show', [
            'venueName' => $venue->name,
            'venuePhone' => $venue->phone,
            'guestName' => $reservation->guest_name,
            'partySize' => $reservation->party_size,
            'dateLabel' => Carbon::parse($reservation->business_date)->isoFormat('dddd, D [de] MMMM'),
            'timeLabel' => $venue->clock()->timeLabel($reservation->start_slot),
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
