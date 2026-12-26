<?php

declare(strict_types=1);

use App\Models\Reservation;
use App\Models\WaitlistEntry;
use App\Services\Booking\ReservationService;
use App\Services\Waitlist\JoinData;
use App\Services\Waitlist\WaitlistService;
use App\Services\Waitlist\WaitQuoteService;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

function quotes(): WaitQuoteService
{
    return app(WaitQuoteService::class);
}

it('stops being a first estimate at the thirtieth measured stay of that size', function (): void {
    $this->openVenue();
    $yesterday = $this->localTime('2026-11-12 20:00')->getTimestamp();
    $stay = Reservation::factory()->stayed('2026-11-12', $yesterday, 70);

    $stay->count(29)->create();
    expect(quotes()->quote(2)['is_initial'])->toBeTrue();
    // Não medem nada: mesa esquecida aberta, outro tamanho e permanência velha demais.
    $stay->state(['left_at' => $yesterday + 15 * 3600])->create();
    $stay->state(['party_size' => 5])->create();
    $stay->state(['business_date' => '2026-08-01'])->create();
    expect(quotes()->quote(2)['is_initial'])->toBeTrue();

    $stay->create();
    expect(quotes()->quote(2)['is_initial'])->toBeFalse();
});

it('shows on the page the same range that was kept at the door', function (): void {
    [$first] = $this->openVenue();
    app(ReservationService::class)->walkIn(2, [$first]);
    $this->at('17:30');
    $waitlist = app(WaitlistService::class);

    foreach ([2, 4, 2] as $partySize) {
        $entry = $waitlist->join(new JoinData('Bento', $partySize));
        $range = quotes()->ranges()[$entry->id];
        expect([$entry->quoted_low_minutes, $entry->quoted_high_minutes])->toBe([$range['low'], $range['high']])
            ->and($range['high'])->toBeGreaterThan(0);
    }

    $before = quotes()->ranges();
    $this->travel(20)->seconds();
    expect(quotes()->ranges())->toBe($before);

    $waitlist->leave(WaitlistEntry::query()->orderBy('id')->firstOrFail()->id);
    expect(quotes()->ranges())->toHaveCount(2);
});

it('reads the range from the cache while the room does not change', function (): void {
    $this->openVenue();
    $entry = app(WaitlistService::class)->join(new JoinData('Bento', 2));
    quotes()->ranges();
    $cached = Cache::get('wait-ranges');
    $cached['ranges'][$entry->id]['low'] = 999;
    Cache::put('wait-ranges', $cached, 60);

    expect(quotes()->ranges()[$entry->id]['low'])->toBe(999);
    $this->travel(1)->minutes();
    expect(quotes()->ranges()[$entry->id]['low'])->toBe(0);
});

it('does not count on a table that is called, reserved soon or still occupied', function (): void {
    [$first] = $this->openVenue();
    $waitlist = app(WaitlistService::class);
    $this->reserve('18:00');
    $this->at('17:20');
    expect(quotes()->quote(2)['low'])->toBeGreaterThan(60);

    app(ReservationService::class)->cancel(Reservation::query()->sole()->id);
    expect(quotes()->quote(2)['low'])->toBe(0);

    $called = $waitlist->join(new JoinData('Bento', 2));
    $waitlist->call($called->id, [$first]);
    expect(quotes()->quote(2)['low'])->toBeGreaterThan(30);
});

it('measures how many waits fell inside the range that was shown', function (): void {
    $entry = fn (array $values) => WaitlistEntry::factory()->create($values + [
        'business_date' => TestCase::FRIDAY, 'status' => 'seated', 'joined_at' => 1_000_000, 'quoted_low_minutes' => 10, 'quoted_high_minutes' => 30,
    ]);
    $entry(['called_at' => 1_000_000 + 20 * 60, 'seated_at' => 1_000_000 + 45 * 60]);
    $entry(['seated_at' => 1_000_000 + 30 * 60]);
    $entry(['called_at' => 1_000_000 + 31 * 60, 'status' => 'no_show']);
    $entry(['status' => 'left']);
    $entry(['business_date' => '2026-10-01', 'seated_at' => 1_000_000 + 600]);

    expect(quotes()->accuracy('2026-10-15', TestCase::FRIDAY))->toBe(['cases' => 3, 'hits' => 2]);
});

it('keeps the promise of the range in simulated nights', function (): void {
    $this->artisan('seatline:wait-benchmark', ['--nights' => 12])->assertSuccessful();
});
