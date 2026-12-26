<?php

declare(strict_types=1);

namespace App\Console;

use App\Models\Venue;
use App\Services\Booking\ReservationService;
use App\Services\Notices\NoticeService;
use App\Services\Waitlist\WaitlistService;
use Illuminate\Console\Command;

final class TickCommand extends Command
{
    protected $signature = 'seatline:tick';

    protected $description = 'Relógio do sistema: vence chamadas, marca faltas, estende permanências e entrega avisos';

    // Cada passo é uma série de transações curtas com UPDATE condicional: repetir ou rodar em dois processos não faz
    // nada duas vezes.
    public function handle(WaitlistService $waitlistService, ReservationService $reservationService, NoticeService $noticeService): int
    {
        $expired = $waitlistService->expireCalls();
        $noShows = $reservationService->markNoShows();
        $extended = $reservationService->extendStays();
        $sent = $noticeService->deliverPending();
        Venue::query()->update(['last_tick_at' => now()->getTimestamp()]);

        $this->info("Chamadas vencidas: {$expired}. Faltas: {$noShows}. Permanências estendidas: {$extended}. Avisos enviados: {$sent}.");

        return self::SUCCESS;
    }
}
