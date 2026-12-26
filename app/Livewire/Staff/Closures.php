<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Models\Closure;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Booking\ClosureService;
use App\Services\Booking\ReservationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

/**
 * Datas e turnos em que a casa não abre. Bloquear não cancela nada: as reservas do período aparecem para resolver.
 */
final class Closures extends Component
{
    use ReportsOutcome;

    public string $startsOn = '';

    public string $endsOn = '';

    public string $periodId = '';

    public string $reason = '';

    public ?int $openId = null;

    public function mount(): void
    {
        $venue = Venue::query()->first();
        if (! is_null($venue)) {
            $this->startsOn = $venue->businessDate(now()->getTimestamp());
            $this->endsOn = $this->startsOn;
        }
    }

    public function boot(): void
    {
        Gate::authorize('manage-venue');
    }

    public function updatedStartsOn(): void
    {
        if ($this->endsOn < $this->startsOn) {
            $this->endsOn = $this->startsOn;
        }
    }

    public function save(ClosureService $closureService): void
    {
        $this->reason = mb_trim($this->reason);
        $this->validate(
            [
                'startsOn' => ['required', 'date_format:Y-m-d'],
                'endsOn' => ['required', 'date_format:Y-m-d', 'after_or_equal:startsOn'],
                'periodId' => ['nullable', 'integer', 'exists:service_periods,id'],
                'reason' => ['nullable', 'string', 'max:120'],
            ],
            [
                'startsOn.*' => 'Escolha o primeiro dia.',
                'endsOn.after_or_equal' => 'O fim do bloqueio não pode ser antes do começo.',
                'endsOn.*' => 'Escolha o último dia.',
                'periodId.*' => 'Escolha um turno da lista.',
                'reason.*' => 'O motivo vai até 120 letras.',
            ],
        );

        $this->perform(function () use ($closureService): void {
            $closure = $closureService->create(
                $this->startsOn,
                $this->endsOn,
                $this->periodId === '' ? null : (int) $this->periodId,
                $this->reason === '' ? null : $this->reason,
                (int) Auth::id(),
            );
            $this->openId = $closure->id;
            $this->reset('periodId', 'reason');
        }, 'Período bloqueado. Ele já saiu da reserva pelo link.');
    }

    public function toggle(int $closureId): void
    {
        $this->reset('notice', 'problem');
        $this->openId = $this->openId === $closureId ? null : $closureId;
    }

    public function remove(int $closureId, ClosureService $closureService): void
    {
        $this->perform(fn () => $closureService->remove($closureId), 'Bloqueio retirado. O período voltou para a reserva pelo link.');
    }

    public function cancel(int $reservationId, ReservationService $reservationService): void
    {
        $this->perform(fn () => $reservationService->cancel($reservationId), 'Reserva cancelada.');
    }

    /**
     * Turnos que abrem em algum dia do intervalo escolhido.
     *
     * @return array<int, string>
     */
    private function periodOptions(Venue $venue): array
    {
        $isValid = Validator::make(
            ['startsOn' => $this->startsOn, 'endsOn' => $this->endsOn],
            ['startsOn' => ['required', 'date_format:Y-m-d'], 'endsOn' => ['required', 'date_format:Y-m-d', 'after_or_equal:startsOn']],
        )->passes();
        $weekdays = [];
        for ($day = 0; $isValid && $day < 7; $day++) {
            $date = $venue->clock()->dateAfter($this->startsOn, $day);
            if ($date <= $this->endsOn) {
                $weekdays[] = (int) Carbon::parse($date)->format('w');
            }
        }

        $options = [];
        foreach (ServicePeriod::query()->whereIn('weekday', $weekdays)->orderBy('weekday')->orderBy('opens_at')->get() as $period) {
            $options[$period->id] = $period->fullName();
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    private function closureView(Closure $closure, Venue $venue, ClosureService $closureService): array
    {
        $affected = [];
        foreach ($closureService->affected($closure) as $reservation) {
            $affected[] = [
                'id' => $reservation->id,
                'name' => $reservation->guest_name ?? 'Grupo sem nome',
                'party' => Reservation::partyLabel($reservation->party_size),
                'when' => $venue->whenLabel($reservation->start_slot),
                'contact' => implode(', ', array_filter([$reservation->guest_phone, $reservation->guest_email])),
                'date' => $reservation->business_date,
            ];
        }

        $starts = Carbon::parse($closure->starts_on)->isoFormat('dddd, D [de] MMMM');
        $ends = Carbon::parse($closure->ends_on)->isoFormat('dddd, D [de] MMMM');

        return [
            'id' => $closure->id,
            'dates' => $closure->starts_on === $closure->ends_on ? $starts : "{$starts}, a {$ends}",
            'period' => is_null($closure->service_period_id) ? 'O dia todo' : ServicePeriod::query()->find($closure->service_period_id)?->fullName(),
            'reason' => $closure->reason,
            'isOpen' => $this->openId === $closure->id,
            'affected' => $affected,
            'affectedLabel' => match (count($affected)) {
                0 => 'Nenhuma reserva marcada no período.',
                1 => '1 reserva marcada no período.',
                default => count($affected).' reservas marcadas no período.',
            },
        ];
    }

    public function render(ClosureService $closureService): View
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            return view('livewire.staff.closures', ['isInstalled' => false]);
        }

        $today = $venue->businessDate(now()->getTimestamp());
        $periodOptions = $this->periodOptions($venue);
        if (! isset($periodOptions[(int) $this->periodId])) {
            $this->periodId = '';
        }

        $closures = [];
        foreach (Closure::query()->where('ends_on', '>=', $today)->orderBy('starts_on')->orderBy('id')->get() as $closure) {
            $closures[] = $this->closureView($closure, $venue, $closureService);
        }

        return view('livewire.staff.closures', [
            'isInstalled' => true,
            'today' => $today,
            'periodOptions' => $periodOptions,
            'closures' => $closures,
        ]);
    }
}
