<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Data ou turno em que a casa não abre.
 *
 * @phpstan-import-type Block from \App\Domain\Availability
 *
 * @property int $id
 * @property string $starts_on
 * @property string $ends_on
 * @property int|null $service_period_id
 * @property string|null $reason
 * @property int|null $created_by
 */
final class Closure extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return list<Block>
     */
    public static function forDomain(string $businessDate): array
    {
        $blocks = [];
        $rows = self::query()->where('starts_on', '<=', $businessDate)->where('ends_on', '>=', $businessDate)->get();
        foreach ($rows as $row) {
            $blocks[] = ['starts_on' => $row->starts_on, 'ends_on' => $row->ends_on, 'period_id' => $row->service_period_id];
        }

        return $blocks;
    }
}
