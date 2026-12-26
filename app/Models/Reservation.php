<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ReservationStatus;
use Database\Factories\ReservationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string|null $token_hash
 * @property string|null $token_encrypted
 * @property string|null $idempotency_key
 * @property string $source
 * @property string|null $guest_name
 * @property string|null $guest_email
 * @property string|null $guest_phone
 * @property string|null $contact_hash
 * @property int $party_size
 * @property int $start_slot
 * @property int $slot_count
 * @property string $business_date
 * @property int|null $service_period_id
 * @property ReservationStatus $status
 * @property int $revision
 * @property string $table_label
 * @property int|null $seated_at
 * @property int|null $left_at
 * @property int|null $cancelled_at
 * @property int|null $no_show_at
 * @property string|null $notes
 */
final class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory, HasLinkToken;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'token_encrypted', 'idempotency_key', 'contact_hash'];

    /**
     * Identifica o contato sem guardá-lo de novo. Leva a chave da aplicação porque hash simples de telefone se
     * descobre testando todos os números.
     */
    public static function contactHash(?string $email, ?string $phone): ?string
    {
        $normalized = mb_strtolower(mb_trim((string) $email));
        $contact = $normalized !== '' ? $normalized : (string) preg_replace('/\D/', '', (string) $phone);

        return $contact === '' ? null : hash_hmac('sha256', $contact, (string) config('app.key'));
    }

    public static function partyLabel(int $partySize): string
    {
        return $partySize === 1 ? '1 pessoa' : "{$partySize} pessoas";
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => ReservationStatus::class, 'token_encrypted' => 'encrypted'];
    }
}
