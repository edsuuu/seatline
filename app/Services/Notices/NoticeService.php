<?php

declare(strict_types=1);

namespace App\Services\Notices;

use App\Domain\NoticeKind;
use App\Domain\ReservationStatus;
use App\Domain\WaitlistStatus;
use App\Mail\ReservationCancelled;
use App\Mail\ReservationConfirmed;
use App\Mail\WaitlistCalled;
use App\Mail\WaitlistJoined;
use App\Models\Notice;
use App\Models\Reservation;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use LogicException;
use Throwable;

final class NoticeService
{
    /** Minutos até a próxima tentativa, depois da primeira, da segunda, da terceira e da quarta falha. */
    private const array RETRY_MINUTES = [1, 5, 15, 60];

    /**
     * Chame dentro da transação que muda o estado: o aviso nasce com ela e só é entregue depois do commit.
     */
    public function recordForReservation(NoticeKind $kind, Reservation $reservation): void
    {
        $this->record($kind, $reservation->guest_email, ['reservation_id' => $reservation->id]);
    }

    public function recordForWaitlist(NoticeKind $kind, WaitlistEntry $entry): void
    {
        $this->record($kind, $entry->guest_email, ['waitlist_entry_id' => $entry->id]);
    }

    public function deliverPending(): int
    {
        $sent = 0;
        $due = Notice::query()->where('status', 'pending')->where('next_attempt_at', '<=', now()->getTimestamp())->orderBy('id')->pluck('id');
        foreach ($due as $noticeId) {
            if ($this->deliver($noticeId)) {
                $sent++;
            }
        }

        return $sent;
    }

    /**
     * Pega o aviso antes de enviar: o UPDATE só afeta a linha para um processo, e só ele envia. Se o processo cair
     * entre o envio e a marca de enviado, a próxima tentativa manda de novo.
     */
    public function deliver(int $noticeId): bool
    {
        $now = now()->getTimestamp();
        $notice = Notice::query()->with(['reservation', 'waitlistEntry'])->find($noticeId);
        if (is_null($notice) || $notice->status !== 'pending' || $notice->next_attempt_at > $now) {
            return false;
        }

        $attempt = $notice->attempts + 1;
        $isLast = $attempt > count(self::RETRY_MINUTES);
        $claimed = Notice::query()
            ->whereKey($noticeId)
            ->where('status', 'pending')
            ->where('attempts', $notice->attempts)
            ->where('next_attempt_at', '<=', $now)
            ->update(['attempts' => $attempt, 'next_attempt_at' => $now + 60 * self::RETRY_MINUTES[min($attempt, count(self::RETRY_MINUTES)) - 1]]);
        if ($claimed === 0) {
            return false;
        }

        $recipient = (string) ($notice->reservation->guest_email ?? $notice->waitlistEntry->guest_email ?? '');
        if ($recipient === '' || ! $this->isStillTrue($notice)) {
            Notice::query()->whereKey($noticeId)->update(['status' => 'failed', 'last_error' => 'Outdated']);

            return false;
        }

        try {
            Mail::to($recipient)->send($this->mailable($notice));
        } catch (Throwable $exception) {
            // Sem a mensagem: a do servidor de e-mail costuma repetir o endereço do cliente.
            Log::channel('seatline')->warning('[WARN] notice delivery failed', [
                'notice_id' => $noticeId,
                'attempt' => $attempt,
                'exception' => $exception::class,
            ]);
            Notice::query()->whereKey($noticeId)->where('attempts', $attempt)
                ->update(['status' => $isLast ? 'failed' : 'pending', 'last_error' => $exception::class]);

            return false;
        }

        Notice::query()->whereKey($noticeId)->update(['status' => 'sent', 'sent_at' => $now, 'last_error' => null]);

        return true;
    }

    /**
     * Reenvio à mão, pelo mesmo caminho e com as cinco tentativas de novo.
     */
    public function resend(int $noticeId): bool
    {
        $isReset = Notice::query()
            ->whereKey($noticeId)
            ->whereIn('status', ['failed', 'sent'])
            ->update(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => now()->getTimestamp(), 'last_error' => null, 'sent_at' => null]);

        return $isReset === 1 && $this->deliver($noticeId);
    }

    /**
     * Texto montado na hora, para a entrega e para a tela de Avisos.
     */
    public function mailable(Notice $notice): Mailable
    {
        $venue = Venue::query()->firstOrFail();

        $reservation = $notice->reservation;
        $entry = $notice->waitlistEntry;

        return match (true) {
            $notice->kind === NoticeKind::ReservationConfirmed && ! is_null($reservation) => new ReservationConfirmed($reservation, $venue),
            $notice->kind === NoticeKind::ReservationCancelled && ! is_null($reservation) => new ReservationCancelled($reservation, $venue),
            $notice->kind === NoticeKind::WaitlistJoined && ! is_null($entry) => new WaitlistJoined($entry, $venue),
            $notice->kind === NoticeKind::WaitlistCalled && ! is_null($entry) => new WaitlistCalled($entry, $venue),
            default => throw new LogicException("Notice {$notice->id} has no owner."),
        };
    }

    /**
     * @param  array<string, int>  $owner
     */
    private function record(NoticeKind $kind, ?string $email, array $owner): void
    {
        $notice = Notice::query()->create([
            ...$owner,
            'kind' => $kind,
            'status' => is_null($email) ? 'link_only' : 'pending',
            'next_attempt_at' => now()->getTimestamp(),
        ]);

        if (! is_null($email)) {
            DB::afterCommit(fn (): bool => $this->deliver($notice->id));
        }
    }

    /**
     * Um aviso que atrasou não pode sair dizendo o que já mudou, como "sua mesa está pronta" de chamada vencida.
     */
    private function isStillTrue(Notice $notice): bool
    {
        return match ($notice->kind) {
            NoticeKind::ReservationConfirmed => $notice->reservation?->status === ReservationStatus::Booked,
            NoticeKind::ReservationCancelled => $notice->reservation?->status === ReservationStatus::Cancelled,
            NoticeKind::WaitlistJoined => $notice->waitlistEntry?->status === WaitlistStatus::Waiting,
            NoticeKind::WaitlistCalled => $notice->waitlistEntry?->status === WaitlistStatus::Called,
        };
    }
}
