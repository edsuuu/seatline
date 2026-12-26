<?php

declare(strict_types=1);

use App\Domain\ReservationStatus;
use App\Models\DiningTable;
use App\Models\Notice;
use App\Models\Reservation;
use App\Models\Venue;
use App\Services\Booking\ReservationService;
use App\Services\Notices\NoticeService;
use Illuminate\Support\Facades\DB;
use Tests\Race\RaceTestCase;
use Tests\TestCase;

/**
 * @param  list<mixed>  $arguments
 * @return array<string, mixed>
 */
function invoke(string $method, array $arguments, string $service = ReservationService::class): array
{
    return ['scenario' => 'invoke', 'service' => $service, 'method' => $method, 'arguments' => $arguments];
}

/**
 * @param  list<array<string, mixed>>  $results
 * @return array<string, int>
 */
function tally(array $results): array
{
    expect(array_filter($results, fn (array $result): bool => $result['outcome'] === 'crashed'))->toBe([])
        ->and(array_filter($results, fn (array $result): bool => str_contains($result['message'] ?? '', 'Não foi possível salvar')))->toBe([]);

    return array_count_values(array_column($results, 'outcome'));
}

it('never shares a table between two combinations', function (): void {
    [$first, $second, $third] = $this->openVenue(3);
    $this->combine([$first, $second], 4, 12);
    $this->combine([$second, $third], 4, 12);
    $slot = $this->slot('2026-11-13 20:00');

    $payloads = [];
    foreach (range(0, RaceTestCase::PROCESSES - 1) as $index) {
        $payloads[] = ['date' => TestCase::FRIDAY, 'slot' => $slot, 'partySize' => 4, 'source' => 'staff', 'tableIds' => [[$first, $second], [$second, $third], [$second]][$index % 3]];
    }
    $results = $this->race('book', $payloads);

    // As três opções passam pela mesa 2: só uma cabe.
    expect(tally($results))->toEqual(['booked' => 1, 'refused' => 39])
        ->and(Reservation::query()->count())->toBe(1);
    $this->assertNoLooseSlots();
});

it('moves or books the same table, never both', function (): void {
    [$first, $second] = $this->openVenue(2);
    $moving = $this->reserve('20:00', 2, [$first]);
    $booking = ['scenario' => 'book', 'date' => TestCase::FRIDAY, 'slot' => $this->slot('2026-11-13 20:00'), 'partySize' => 2, 'source' => 'staff', 'tableIds' => [$second]];

    $results = $this->race('book', [invoke('move', [$moving->id, [$second]]), $booking, $booking, $booking]);

    tally($results);
    $winners = array_filter($results, fn (array $result): bool => $result['outcome'] !== 'refused');
    expect($winners)->toHaveCount(1)
        ->and(DB::table('table_slots')->where('table_id', $second)->distinct()->count('reservation_id'))->toBe(1);
    $this->assertNoLooseSlots();
});

it('leaves no quarter behind when a reservation ends while it is moved', function (string $method): void {
    [$first, $second] = $this->openVenue(2);
    foreach (range(1, 4) as $round) {
        $this->at('17:00');
        $reservation = $this->reserve('20:00', 2, [$first]);
        $this->at('20:20');

        $results = $this->race('invoke', [
            invoke('move', [$reservation->id, [$second]]), invoke($method, [$reservation->id]),
            invoke('move', [$reservation->id, [$first]]), invoke($method, [$reservation->id]),
        ]);

        tally($results);
        expect($reservation->refresh()->status)->toBeIn([ReservationStatus::Cancelled, ReservationStatus::NoShow])
            ->and($this->heldSlots($reservation->id))->toBe([]);
        $this->assertNoLooseSlots();
    }
})->with(['cancel', 'noShow']);

it('leaves no quarter behind when a group is released while its stay is extended', function (): void {
    [$first] = $this->openVenue();
    $group = $this->reserve('18:00', 2, [$first]);
    $this->at('18:00');
    app(ReservationService::class)->seat($group->id);
    $this->at('19:30');

    $results = $this->race('invoke', [
        invoke('extendStays', []), invoke('release', [$group->id]), invoke('extendStays', []), invoke('extendStays', []),
    ]);

    expect(tally($results))->toBe(['done' => 4])
        ->and($group->refresh()->status)->toBe(ReservationStatus::Completed);
    $this->assertNoLooseSlots();
});

it('ends a crossed swap swapped, whoever asks first', function (): void {
    $tableIds = $this->openVenue(5);
    $four = $this->reserve('20:00', 2, [$tableIds[3]]);
    $five = $this->reserve('20:00', 2, [$tableIds[4]]);

    $results = $this->race('invoke', [
        invoke('rearrange', [[$four->id => [$tableIds[4]], $five->id => [$tableIds[3]]]]),
        invoke('rearrange', [[$five->id => [$tableIds[3]], $four->id => [$tableIds[4]]]]),
    ]);

    expect(tally($results))->toBe(['done' => 2])
        ->and($four->refresh()->table_label)->toBe('5')
        ->and($five->refresh()->table_label)->toBe('4')
        ->and(array_keys($this->heldSlots($four->id)))->toBe([$tableIds[4]]);
    $this->assertNoLooseSlots();
});

it('survives moves that cross without knowing of each other', function (): void {
    [$first, $second] = $this->openVenue(2);
    $lia = $this->reserve('20:00', 2, [$first]);
    $bento = $this->reserve('20:00', 2, [$second]);

    tally($this->race('invoke', [invoke('move', [$lia->id, [$second]]), invoke('move', [$bento->id, [$first]])]));

    $this->assertNoLooseSlots();
    expect(Reservation::query()->where('status', 'booked')->count())->toBe(2);
});

it('seats one of two groups without reservation, or the guest who booked by the link', function (): void {
    [$first] = $this->openVenue();
    $this->at('19:00');
    Venue::query()->update(['min_notice_minutes' => 0]);
    $walkIn = invoke('walkIn', [2, [$first]]);

    $results = $this->race('invoke', [$walkIn, $walkIn, ['scenario' => 'book', 'date' => TestCase::FRIDAY, 'slot' => $this->slot('2026-11-13 19:30'), 'partySize' => 2]]);

    tally($results);
    expect(array_filter($results, fn (array $result): bool => $result['outcome'] !== 'refused'))->toHaveCount(1);
    $this->assertNoLooseSlots();
});

it('lets a single one of two requests reach the limit of the contact', function (): void {
    $this->openVenue(6);
    $this->reserve('20:00', source: 'public', email: 'lia@example.test');

    $results = $this->race('book', array_fill(0, 2, ['date' => TestCase::FRIDAY, 'slot' => $this->slot('2026-11-13 22:00'), 'partySize' => 2, 'guestEmail' => 'lia@example.test']));

    expect(tally($results))->toEqual(['booked' => 1, 'refused' => 1])
        ->and(Reservation::query()->count())->toBe(2);
    $this->assertNoLooseSlots();
});

it('ticks in two processes as if it were one', function (): void {
    [$first, $second] = $this->openVenue(2);
    $group = $this->reserve('18:00', 2, [$first]);
    $missing = $this->reserve('19:00', 2, [$second]);
    $this->at('18:00');
    app(ReservationService::class)->seat($group->id);
    $this->at('19:30');

    expect(tally($this->race('tick', [[], []])))->toBe(['done' => 2])
        ->and($missing->refresh()->status)->toBe(ReservationStatus::NoShow)
        // Uma mudança só: a segunda passada não achou a reserva no estado esperado.
        ->and($missing->revision)->toBe(1)
        ->and(current($this->heldSlots($group->id)))->toHaveCount(7)
        ->and(DiningTable::query()->findOrFail($first)->seated_reservation_id)->toBe($group->id);
    $this->assertNoLooseSlots();
});

it('sends a notice once with many processes trying', function (): void {
    $this->openVenue();
    $this->reserve('20:00', email: 'lia@example.test');
    $notice = Notice::query()->sole();
    $notice->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now()->getTimestamp(), 'sent_at' => null]);

    $results = $this->race('invoke', array_fill(0, 8, invoke('deliver', [$notice->id], NoticeService::class)));

    expect(tally($results))->toBe(['done' => 8])
        ->and($this->sentMails())->toBe(1)
        ->and($notice->refresh()->status)->toBe('sent')
        ->and($notice->attempts)->toBe(1);
});
