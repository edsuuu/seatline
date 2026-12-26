<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Domain\ReservationStatus;
use App\Models\Reservation;
use App\Models\ServicePeriod;
use App\Models\Venue;
use App\Services\Venue\VenueService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class Settings extends Component
{
    use ReportsOutcome;

    /** Número aceito em cada ajuste, do menor ao maior. */
    private const array LIMITS = [
        'min_notice_minutes' => [0, 10080],
        'horizon_days' => [1, 365],
        'max_party_online' => [1, 20],
        'cancel_until_minutes' => [0, 10080],
        'max_active_per_contact' => [1, 20],
        'reservation_tolerance_minutes' => [0, 120],
        'call_tolerance_minutes' => [1, 60],
        'stay_minutes_small' => [15, 480],
        'stay_minutes_medium' => [15, 480],
        'stay_minutes_large' => [15, 480],
        'stay_minutes_xlarge' => [15, 480],
        'retention_days' => [1, 3650],
    ];

    /** @var array<string, mixed> */
    public array $values = [];

    /** @var list<int> */
    #[Locked]
    public array $periodIds = [];

    public string $periodName = '';

    public string $opensAt = '';

    public string $closesAt = '';

    public int|string $lastSeatingMinutes = 60;

    /** @var array<array-key, int|string> */
    public array $weekdays = [];

    public function mount(): void
    {
        $venue = Venue::query()->first();
        if (! is_null($venue)) {
            $this->values = $venue->only(['name', 'phone', 'offer_interval_minutes', 'auto_no_show', ...array_keys(self::LIMITS)]);
        }
    }

    public function boot(): void
    {
        Gate::authorize('manage-venue');
    }

    public function save(VenueService $venueService): void
    {
        $this->values['name'] = mb_trim((string) ($this->values['name'] ?? ''));
        $this->values['phone'] = mb_trim((string) ($this->values['phone'] ?? ''));

        $rules = [
            'values.name' => ['required', 'string', 'max:120'],
            'values.phone' => ['nullable', 'string', 'regex:/^[0-9 ()+\-]{8,30}$/'],
            'values.offer_interval_minutes' => ['required', 'integer', 'in:15,30'],
            'values.auto_no_show' => ['required', 'boolean'],
        ];
        $messages = ['values.name.*' => 'Diga o nome da casa.', 'values.phone.*' => 'Confira o telefone.', 'values.offer_interval_minutes.*' => 'Escolha 15 ou 30 minutos.'];
        foreach (self::LIMITS as $name => [$minimum, $maximum]) {
            $rules["values.{$name}"] = ['required', 'integer', "between:{$minimum},{$maximum}"];
            $messages["values.{$name}.*"] = "Use um número de {$minimum} a {$maximum}.";
        }

        $values = $this->validate($rules, $messages)['values'];
        $values['phone'] = $values['phone'] === '' ? null : $values['phone'];
        $this->perform(fn () => $venueService->update($values), 'Ajustes salvos.');
    }

    public function edit(int $periodId): void
    {
        $period = ServicePeriod::query()->find($periodId);
        $this->clearPeriod();
        if (is_null($period)) {
            return;
        }

        $group = $this->sameHours($period);
        $this->periodIds = array_values($group);
        $this->weekdays = array_keys($group);
        $this->periodName = $period->name;
        $this->opensAt = $this->timeOf($period->opens_at);
        $this->closesAt = $this->timeOf($period->closes_at);
        $this->lastSeatingMinutes = $period->last_seating_minutes;
    }

    public function clearPeriod(): void
    {
        $this->reset('periodIds', 'periodName', 'opensAt', 'closesAt', 'lastSeatingMinutes', 'weekdays', 'notice', 'problem');
        $this->resetValidation();
    }

    public function savePeriod(VenueService $venueService): void
    {
        $this->periodName = mb_trim($this->periodName);
        $quarter = 'regex:/^([01]\d|2[0-3]):(00|15|30|45)$/';
        $this->validate(
            [
                'periodName' => ['required', 'string', 'max:40'],
                'opensAt' => ['required', $quarter],
                'closesAt' => ['required', $quarter],
                'lastSeatingMinutes' => ['required', 'integer', 'between:0,720'],
                'weekdays' => ['required', 'array', 'max:7'],
                'weekdays.*' => ['integer', 'between:0,6', 'distinct'],
            ],
            [
                'periodName.*' => 'Dê um nome ao turno, como Jantar.',
                'opensAt.*' => 'Use hora cheia, 15, 30 ou 45.',
                'closesAt.*' => 'Use hora cheia, 15, 30 ou 45.',
                'lastSeatingMinutes.*' => 'Use um número de 0 a 720.',
                'weekdays.*' => 'Escolha pelo menos um dia.',
            ],
        );

        $isSaved = $this->perform(fn () => $venueService->savePeriod(
            $this->periodIds,
            $this->periodName,
            $this->minutesOf($this->opensAt),
            $this->minutesOf($this->closesAt),
            (int) $this->lastSeatingMinutes,
            array_values(array_map(intval(...), $this->weekdays)),
        ), 'Turno salvo.');
        if ($isSaved) {
            $this->reset('periodIds', 'periodName', 'opensAt', 'closesAt', 'lastSeatingMinutes', 'weekdays');
        }
    }

    public function removePeriod(int $periodId, VenueService $venueService): void
    {
        $period = ServicePeriod::query()->find($periodId);
        $this->clearPeriod();
        if (! is_null($period)) {
            $this->perform(fn () => $venueService->removePeriod(array_values($this->sameHours($period))), 'Turno retirado. As reservas marcadas nele continuam valendo.');
        }
    }

    /**
     * O mesmo turno nos vários dias da semana: [dia da semana => id].
     *
     * @return array<int, int>
     */
    private function sameHours(ServicePeriod $period): array
    {
        $ids = [];
        foreach (ServicePeriod::query()->where($period->only(['name', 'opens_at', 'closes_at', 'last_seating_minutes']))->orderBy('weekday')->get() as $same) {
            $ids[$same->weekday] = $same->id;
        }

        return $ids;
    }

    private function timeOf(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function minutesOf(string $time): int
    {
        return (int) mb_substr($time, 0, 2) * 60 + (int) mb_substr($time, 3, 2);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function periodViews(Venue $venue): array
    {
        $booked = Reservation::query()
            ->where('status', ReservationStatus::Booked)
            ->where('business_date', '>=', $venue->businessDate(now()->getTimestamp()))
            ->whereNotNull('service_period_id')
            ->pluck('service_period_id')
            ->countBy();

        $groups = [];
        foreach (ServicePeriod::query()->orderBy('opens_at')->orderBy('weekday')->get() as $period) {
            $key = implode('|', $period->only(['name', 'opens_at', 'closes_at', 'last_seating_minutes']));
            $groups[$key] ??= [
                'id' => $period->id,
                'name' => $period->name,
                'hours' => "{$this->timeOf($period->opens_at)} às {$this->timeOf($period->closes_at)}",
                'lastSeating' => $period->last_seating_minutes,
                'days' => [],
                'booked' => 0,
            ];
            $groups[$key]['days'][] = ServicePeriod::WEEKDAYS[$period->weekday];
            $groups[$key]['booked'] += $booked[$period->id] ?? 0;
        }

        $views = [];
        foreach ($groups as $group) {
            $views[] = [
                ...$group,
                'days' => count($group['days']) === 7 ? 'Todos os dias' : ucfirst(implode(', ', $group['days'])),
                'removeQuestion' => $group['booked'] === 0
                    ? "Retirar o turno {$group['name']}?"
                    : "Retirar o turno {$group['name']}? Ele tem reservas marcadas ({$group['booked']}), que continuam valendo até você resolver cada uma.",
            ];
        }

        return $views;
    }

    public function render(): View
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            return view('livewire.staff.settings', ['isInstalled' => false]);
        }

        return view('livewire.staff.settings', [
            'isInstalled' => true,
            'timezone' => $venue->timezone,
            'periods' => $this->periodViews($venue),
            'weekdayNames' => ServicePeriod::WEEKDAYS,
        ]);
    }
}
