<?php

declare(strict_types=1);

namespace App\Livewire\Booking;

use App\Exceptions\BookingException;
use App\Livewire\BookingFields;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Access\AttemptLimiter;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Component;

/**
 * Reserva pelo link. O campo website é isca: fica escondido, e só robô preenche.
 */
final class Form extends Component
{
    use BookingFields;

    public string $date = '';

    public string $website = '';

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();

        $venue = Venue::query()->first();
        if (! is_null($venue)) {
            $this->date = $venue->clock()->businessDate(now()->getTimestamp(), ServicePeriod::forDomain());
        }
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['date', 'partySize'], true)) {
            $this->resetErrorBag();
        }
    }

    public function showNextDay(): void
    {
        $venue = Venue::query()->first();
        if (is_null($venue) || ! $this->hasValidDate()) {
            return;
        }

        $this->date = $venue->clock()->dateAfter($this->date, 1);
        $this->resetErrorBag();
    }

    public function confirm(ReservationService $reservationService, AttemptLimiter $attemptLimiter): void
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            $this->addError('startSlot', BookingException::venueNotOpen()->getMessage());

            return;
        }

        $this->trimGuest();
        if ($this->website !== '') {
            $this->addError('startSlot', BookingException::failed()->getMessage());

            return;
        }

        $this->validate(
            [
                'date' => ['required', 'date_format:Y-m-d'],
                'partySize' => ['required', 'integer', 'min:1', "max:{$venue->max_party_online}"],
                'startSlot' => ['required', 'integer', 'min:1'],
                ...$this->guestRules(),
                'guestEmail' => ['nullable', 'required_without:guestPhone', 'email', 'max:255'],
            ],
            [
                'date.*' => 'Escolha uma data válida.',
                'partySize.max' => BookingException::invalidParty($venue->max_party_online)->getMessage(),
                'partySize.*' => 'Diga quantas pessoas vêm.',
                'startSlot.*' => 'Escolha um horário.',
                ...$this->guestMessages(),
            ],
        );

        try {
            $attemptLimiter->hit('booking');
            $reservation = $reservationService->book(new BookingData(
                businessDate: $this->date,
                startSlot: (int) $this->startSlot,
                partySize: (int) $this->partySize,
                guestName: $this->guestName,
                guestEmail: $this->guestEmail === '' ? null : $this->guestEmail,
                guestPhone: $this->guestPhone === '' ? null : $this->guestPhone,
                idempotencyKey: $this->idempotencyKey,
            ));
        } catch (BookingException $exception) {
            $this->startSlot = null;
            $this->addError('startSlot', $exception->getMessage());

            return;
        }

        $this->redirectRoute('booking.show', ['token' => $reservation->token_encrypted]);
    }

    public function render(ReservationService $reservationService): View
    {
        $venue = Venue::query()->first();
        if (is_null($venue) || empty(ServicePeriod::forDomain())) {
            return view('livewire.booking.form', [
                'venueName' => $venue?->name,
                'venuePhone' => $venue?->phone,
                'phoneLink' => $venue?->phoneLink(),
                'isOpen' => false,
            ]);
        }

        $today = $venue->clock()->businessDate(now()->getTimestamp(), ServicePeriod::forDomain());
        $partySize = (int) $this->partySize;
        $hasValidChoice = $partySize >= 1 && $partySize <= $venue->max_party_online && $this->hasValidDate();

        $starts = $hasValidChoice ? $reservationService->starts($venue, $this->date, $partySize) : [];
        if (! in_array((int) $this->startSlot, array_column($starts, 'slot'), true)) {
            $this->startSlot = null;
        }

        $chosen = array_find($starts, fn (array $start): bool => $start['slot'] === (int) $this->startSlot);
        $lastDate = $venue->clock()->dateAfter($today, $venue->horizon_days);

        return view('livewire.booking.form', [
            'venueName' => $venue->name,
            'venuePhone' => $venue->phone,
            'phoneLink' => $venue->phoneLink(),
            'isOpen' => true,
            'firstDate' => $today,
            'lastDate' => $lastDate,
            'canShowNextDay' => $this->hasValidDate() && $this->date >= $today && $this->date < $lastDate,
            'maximumParty' => $venue->max_party_online,
            'partyLabel' => Reservation::partyLabel(max(1, $partySize)),
            'dateLabel' => $this->hasValidDate() ? Carbon::parse($this->date)->isoFormat('dddd, D [de] MMMM') : '',
            'periods' => $this->startsByPeriod($starts),
            'chosenTime' => $chosen['label'] ?? null,
        ]);
    }
}
