<?php

declare(strict_types=1);

namespace App\Livewire\Waitlist;

use App\Exceptions\BookingException;
use App\Models\DiningTable;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Access\AttemptLimiter;
use App\Services\Waitlist\JoinData;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Entrada na fila pelo QR da porta. O campo website é isca: fica escondido, e só robô preenche.
 */
final class Join extends Component
{
    private const int LARGEST_PARTY = 12;

    private const int REPEAT_SECONDS = 3600;

    public int|string $partySize = 2;

    public string $guestName = '';

    public string $guestEmail = '';

    public string $website = '';

    #[Locked]
    public string $submissionKey = '';

    public function mount(): void
    {
        $this->submissionKey = (string) Str::uuid();
    }

    public function join(WaitlistService $waitlistService, AttemptLimiter $attemptLimiter): void
    {
        $this->guestName = mb_trim($this->guestName);
        $this->guestEmail = mb_strtolower(mb_trim($this->guestEmail));
        if ($this->website !== '') {
            $this->addError('partySize', BookingException::failed()->getMessage());

            return;
        }

        $this->validate(
            [
                'partySize' => ['required', 'integer', 'min:1', 'max:'.self::LARGEST_PARTY],
                'guestName' => ['required', 'string', 'max:120'],
                'guestEmail' => ['nullable', 'email', 'max:255'],
            ],
            ['partySize.*' => 'Diga quantas pessoas vieram.', 'guestName.*' => 'Diga seu nome, para a recepção chamar.', 'guestEmail.*' => 'Confira o e-mail.'],
        );

        // Toque duplo ou reenvio do navegador: o segundo segue o primeiro, em vez de entrar na fila de novo.
        $key = "waitlist-join:{$this->submissionKey}";
        if (! Cache::add($key, 0, self::REPEAT_SECONDS)) {
            $this->follow(WaitlistEntry::query()->whereKey(Cache::get($key))->first());

            return;
        }

        try {
            $attemptLimiter->hit('waitlist-join');
            $entry = $waitlistService->join(new JoinData($this->guestName, (int) $this->partySize, $this->guestEmail === '' ? null : $this->guestEmail));
        } catch (BookingException $exception) {
            Cache::forget($key);
            $this->addError('partySize', $exception->getMessage());

            return;
        }

        Cache::put($key, $entry->id, self::REPEAT_SECONDS);
        $this->follow($entry);
    }

    // Sem entrada, o primeiro envio ainda está gravando: é ele que leva à página.
    private function follow(?WaitlistEntry $entry): void
    {
        if (! is_null($entry)) {
            $this->redirectRoute('waitlist.show', ['token' => $entry->token_encrypted]);
        }
    }

    public function render(): View
    {
        $venue = Venue::query()->first();
        $largestParty = min(self::LARGEST_PARTY, max([0, ...array_column(DiningTable::units(), 'max_seats')]));

        return view('livewire.waitlist.join', [
            'venueName' => $venue->name ?? 'Fila de espera',
            'isOpen' => ! is_null($venue) && $largestParty > 0,
            'largestParty' => $largestParty,
        ]);
    }
}
