<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\DiningTableFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @phpstan-import-type Unit from \App\Domain\SeatingPlan
 *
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
     * Mesas e junções. Junção só conta como ativa com todas as mesas dela ativas.
     *
     * @return list<Unit>
     */
    public static function units(bool $onlyActive = true): array
    {
        $units = [];
        $usable = [];
        foreach (self::query()->orderBy('id')->get() as $table) {
            if ($onlyActive && ! $table->is_active) {
                continue;
            }

            $usable[$table->id] = true;
            $units[] = ['table_ids' => [$table->id], 'min_seats' => $table->min_seats, 'max_seats' => $table->max_seats];
        }

        foreach (TableCombination::query()->with('tables:id')->orderBy('id')->get() as $combination) {
            $tableIds = [];
            foreach ($combination->tables->sortBy('id') as $table) {
                $tableIds[] = $table->id;
            }

            $isUsable = count($tableIds) > 1 && count(array_intersect_key($usable, array_flip($tableIds))) === count($tableIds);
            if ($isUsable && ($combination->is_active || ! $onlyActive)) {
                $units[] = ['table_ids' => $tableIds, 'min_seats' => $combination->min_seats, 'max_seats' => $combination->max_seats];
            }
        }

        return $units;
    }

    /**
     * @param  list<int>  $tableIds
     */
    public static function labelFor(array $tableIds): string
    {
        return self::query()->whereKey($tableIds)->orderBy('id')->pluck('label')->implode('+');
    }

    /**
     * Uma mesa ou uma junção como a tela manda: ids separados por vírgula. O que não for isso vira nenhuma.
     *
     * @return list<int>
     */
    public static function idsFrom(string $value): array
    {
        return preg_match('/^\d{1,9}(,\d{1,9}){0,3}$/', $value) === 1 ? array_map(intval(...), explode(',', $value)) : [];
    }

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
