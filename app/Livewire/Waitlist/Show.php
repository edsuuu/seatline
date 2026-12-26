<?php

declare(strict_types=1);

namespace App\Livewire\Waitlist;

use App\Domain\FloorPlan;
use App\Domain\WaitlistStatus;
use App\Exceptions\BookingException;
use App\Models\Reservation;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Access\AttemptLimiter;
use App\Services\Waitlist\WaitlistService;
use App\Services\Waitlist\WaitQuoteService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Página do grupo na fila. Desenha uma mesa com uma cadeira por pessoa: apagada com a posição enquanto espera, acesa
 * com os minutos que faltam quando chamam.
 */
final class Show extends Component
{
    private const int TABLE_SIZE = 160;

    #[Locked]
    public int $entryId;

    public string $problem = '';

    public function mount(string $token, AttemptLimiter $attemptLimiter): void
    {
        $this->entryId = WaitlistEntry::findByToken($token)->id ?? $attemptLimiter->refuseLink();
    }

    public function leave(WaitlistService $waitlistService): void
    {
        $this->reset('problem');

        try {
            $waitlistService->leave($this->entryId);
        } catch (BookingException $exception) {
            $this->problem = $exception->getMessage();
        }
    }

    public function render(WaitlistService $waitlistService, WaitQuoteService $waitQuoteService): View
    {
        $venue = Venue::query()->firstOrFail();
        $entry = WaitlistEntry::query()->findOrFail($this->entryId);
        $isWaiting = $entry->status === WaitlistStatus::Waiting;
        $callMinutes = $entry->callMinutesLeft();
        $range = $isWaiting ? $waitQuoteService->ranges()[$entry->id] ?? null : null;

        return view('livewire.waitlist.show', [
            'venueName' => $venue->name,
            'venuePhone' => $venue->phone,
            'phoneLink' => $venue->phoneLink(),
            'address' => $entry->address(),
            'isWaiting' => $isWaiting,
            'isCalled' => ! is_null($callMinutes),
            'isActive' => $isWaiting || ! is_null($callMinutes),
            'position' => $waitlistService->position($entry),
            'range' => is_null($range) ? null : "{$range['low']} a {$range['high']} min",
            'isInitial' => $range['is_initial'] ?? false,
            'callMinutes' => $callMinutes,
            'callEnds' => is_null($callMinutes) ? null : $venue->clock()->instantLabel((int) $entry->call_expires_at),
            'chairs' => FloorPlan::chairs('round', self::TABLE_SIZE, self::TABLE_SIZE, $entry->party_size),
            'tableSize' => self::TABLE_SIZE,
            'guestName' => $entry->guest_name,
            'party' => Reservation::partyLabel($entry->party_size),
            'joinedAt' => $venue->clock()->instantLabel($entry->joined_at),
            'updatedAt' => $venue->clock()->instantLabel(now()->getTimestamp()),
            'canJoinAgain' => in_array($entry->status, [WaitlistStatus::Left, WaitlistStatus::Removed, WaitlistStatus::NoShow], true),
            'title' => match ($entry->status) {
                WaitlistStatus::Waiting => 'Sua posição na fila',
                WaitlistStatus::Called => $callMinutes === 0 ? 'O tempo da chamada acabou' : 'Sua mesa está pronta',
                WaitlistStatus::Seated => 'Seu grupo já está na mesa',
                WaitlistStatus::Left => 'Você saiu da fila',
                WaitlistStatus::Removed => 'Seu grupo não está mais na fila',
                WaitlistStatus::NoShow => 'A chamada venceu',
            },
            'message' => match ($entry->status) {
                WaitlistStatus::Waiting => null,
                WaitlistStatus::Called => $callMinutes === 0 ? 'Fale agora com a recepção: a mesa pode ir para outro grupo.' : 'Vá até a recepção. A mesa fica guardada até o fim da contagem.',
                WaitlistStatus::Seated => 'Esta página não muda mais. Bom apetite.',
                WaitlistStatus::Left => 'Seu lugar passou para quem vinha depois.',
                WaitlistStatus::Removed => 'A recepção tirou o grupo da fila. Se foi engano, fale com ela na porta.',
                WaitlistStatus::NoShow => 'Ninguém do grupo chegou à recepção a tempo, e a mesa voltou para o salão. Se ainda estiver por perto, entre na fila de novo.',
            },
        ]);
    }
}
