<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\SlotClock;
use Database\Factories\VenueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $name
 * @property string|null $phone
 * @property string $timezone
 * @property int $offer_interval_minutes
 * @property int $min_notice_minutes
 * @property int $horizon_days
 * @property int $max_party_online
 * @property int $stay_minutes_small
 * @property int $stay_minutes_medium
 * @property int $stay_minutes_large
 * @property int $stay_minutes_xlarge
 */
final class Venue extends Model
{
    /** @use HasFactory<VenueFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $guarded = ['id'];

    public function clock(): SlotClock
    {
        return new SlotClock($this->timezone);
    }

    public function staySlots(int $partySize): int
    {
        return SlotClock::slotsFor(match (true) {
            $partySize <= 2 => $this->stay_minutes_small,
            $partySize <= 4 => $this->stay_minutes_medium,
            $partySize <= 6 => $this->stay_minutes_large,
            default => $this->stay_minutes_xlarge,
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['fixtures' => 'array', 'auto_no_show' => 'boolean'];
    }
}
