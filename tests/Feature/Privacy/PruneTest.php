<?php

declare(strict_types=1);

use App\Models\Notice;
use App\Models\Reservation;
use App\Models\WaitlistEntry;
use App\Services\Booking\ReservationService;
use App\Services\Waitlist\JoinData;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

function everyRow(): string
{
    $dump = '';
    foreach (Schema::getTableListing(schemaQualified: false) as $table) {
        $dump .= json_encode(DB::table($table)->get(), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    return $dump;
}

it('erases who the guests were and keeps how long they stayed', function (): void {
    $this->openVenue(2);
    $log = $this->captureLog();
    $personal = ['Lia Ferro', 'lia.ferro@example.test', '(00) 00000-7171', 'Bento Prado', 'bento.prado@example.test', '(00) 00000-8282'];
    $service = app(ReservationService::class);
    $reservation = $this->reserve('18:00', email: $personal[1], phone: $personal[2]);
    $reservation->update(['notes' => 'Aniversário da Lia Ferro']);
    $this->at('18:00');
    $service->seat($reservation->id);
    $entry = app(WaitlistService::class)->join(new JoinData($personal[3], 2, $personal[4], $personal[5]));
    $this->at('19:10');
    $service->release($reservation->id);
    app(WaitlistService::class)->seat($entry->id, [(int) DB::table('dining_tables')->max('id')]);
    Notice::query()->update(['last_error' => 'RuntimeException']);
    $tokens = [$reservation->token_encrypted, $entry->token_encrypted];
    expect(everyRow())->toContain(...$personal)->not->toContain(...$tokens);

    $this->travel(90)->days();
    $this->artisan('seatline:prune')->assertSuccessful();
    expect($reservation->refresh()->guest_name)->toBe('Lia Ferro');

    $this->travel(1)->days();
    $this->artisan('seatline:prune')->expectsOutputToContain('anonimizadas: 2')->assertSuccessful();

    $dump = everyRow();
    foreach ([...$personal, 'RuntimeException'] as $value) {
        expect($dump)->not->toContain($value);
    }
    $kept = Reservation::query()->findOrFail($reservation->id);
    expect($kept->only(['contact_hash', 'token_hash', 'token_encrypted', 'idempotency_key', 'notes']))->each->toBeNull()
        ->and((int) $kept->left_at - (int) $kept->seated_at)->toBe(70 * 60)
        ->and($kept->party_size)->toBe(2)
        ->and(WaitlistEntry::query()->sole()->token_hash)->toBeNull()
        ->and(DB::table('table_slots')->count())->toBe(0);
    $this->artisan('seatline:prune')->expectsOutputToContain('anonimizadas: 0');

    $logged = json_encode($log->getRecords(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    foreach ($personal as $value) {
        expect($logged)->not->toContain($value);
    }
});
