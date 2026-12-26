<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\WaitlistStatus;
use Database\Factories\WaitlistEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $token_hash
 * @property string|null $token_encrypted
 * @property string $source
 * @property string|null $guest_name
 * @property string|null $guest_email
 * @property string|null $guest_phone
 * @property int $party_size
 * @property string $business_date
 * @property WaitlistStatus $status
 * @property int $joined_at
 * @property int|null $called_at
 * @property int|null $call_expires_at
 * @property int|null $seated_at
 * @property int|null $closed_at
 * @property int|null $reservation_id
 * @property int|null $quoted_low_minutes
 * @property int|null $quoted_high_minutes
 * @property bool $quote_is_initial
 */
final class WaitlistEntry extends Model
{
    /** @use HasFactory<WaitlistEntryFactory> */
    use HasFactory, HasLinkToken;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'token_encrypted'];

    public function address(): string
    {
        return route('waitlist.show', ['token' => $this->token_encrypted]);
    }

    public function waitedMinutes(): int
    {
        return intdiv(max(0, now()->getTimestamp() - $this->joined_at), 60);
    }

    /**
     * Minutos até a chamada vencer, para cima; zero quando já venceu. Nulo para quem não foi chamado.
     */
    public function callMinutesLeft(): ?int
    {
        return $this->status === WaitlistStatus::Called ? max(0, (int) ceil(((int) $this->call_expires_at - now()->getTimestamp()) / 60)) : null;
    }

    /**
     * Quem espera naquele dia de serviço e quem está chamado. A chamada vale até a tolerância acabar, mesmo que o turno
     * feche antes.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function inLine(Builder $query, string $businessDate): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('status', WaitlistStatus::Called)
            ->orWhere(fn (Builder $query) => $query->where('status', WaitlistStatus::Waiting)->where('business_date', $businessDate)));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => WaitlistStatus::class, 'token_encrypted' => 'encrypted', 'quote_is_initial' => 'boolean'];
    }
}
