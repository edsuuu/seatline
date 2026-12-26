<?php

declare(strict_types=1);

use App\Domain\NoticeKind;
use App\Domain\ReservationStatus;
use App\Mail\ReservationCancelled;
use App\Mail\ReservationConfirmed;
use App\Models\Notice;
use App\Services\Booking\ReservationService;
use App\Services\Notices\NoticeService;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/** Servidor de e-mail que recusa tudo e repete o endereço no erro, como os de verdade. */
function breakMail(): void
{
    app(MailManager::class)->extend('broken', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('refused: lia@example.test');
        }

        public function __toString(): string
        {
            return 'broken';
        }
    });
    config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'broken']]);
}

it('sends the confirmation after the reservation is saved, with the link', function (): void {
    Mail::fake();
    $this->openVenue();

    $reservation = $this->reserve('20:00', source: 'public', email: 'lia@example.test');

    $notice = Notice::query()->sole();
    expect($notice->status)->toBe('sent')->and($notice->attempts)->toBe(1)->and($notice->sent_at)->toBe(now()->getTimestamp());
    Mail::assertSent(ReservationConfirmed::class, function (ReservationConfirmed $mail) use ($reservation): bool {
        $mail->assertHasSubject('Reserva confirmada: Casa Lamparim, sexta-feira, 13 de novembro, 20:00');
        $mail->assertSeeInText(route('booking.show', ['token' => $reservation->token_encrypted]));
        $mail->assertSeeInText('2 pessoas');

        return $mail->hasTo('lia@example.test');
    });
});

it('keeps no address, text or link in the notice', function (): void {
    expect(Schema::getColumnListing('notices'))->toEqualCanonicalizing([
        'id', 'kind', 'status', 'attempts', 'next_attempt_at', 'last_error', 'reservation_id', 'waitlist_entry_id', 'sent_at',
    ]);
});

it('marks as link only when there is no e-mail', function (): void {
    Mail::fake();
    $this->openVenue();

    $this->reserve('20:00', phone: '(00) 00000-0001');

    expect(Notice::query()->sole()->status)->toBe('link_only');
    Mail::assertNothingSent();
});

it('tells the guest about the cancellation', function (): void {
    Mail::fake();
    $this->openVenue();
    app(ReservationService::class)->cancel($this->reserve('20:00', email: 'lia@example.test')->id);

    Mail::assertSent(ReservationCancelled::class, 1);
});

it('keeps the reservation when the mail fails and retries after 1, 5, 15 and 60 minutes', function (): void {
    breakMail();
    $log = $this->captureLog();
    $this->openVenue();
    DB::table('venues')->update(['auto_no_show' => false]);

    $reservation = $this->reserve('23:30', source: 'public', email: 'lia@example.test');
    $service = app(NoticeService::class);
    $notice = Notice::query()->sole();
    expect($reservation->refresh()->status)->toBe(ReservationStatus::Booked)
        ->and($notice->status)->toBe('pending')
        ->and($notice->last_error)->toBe(TransportException::class);

    foreach ([1, 5, 15, 60] as $index => $minutes) {
        $this->travel($minutes * 60 - 1)->seconds();
        $service->deliverPending();
        expect($notice->refresh()->attempts)->toBe($index + 1);

        $this->travel(1)->seconds();
        $service->deliverPending();
        expect($notice->refresh()->attempts)->toBe($index + 2);
    }

    expect($notice->status)->toBe('failed');
    $this->travel(1)->days();
    $service->deliverPending();
    expect($notice->refresh()->attempts)->toBe(5)
        ->and($log->getRecords())->toHaveCount(5)
        ->and(json_encode($log->getRecords(), JSON_THROW_ON_ERROR))->not->toContain('lia@example.test');
});

it('sends again by hand through the same path', function (): void {
    breakMail();
    $this->openVenue();
    $this->reserve('20:00', email: 'lia@example.test');
    $notice = Notice::query()->sole();
    $notice->update(['status' => 'failed', 'attempts' => 5]);

    config(['mail.default' => 'array']);

    expect(app(NoticeService::class)->resend($notice->id))->toBeTrue()
        ->and($notice->refresh()->status)->toBe('sent')
        ->and($notice->attempts)->toBe(1)
        ->and($notice->last_error)->toBeNull();
});

it('drops a late notice that is no longer true', function (): void {
    breakMail();
    $this->openVenue();
    $reservation = $this->reserve('20:00', email: 'lia@example.test');
    app(ReservationService::class)->cancel($reservation->id);
    Mail::fake();
    $this->travel(2)->minutes();

    app(NoticeService::class)->deliverPending();

    Mail::assertNotSent(ReservationConfirmed::class);
    Mail::assertSent(ReservationCancelled::class, 1);
    expect(Notice::query()->where('kind', NoticeKind::ReservationConfirmed)->sole()->last_error)->toBe('Outdated');
});
