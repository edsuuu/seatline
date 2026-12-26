<?php

declare(strict_types=1);

use App\Models\DiningTable;
use App\Models\Notice;
use App\Models\Venue;
use App\Services\Booking\BookingData;
use App\Services\Booking\ReservationService;
use App\Services\Shift\ShiftBoardService;
use App\Services\Waitlist\JoinData;
use App\Services\Waitlist\WaitlistService;

/** @return array<string, mixed> */
function board(?int $slot = null): array
{
    return app(ShiftBoardService::class)->board($slot) ?? [];
}

/** @return list<string> */
function tableStates(?int $slot = null): array
{
    return array_column(board($slot)['tables'], 'state');
}

it('tells the state of each table now', function (): void {
    $tableIds = $this->openVenue(7);
    $service = app(ReservationService::class);
    $over = $this->reserve('18:00', 2, [$tableIds[0]]);
    $this->at('18:00');
    $service->seat($over->id);
    $this->reserve('19:30', 2, [$tableIds[1]]);
    $seated = $this->reserve('19:00', 2, [$tableIds[2]]);
    $this->reserve('22:00', 2, [$tableIds[3]]);
    DiningTable::query()->whereKey($tableIds[5])->update(['is_active' => false]);
    $this->at('19:35');
    $service->seat($seated->id);
    $entry = app(WaitlistService::class)->join(new JoinData('Bento', 2));
    app(WaitlistService::class)->call($entry->id, [$tableIds[4]]);

    expect(tableStates())->toBe(['overdue', 'late', 'seated', 'reserved', 'called', 'out_of_use', 'free']);

    $groups = array_column(board()['reservations'], 'group', 'id');
    expect(array_count_values($groups))->toEqual(['seated' => 2, 'late' => 1, 'arriving' => 1, 'called' => 1])
        ->and(array_column(board()['reservations'], 'call_expires_at', 'group')['called'])->toBe(now()->getTimestamp() + 600);
});

it('shows any other quarter of the night, past midnight included', function (): void {
    $this->openVenue();
    $this->reserve('23:30', 5);

    expect(tableStates($this->slot('2026-11-13 23:00')))->toBe(['reserved'])
        ->and(tableStates($this->slot('2026-11-14 00:30')))->toBe(['seated'])
        ->and(tableStates($this->slot('2026-11-14 01:30')))->toBe(['free']);

    $this->travelTo($this->localTime('2026-11-14 00:40'));
    expect(board()['business_date'])->toBe('2026-11-13')->and(tableStates())->toBe(['late']);
});

it('keeps the last group on the floor after closing, when the service day turns', function (): void {
    [$first] = $this->openVenue(2);
    $last = $this->reserve('23:30', 5, [$first]);
    $this->at('23:35');
    app(ReservationService::class)->seat($last->id);

    $this->travelTo($this->localTime('2026-11-14 01:05'));
    expect(board()['business_date'])->toBe('2026-11-14')
        ->and(tableStates())->toBe(['seated', 'free'])
        ->and(app(ShiftBoardService::class)->reservations('2026-11-14'))->toBe([]);

    $this->travelTo($this->localTime('2026-11-14 01:40'));
    expect(tableStates())->toBe(['overdue', 'free']);
});

it('warns about a table forgotten since the night before', function (): void {
    [$first, $second] = $this->openVenue(2);
    $forgotten = $this->reserve('23:30', 5, [$first]);
    $next = app(ReservationService::class)->book(new BookingData(
        businessDate: '2026-11-14',
        startSlot: $this->slot('2026-11-14 20:00'),
        partySize: 2,
        guestName: 'Bento Prado',
        source: 'staff',
        tableIds: [$first],
    ));
    $this->at('23:35');
    app(ReservationService::class)->seat($forgotten->id);

    $this->travelTo($this->localTime('2026-11-14 20:01'));
    expect(tableStates())->toBe(['overdue', 'free'])->and(board()['conflicts'])->toBe([[
        'seated_reservation_id' => $forgotten->id,
        'reservation_id' => $next->id,
        'free_units' => [['table_ids' => [$second], 'label' => '2']],
    ]]);

    app(ReservationService::class)->release($forgotten->id);
    app(ReservationService::class)->seat($next->id);
    expect(tableStates())->toBe(['seated', 'free'])->and(board()['conflicts'])->toBe([]);
});

it('warns before the next reservation arrives and says where it can go', function (): void {
    [$first, $second, $third] = $this->openVenue(3);
    $service = app(ReservationService::class);
    $group = $this->reserve('18:00', 2, [$first]);
    $next = $this->reserve('20:00', 2, [$first]);
    $this->reserve('20:30', 2, [$second]);
    $this->at('18:00');
    $service->seat($group->id);

    $this->at('19:20');
    expect(board()['conflicts'])->toBe([]);

    $this->at('19:30');
    $this->artisan('seatline:tick');
    expect(board()['conflicts'])->toBe([[
        'seated_reservation_id' => $group->id,
        'reservation_id' => $next->id,
        'free_units' => [['table_ids' => [$third], 'label' => '3']],
    ]]);

    $service->move($next->id, [$third]);
    expect(board()['conflicts'])->toBe([]);
});

it('counts the past absences of the same contact', function (): void {
    $this->openVenue(2);
    $missed = $this->reserve('18:00', email: 'lia@example.test');
    $this->at('18:30');
    app(ReservationService::class)->noShow($missed->id);
    $next = $this->reserve('20:00', email: 'LIA@example.test');
    $other = $this->reserve('20:00', email: 'bento@example.test');

    $absences = array_column(board()['reservations'], 'past_no_shows', 'id');
    expect($absences[$next->id])->toBe(1)->and($absences[$other->id])->toBe(0);
});

it('says when the system clock stopped', function (): void {
    $this->openVenue();
    expect(board()['is_clock_stopped'])->toBeTrue();

    $this->artisan('seatline:tick');
    $this->travel(180)->seconds();
    expect(board()['is_clock_stopped'])->toBeFalse();
    $this->travel(1)->seconds();
    expect(board()['is_clock_stopped'])->toBeTrue()
        ->and(board()['last_tick_at'])->toBe(Venue::query()->firstOrFail()->last_tick_at);
});

it('reports absences, waits and notices of the night and of the last days', function (): void {
    [$first] = $this->openVenue(2);
    $missed = $this->reserve('18:00');
    $this->reserve('20:00', email: 'lia@example.test');
    $this->at('18:30');
    app(ReservationService::class)->noShow($missed->id);
    $waitlist = app(WaitlistService::class);
    $gone = $waitlist->join(new JoinData('Bento', 2));
    $waitlist->call($gone->id, [$first]);
    $this->at('18:40');
    $waitlist->expireCalls();

    $report = app(ShiftBoardService::class)->report() ?? [];
    expect($report['tonight'])->toBe(['reservations' => 2, 'no_shows' => 1, 'calls' => 1, 'call_no_shows' => 1, 'quoted_waits' => 1, 'quoted_waits_inside' => 1])
        ->and($report['last_days'])->toBe($report['tonight'])
        ->and($report['notices'])->toHaveCount(Notice::query()->count())
        ->and($report['notices_by_status'])->toEqual(['link_only' => 3, 'sent' => 1]);

    $this->travel(40)->days();
    expect((app(ShiftBoardService::class)->report() ?? [])['last_days']['reservations'])->toBe(0);
});
