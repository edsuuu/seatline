<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property int $min_seats
 * @property int $max_seats
 * @property bool $is_active
 * @property-read Collection<int, DiningTable> $tables
 */
final class TableCombination extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return BelongsToMany<DiningTable, $this>
     */
    public function tables(): BelongsToMany
    {
        return $this->belongsToMany(DiningTable::class, 'combination_table');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
