<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DiningTable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DiningTable>
 */
final class DiningTableFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'label' => fake()->unique()->numerify('T####'),
            'shape' => 'square',
            'x' => 0,
            'y' => 0,
            'width' => 80,
            'height' => 80,
            'min_seats' => 1,
            'max_seats' => 4,
        ];
    }
}
