<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\SeatingPlan;
use App\Domain\SlotClock;
use Database\Factories\VenueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $phone
 * @property string $timezone
 * @property int $offer_interval_minutes
 * @property int $min_notice_minutes
 * @property int $horizon_days
 * @property int $max_party_online
 * @property int $cancel_until_minutes
 * @property int $reservation_tolerance_minutes
 * @property int $call_tolerance_minutes
 * @property bool $auto_no_show
 * @property int $max_active_per_contact
 * @property int $retention_days
 * @property int|null $last_tick_at
 * @property list<array{label: string, x: int, y: int, width: int, height: int}>|null $fixtures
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

    public function businessDate(int $timestamp): string
    {
        return $this->clock()->businessDate($timestamp, ServicePeriod::forDomain());
    }

    public function staySlots(int $partySize): int
    {
        return SlotClock::slotsFor($this->stayMinutes()[SeatingPlan::band($partySize)]);
    }

    /**
     * Permanência configurada por faixa de tamanho, na ordem de SeatingPlan::band().
     *
     * @return array{int, int, int, int}
     */
    public function stayMinutes(): array
    {
        return [$this->stay_minutes_small, $this->stay_minutes_medium, $this->stay_minutes_large, $this->stay_minutes_xlarge];
    }

    public function phoneLink(): string
    {
        return 'tel:'.preg_replace('/[^0-9+]/', '', (string) $this->phone);
    }

    /**
     * Dia do calendário e hora de um quarto, por extenso: "sexta-feira, 13 de novembro, 20:00".
     */
    public function whenLabel(int $slot): string
    {
        $clock = $this->clock();

        return Carbon::parse($clock->localDate($slot * SlotClock::SLOT_SECONDS))->isoFormat('dddd, D [de] MMMM').', '.$clock->timeLabel($slot);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['fixtures' => 'array', 'auto_no_show' => 'boolean'];
    }
}
