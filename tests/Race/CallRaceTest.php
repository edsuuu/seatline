<?php

declare(strict_types=1);

use App\Domain\WaitlistStatus;
use App\Models\Reservation;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Waitlist\JoinData;
use App\Services\Waitlist\WaitlistService;
use Tests\TestCase;

/**
 * @param  list<mixed>  $arguments
 * @return array<string, mixed>
 */
function onWaitlist(string $method, array $arguments): array
{
    return ['scenario' => 'invoke', 'service' => WaitlistService::class, 'method' => $method, 'arguments' => $arguments];
}

function waitingGroup(): WaitlistEntry
{
    return app(WaitlistService::class)->join(new JoinData('Bento', 2));
}

/**
 * @param  list<array<string, mixed>>  $results
 * @return list<string>
 */
function sortedOutcomes(array $results): array
{
    $outcomes = array_map(fn (array $result): string => $result['outcome'].(str_contains($result['message'] ?? '', 'Não foi possível salvar') ? ' failed' : ''), $results);
    sort($outcomes);

    return $outcomes;
}

it('gives the table to one of two simultaneous calls', function (): void {
    [$first] = $this->openVenue();
    [$ana, $bento] = [waitingGroup(), waitingGroup()];

    $results = $this->race('invoke', [onWaitlist('call', [$ana->id, [$first]]), onWaitlist('call', [$bento->id, [$first]])]);

    expect(sortedOutcomes($results))->toBe(['done', 'refused'])
        ->and(array_values(array_filter(array_column($results, 'message'))))->toBe(['A mesa acabou de ser ocupada. Escolha outra.'])
        ->and(WaitlistEntry::query()->where('status', WaitlistStatus::Called)->count())->toBe(1)
        ->and(WaitlistEntry::query()->where('status', WaitlistStatus::Waiting)->count())->toBe(1);
    $this->assertNoLooseSlots();
});

it('calls a group once when two hosts call it to different tables', function (): void {
    [$first, $second] = $this->openVenue(2);
    $entry = waitingGroup();

    $results = $this->race('invoke', [onWaitlist('call', [$entry->id, [$first]]), onWaitlist('call', [$entry->id, [$second]])]);

    expect(sortedOutcomes($results))->toBe(['done', 'refused'])->and(Reservation::query()->count())->toBe(1);
    $this->assertNoLooseSlots();
});

it('calls or books the same quarter, never both', function (): void {
    [$first] = $this->openVenue();
    $this->at('19:30');
    Venue::query()->update(['min_notice_minutes' => 0]);
    $entry = waitingGroup();

    $results = $this->race('invoke', [
        onWaitlist('call', [$entry->id, [$first]]),
        ['scenario' => 'book', 'date' => TestCase::FRIDAY, 'slot' => $this->slot('2026-11-13 20:00'), 'partySize' => 2],
    ]);

    expect(sortedOutcomes($results))->toHaveCount(2)->toContain('refused')->not->toContain('refused failed', 'crashed')
        ->and(Reservation::query()->count())->toBe(1);
    $this->assertNoLooseSlots();
});

it('ends a call one way when seating, leaving and expiring come together', function (): void {
    [$first] = $this->openVenue();
    $entry = waitingGroup();
    app(WaitlistService::class)->call($entry->id, [$first]);
    $this->travel(10)->minutes();

    $results = $this->race('invoke', [onWaitlist('seat', [$entry->id]), onWaitlist('leave', [$entry->id]), onWaitlist('expireCalls', []), onWaitlist('undoCall', [$entry->id])]);

    expect(sortedOutcomes($results))->not->toContain('refused failed', 'crashed');
    $isSeated = $entry->refresh()->status === WaitlistStatus::Seated;
    expect(Reservation::query()->where('status', 'seated')->count())->toBe($isSeated ? 1 : 0)
        ->and(Reservation::query()->where('status', 'booked')->count())->toBe(0);
    $this->assertNoLooseSlots();
});
