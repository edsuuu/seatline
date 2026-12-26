<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DiningTableFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $label
 * @property int $min_seats
 * @property int $max_seats
 * @property string $shape
 * @property int $x
 * @property int $y
 * @property int $width
 * @property int $height
 * @property int $rotation
 * @property bool $is_active
 * @property int|null $seated_reservation_id
 * @property-read Reservation|null $seatedReservation
 */
final class DiningTable extends Model
{
    /** @use HasFactory<DiningTableFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function seatedReservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class, 'seated_reservation_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
