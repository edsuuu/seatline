<?php

declare(strict_types=1);

namespace App\Livewire;

use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * O que a reserva pelo link e a da recepção pedem igual. O componente tem o próprio $date.
 *
 * @phpstan-import-type Start from \App\Domain\Availability
 */
trait BookingFields
{
    public int|string $partySize = 2;

    public int|string|null $startSlot = null;

    public string $guestName = '';

    public string $guestEmail = '';

    public string $guestPhone = '';

    #[Locked]
    public string $idempotencyKey = '';

    private function hasValidDate(): bool
    {
        return Validator::make(['date' => $this->date], ['date' => ['required', 'date_format:Y-m-d']])->passes();
    }

    /**
     * Horários por turno, com a hora separada do aviso de relógio que voltou.
     *
     * @param  list<Start>  $starts
     * @return array<string, list<array{slot: int, time: string, detail: string}>>
     */
    private function startsByPeriod(array $starts): array
    {
        $periods = [];
        foreach ($starts as $start) {
            $periods[$start['period_name']][] = [
                'slot' => $start['slot'],
                'time' => Str::before($start['label'], ' ('),
                'detail' => str_contains($start['label'], '(') ? Str::between($start['label'], '(', ')') : '',
            ];
        }

        return $periods;
    }

    private function trimGuest(): void
    {
        $this->guestName = mb_trim($this->guestName);
        $this->guestEmail = mb_strtolower(mb_trim($this->guestEmail));
        $this->guestPhone = mb_trim($this->guestPhone);
    }

    /**
     * @return array<string, list<string>>
     */
    private function guestRules(): array
    {
        return [
            'guestName' => ['required', 'string', 'max:120'],
            'guestEmail' => ['nullable', 'email', 'max:255'],
            'guestPhone' => ['nullable', 'string', 'regex:/^[0-9 ()+\-]{8,30}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function guestMessages(): array
    {
        return [
            'guestName.*' => 'Diga o nome de quem reserva.',
            'guestEmail.required_without' => 'Informe um e-mail ou um telefone.',
            'guestEmail.*' => 'Confira o e-mail.',
            'guestPhone.*' => 'Confira o telefone.',
        ];
    }
}
