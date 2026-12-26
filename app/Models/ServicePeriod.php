<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @phpstan-import-type Period from \App\Domain\SlotClock
 *
 * @property int $id
 * @property string $name
 * @property int $weekday
 * @property int $opens_at
 * @property int $closes_at
 * @property int $last_seating_minutes
 */
final class ServicePeriod extends Model
{
    /** Na ordem do PHP: 0 é domingo. */
    public const array WEEKDAYS = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];

    public $timestamps = false;

    protected $guarded = ['id'];

    public function fullName(): string
    {
        return "{$this->name} de ".self::WEEKDAYS[$this->weekday];
    }

    /**
     * @return list<Period>
     */
    public static function forDomain(): array
    {
        $periods = [];
        foreach (self::query()->orderBy('opens_at')->orderBy('id')->get() as $period) {
            $periods[] = [
                'id' => $period->id,
                'name' => $period->name,
                'weekday' => $period->weekday,
                'opens_at' => $period->opens_at,
                'closes_at' => $period->closes_at,
                'last_seating_minutes' => $period->last_seating_minutes,
            ];
        }

        return $periods;
    }
}
