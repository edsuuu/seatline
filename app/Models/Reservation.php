<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\ReservationStatus;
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
 */
final class Reservation extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'token_encrypted', 'idempotency_key', 'contact_hash'];

    public static function findByToken(string $token): ?self
    {
        return self::query()->where('token_hash', hash('sha256', $token))->first();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => ReservationStatus::class, 'token_encrypted' => 'encrypted'];
    }
}
