<?php

declare(strict_types=1);

use App\Domain\ReservationStatus;
use App\Domain\WaitlistStatus;
use App\Exceptions\BookingException;
use App\Mail\WaitlistCalled;
use App\Mail\WaitlistJoined;
use App\Models\DiningTable;
use App\Models\Reservation;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Access\AttemptLimiter;
use App\Services\Booking\ReservationService;
use App\Services\Waitlist\JoinData;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

function waitlist(): WaitlistService
{
    return app(WaitlistService::class);
}

function joinQueue(int $partySize = 2, ?string $email = null): WaitlistEntry
{
    return waitlist()->join(new JoinData('Bento Prado', $partySize, $email))->refresh();
}

it('joins with a secret link, a range and a notice', function (): void {
    Mail::fake();
    $this->openVenue();

    $entry = joinQueue(email: 'bento@example.test');
    $token = (string) $entry->token_encrypted;

    expect(mb_strlen($token))->toBe(43)
        ->and(WaitlistEntry::findByToken($token)?->id)->toBe($entry->id)
        ->and($entry->status)->toBe(WaitlistStatus::Waiting)
        ->and($entry->business_date)->toBe(TestCase::FRIDAY)
        ->and($entry->only(['quoted_low_minutes', 'quoted_high_minutes', 'quote_is_initial']))->toBe(['quoted_low_minutes' => 0, 'quoted_high_minutes' => 10, 'quote_is_initial' => true]);
    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        expect(json_encode(DB::table($table)->get(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE))->not->toContain($token);
    }
    Mail::assertSent(WaitlistJoined::class, function (WaitlistJoined $mail) use ($token): bool {
        $mail->assertSeeInText("/fila/{$token}");
        $mail->assertSeeInText('de 0 a 10 min');

        return true;
    });
});

it('refuses a group that no table of the house takes', function (): void {
    $this->openVenue();

    expect(fn () => joinQueue(7))->toThrow(BookingException::class, '7 pessoas')
        ->and(fn () => joinQueue(0))->toThrow(BookingException::class)
        ->and(WaitlistEntry::query()->count())->toBe(0);
});

it('calls to a table, holds it for the group and seats it', function (): void {
    Mail::fake();
    [$first] = $this->openVenue();
    $entry = joinQueue(email: 'bento@example.test');

    waitlist()->call($entry->id, [$first]);
    $entry->refresh();
    $support = Reservation::query()->findOrFail($entry->reservation_id);
    expect($entry->status)->toBe(WaitlistStatus::Called)
        ->and($entry->call_expires_at)->toBe(now()->getTimestamp() + 600)
        ->and($support->source)->toBe('waitlist')
        ->and($support->status)->toBe(ReservationStatus::Booked)
        ->and(current($this->heldSlots($support->id)))->toHaveCount(6)
        ->and(DiningTable::query()->firstOrFail()->seated_reservation_id)->toBeNull();
    Mail::assertSent(WaitlistCalled::class, 1);

    $this->travel(4)->minutes();
    waitlist()->seat($entry->id);
    expect($entry->refresh()->status)->toBe(WaitlistStatus::Seated)
        ->and($support->refresh()->status)->toBe(ReservationStatus::Seated)
        ->and(DiningTable::query()->firstOrFail()->seated_reservation_id)->toBe($support->id);

    app(ReservationService::class)->release($support->id);
    expect($support->refresh()->status)->toBe(ReservationStatus::Completed);
});

it('gives the table back in every other way out of a call', function (Closure $exit, WaitlistStatus $expected): void {
    [$first] = $this->openVenue();
    $entry = joinQueue();
    waitlist()->call($entry->id, [$first]);
    $supportId = $entry->refresh()->reservation_id;

    $exit->call($this, $entry->id);

    expect($entry->refresh()->status)->toBe($expected)
        ->and(Reservation::query()->findOrFail($supportId)->status)->toBe(ReservationStatus::Cancelled)
        ->and(DB::table('table_slots')->count())->toBe(0)
        ->and(app(ReservationService::class)->walkIn(2, [$first])->status)->toBe(ReservationStatus::Seated);
})->with([
    'left by the link' => [fn (int $entryId) => waitlist()->leave($entryId), WaitlistStatus::Left],
    'removed by the reception' => [fn (int $entryId) => waitlist()->remove($entryId), WaitlistStatus::Removed],
    'call undone' => [fn (int $entryId) => waitlist()->undoCall($entryId), WaitlistStatus::Waiting],
    'tolerance over' => [function (): void {
        $this->travel(10)->minutes();
        $this->artisan('seatline:tick')->assertSuccessful()->run();
    }, WaitlistStatus::NoShow],
]);

it('calls again after an undone call', function (): void {
    [$first] = $this->openVenue();
    $entry = joinQueue();
    waitlist()->call($entry->id, [$first]);
    waitlist()->undoCall($entry->id);
    expect($entry->refresh()->only(['called_at', 'call_expires_at', 'reservation_id']))->each->toBeNull();

    waitlist()->call($entry->id, [$first]);

    expect($entry->refresh()->status)->toBe(WaitlistStatus::Called);
});

it('keeps the called table until the tolerance of the call, not of the reservation', function (): void {
    [$first] = $this->openVenue();
    Venue::query()->update(['call_tolerance_minutes' => 20, 'reservation_tolerance_minutes' => 15]);
    $entry = joinQueue();
    waitlist()->call($entry->id, [$first]);

    $this->travel(19)->minutes();
    $this->artisan('seatline:tick')->assertSuccessful()->run();
    expect($entry->refresh()->status)->toBe(WaitlistStatus::Called)
        ->and(Reservation::query()->sole()->status)->toBe(ReservationStatus::Booked);

    $this->travel(1)->minutes();
    $this->artisan('seatline:tick')->assertSuccessful()->run();
    $this->artisan('seatline:tick')->expectsOutputToContain('Chamadas vencidas: 0')->run();
    expect($entry->refresh()->status)->toBe(WaitlistStatus::NoShow)
        ->and($entry->closed_at)->toBe(now()->getTimestamp())
        ->and(DB::table('table_slots')->count())->toBe(0);
});

it('does not let the reservation actions touch a called group', function (): void {
    [$first, $second] = $this->openVenue(2);
    $entry = joinQueue();
    waitlist()->call($entry->id, [$first]);
    $supportId = (int) $entry->refresh()->reservation_id;
    $service = app(ReservationService::class);

    foreach ([
        fn () => $service->seat($supportId),
        fn () => $service->cancel($supportId),
        fn () => $service->noShow($supportId),
        fn () => $service->move($supportId, [$second]),
        fn () => $service->resize($supportId, 3),
    ] as $operation) {
        expect($operation)->toThrow(BookingException::class, 'chamado da fila');
    }
});

it('refuses to call to a table that is occupied, reserved or too small', function (): void {
    [$first, $second, $third] = $this->openVenue(3);
    $service = app(ReservationService::class);
    $this->at('18:00');
    $service->walkIn(2, [$first]);
    $this->reserve('20:30', 2, [$second]);
    DiningTable::query()->whereKey($third)->update(['max_seats' => 1]);
    $this->at('19:45');
    $entry = joinQueue();

    expect(fn () => waitlist()->call($entry->id, [$first]))->toThrow(BookingException::class, 'Mesa 1 ainda ocupada')
        ->and(fn () => waitlist()->call($entry->id, [$second]))->toThrow(BookingException::class, 'reserva às 20:30')
        ->and(fn () => waitlist()->call($entry->id, [$third]))->toThrow(BookingException::class, 'recebe até 1')
        ->and($entry->refresh()->status)->toBe(WaitlistStatus::Waiting)
        ->and(Reservation::query()->where('source', 'waitlist')->count())->toBe(0);
});

it('seats straight from the queue without a call', function (): void {
    [$first] = $this->openVenue();
    $entry = joinQueue();

    waitlist()->seat($entry->id, [$first]);

    $reservation = Reservation::query()->sole();
    expect($entry->refresh()->status)->toBe(WaitlistStatus::Seated)
        ->and($entry->reservation_id)->toBe($reservation->id)
        ->and($reservation->status)->toBe(ReservationStatus::Seated)
        ->and($reservation->source)->toBe('waitlist')
        ->and(fn () => waitlist()->leave($entry->id))->toThrow(BookingException::class, 'já não está');
});

it('never moves anyone back in the queue', function (): void {
    [$first] = $this->openVenue();
    // Todos no mesmo segundo: o relógio do teste está parado.
    [$ana, $bento, $caio, $duda] = [joinQueue(), joinQueue(), joinQueue(), joinQueue()];
    $positions = fn (): array => array_map(fn (WaitlistEntry $entry): ?int => waitlist()->position($entry->refresh()), [$ana, $bento, $caio, $duda]);
    expect($positions())->toBe([1, 2, 3, 4]);

    waitlist()->call($bento->id, [$first]);
    expect($positions())->toBe([1, 2, 3, 4]);
    waitlist()->undoCall($bento->id);
    expect($positions())->toBe([1, 2, 3, 4]);
    waitlist()->leave($ana->id);
    expect($positions())->toBe([null, 1, 2, 3]);

    waitlist()->call($bento->id, [$first]);
    $this->travel(10)->minutes();
    waitlist()->expireCalls();
    expect($positions())->toBe([null, null, 1, 2]);
});

it('lets forty groups join from the same address in an hour, but not one phone join again and again', function (): void {
    $this->openVenue(2);
    $limiter = app(AttemptLimiter::class);
    $fromSession = function (string $id) use ($limiter): void {
        $request = Request::create('/fila', server: ['REMOTE_ADDR' => '203.0.113.7']);
        $request->setLaravelSession(new Store('test', new ArraySessionHandler(60), str_pad($id, 40, 'a')));
        $this->app->instance('request', $request);
        $limiter->hit('waitlist-join');
    };

    foreach (range(1, 40) as $number) {
        $fromSession("phone{$number}");
        $entry = joinQueue();
        foreach (range(1, 5) as $_) {
            expect(WaitlistEntry::findByToken((string) $entry->token_encrypted)?->id)->toBe($entry->id);
        }
    }
    expect(WaitlistEntry::query()->count())->toBe(40);

    $fromSession('phone1');
    $fromSession('phone1');
    expect(fn () => $fromSession('phone1'))->toThrow(BookingException::class, 'Muitas tentativas');

    config(['seatline.limits.join_per_hour_address' => 42]);
    expect(fn () => $fromSession('phone99'))->toThrow(BookingException::class, 'Muitas tentativas');
});
