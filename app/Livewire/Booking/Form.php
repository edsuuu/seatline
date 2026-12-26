<?php

declare(strict_types=1);

namespace App\Livewire\Booking;

use App\Exceptions\BookingException;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Access\AttemptLimiter;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Form extends Component
{
    public string $date = '';

    public int|string $partySize = 2;

    public int|string|null $startSlot = null;

    public string $guestName = '';

    public string $guestEmail = '';

    public string $guestPhone = '';

    #[Locked]
    public string $idempotencyKey = '';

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

    public function confirm(ReservationService $reservationService, AttemptLimiter $attemptLimiter): void
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            $this->addError('startSlot', BookingException::venueNotOpen()->getMessage());

            return;
        }

        $this->guestName = mb_trim($this->guestName);
        $this->guestEmail = mb_strtolower(mb_trim($this->guestEmail));
        $this->guestPhone = mb_trim($this->guestPhone);

        $this->validate(
            [
                'date' => ['required', 'date_format:Y-m-d'],
                'partySize' => ['required', 'integer', 'min:1', "max:{$venue->max_party_online}"],
                'startSlot' => ['required', 'integer', 'min:1'],
                'guestName' => ['required', 'string', 'max:120'],
                'guestEmail' => ['nullable', 'required_without:guestPhone', 'email', 'max:255'],
                'guestPhone' => ['nullable', 'string', 'regex:/^[0-9 ()+\-]{8,30}$/'],
            ],
            [
                'date.*' => 'Escolha uma data válida.',
                'partySize.max' => BookingException::invalidParty($venue->max_party_online)->getMessage(),
                'partySize.*' => 'Diga quantas pessoas vêm.',
                'startSlot.*' => 'Escolha um horário.',
                'guestName.*' => 'Diga o nome de quem reserva.',
                'guestEmail.required_without' => 'Informe um e-mail ou um telefone.',
                'guestEmail.*' => 'Confira o e-mail.',
                'guestPhone.*' => 'Confira o telefone.',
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
            return view('livewire.booking.form', ['venueName' => $venue?->name, 'isOpen' => false]);
        }

        $today = $venue->clock()->businessDate(now()->getTimestamp(), ServicePeriod::forDomain());
        $partySize = (int) $this->partySize;
        $hasValidChoice = $partySize >= 1 && $partySize <= $venue->max_party_online
            && Validator::make(['date' => $this->date], ['date' => ['required', 'date_format:Y-m-d']])->passes();

        $starts = $hasValidChoice ? $reservationService->starts($venue, $this->date, $partySize) : [];
        if (! in_array((int) $this->startSlot, array_column($starts, 'slot'), true)) {
            $this->startSlot = null;
        }

        return view('livewire.booking.form', [
            'venueName' => $venue->name,
            'isOpen' => true,
            'firstDate' => $today,
            'lastDate' => $venue->clock()->dateAfter($today, $venue->horizon_days),
            'maximumParty' => $venue->max_party_online,
            'periods' => collect($starts)->groupBy('period_name')->all(),
        ]);
    }
}
