<?php

declare(strict_types=1);

namespace App\Console;

use App\Domain\SlotClock;
use App\Models\Notice;
use App\Models\Reservation;
use App\Models\Venue;
use App\Models\WaitlistEntry;
use App\Services\Booking\TableHoldService;
use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class PruneCommand extends Command
{
    private const int SLOTS_KEPT = 2 * 96;

    private const array RESERVATION_COLUMNS = ['guest_name', 'guest_email', 'guest_phone', 'notes', 'contact_hash', 'token_hash', 'token_encrypted', 'idempotency_key'];

    private const array ENTRY_COLUMNS = ['guest_name', 'guest_email', 'guest_phone', 'token_hash', 'token_encrypted'];

    protected $signature = 'seatline:prune';

    protected $description = 'Apaga os dados pessoais mais antigos que o prazo da casa e os quartos de dias passados';

    // Tamanho do grupo, horários e durações ficam: são eles que alimentam a estimativa de espera.
    public function handle(TableHoldService $tableHoldService): int
    {
        $venue = Venue::query()->first();
        if (is_null($venue)) {
            $this->info('A casa ainda não foi criada. Nada a limpar.');

            return self::SUCCESS;
        }

        $now = now()->getTimestamp();
        $limit = $venue->clock()->dateAfter($venue->businessDate($now), -$venue->retention_days);

        [$reservations, $entries] = DB::transaction(function () use ($limit): array {
            Notice::query()
                ->whereNotNull('last_error')
                ->where(fn ($query) => $query
                    ->whereHas('reservation', fn ($owner) => $owner->where('business_date', '<', $limit))
                    ->orWhereHas('waitlistEntry', fn ($owner) => $owner->where('business_date', '<', $limit)))
                ->update(['last_error' => null]);

            return [
                $this->erase(Reservation::query()->toBase(), self::RESERVATION_COLUMNS, $limit),
                $this->erase(WaitlistEntry::query()->toBase(), self::ENTRY_COLUMNS, $limit),
            ];
        }, 3);

        $slots = $tableHoldService->forgetBefore(SlotClock::slotAt($now) - self::SLOTS_KEPT);
        // Contadores vencidos dos limites, que trazem endereço de rede na chave.
        DB::table('cache')->where('expiration', '<=', $now)->delete();

        $this->info("Reservas anonimizadas: {$reservations}. Entradas da fila: {$entries}. Quartos apagados: {$slots}.");

        return self::SUCCESS;
    }

    /**
     * @param  list<string>  $columns
     */
    private function erase(Builder $query, array $columns, string $limit): int
    {
        return $query
            ->where('business_date', '<', $limit)
            ->where(function (Builder $query) use ($columns): void {
                foreach ($columns as $column) {
                    $query->orWhereNotNull($column);
                }
            })
            ->update(array_fill_keys($columns, null));
    }
}
