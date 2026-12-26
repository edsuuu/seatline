<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Exceptions\BookingException;
use App\Livewire\BookingFields;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Reserva anotada pela recepção: sem o máximo do link e sem antecedência, com a mesa que ela escolher.
 */
final class ReservationForm extends Component
{
    use BookingFields;

    #[Url(as: 'dia')]
    public string $date = '';

    public string $tableIds = '';

    public string $notes = '';

    #[Locked]
    public ?int $savedId = null;

    public function mount(): void
    {
        $this->idempotencyKey = (string) Str::uuid();

        $venue = Venue::query()->first();
        if (! is_null($venue) && ! $this->hasValidDate()) {
            $this->date = $venue->businessDate(now()->getTimestamp());
        }
    }

    public function startAnother(): void
    {
        $this->reset('partySize', 'startSlot', 'tableIds', 'notes', 'guestName', 'guestEmail', 'guestPhone', 'savedId');
        $this->idempotencyKey = (string) Str::uuid();
    }

    public function save(ReservationService $reservationService): void
    {
        $this->trimGuest();
        $this->validate(
            [
                'date' => ['required', 'date_format:Y-m-d'],
                'partySize' => ['required', 'integer', 'min:1', 'max:200'],
                'startSlot' => ['required', 'integer', 'min:1'],
                'tableIds' => ['nullable', 'regex:/^\d{1,9}(,\d{1,9}){0,3}$/'],
                'notes' => ['nullable', 'string', 'max:500'],
                ...$this->guestRules(),
            ],
            [
                'date.*' => 'Escolha uma data válida.',
                'partySize.*' => 'Diga quantas pessoas vêm.',
                'startSlot.*' => 'Escolha um horário.',
                'tableIds.*' => 'Escolha uma mesa da lista.',
                'notes.*' => 'A observação vai até 500 letras.',
                ...$this->guestMessages(),
            ],
        );

        try {
            $reservation = $reservationService->book(new BookingData(
                businessDate: $this->date,
                startSlot: (int) $this->startSlot,
                partySize: (int) $this->partySize,
                guestName: $this->guestName,
                guestEmail: $this->guestEmail === '' ? null : $this->guestEmail,
                guestPhone: $this->guestPhone === '' ? null : $this->guestPhone,
                idempotencyKey: $this->idempotencyKey,
                source: 'staff',
                tableIds: $this->tableIds === '' ? null : array_map(intval(...), explode(',', $this->tableIds)),
                notes: mb_trim($this->notes) === '' ? null : mb_trim($this->notes),
            ));
        } catch (BookingException $exception) {
            $this->addError('startSlot', $exception->getMessage());

            return;
        }

        $this->savedId = $reservation->id;
    }

    public function render(ReservationService $reservationService): View
    {
        $venue = Venue::query()->first();
        if (is_null($venue) || empty(ServicePeriod::forDomain())) {
            return view('livewire.staff.reservation-form', ['isOpen' => false, 'saved' => null]);
        }

        $partySize = (int) $this->partySize;
        $starts = $this->hasValidDate() && $partySize > 0 ? $reservationService->starts($venue, $this->date, $partySize, true) : [];
        if (! in_array((int) $this->startSlot, array_column($starts, 'slot'), true)) {
            $this->reset('startSlot');
        }

        $units = [];
        if (! empty($this->startSlot)) {
            foreach ($reservationService->freeUnits((int) $this->startSlot, (int) $this->startSlot + $venue->staySlots($partySize), $partySize) as $unit) {
                $units[] = ['value' => implode(',', $unit['table_ids']), 'label' => "Mesa {$unit['label']}, até {$unit['max_seats']} lugares"];
            }
        }
        if (! in_array($this->tableIds, array_column($units, 'value'), true)) {
            $this->reset('tableIds');
        }

        $saved = is_null($this->savedId) ? null : Reservation::query()->find($this->savedId);
        $today = $venue->businessDate(now()->getTimestamp());

        return view('livewire.staff.reservation-form', [
            'isOpen' => true,
            'firstDate' => $today,
            'lastDate' => $venue->clock()->dateAfter($today, $venue->horizon_days),
            'dateLabel' => $this->hasValidDate() ? Carbon::parse($this->date)->isoFormat('dddd, D [de] MMMM') : '',
            'periods' => $this->startsByPeriod($starts),
            'units' => $units,
            'saved' => is_null($saved) ? null : [
                'name' => $saved->guest_name,
                'party' => Reservation::partyLabel($saved->party_size),
                'when' => $venue->whenLabel($saved->start_slot),
                'tableLabel' => $saved->table_label,
                'address' => route('booking.show', ['token' => $saved->token_encrypted]),
            ],
        ]);
    }
}
