<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\WaitlistEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WaitlistEntry>
 */
final class WaitlistEntryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->firstName().' '.fake()->lastName();

        return [
            'source' => 'door',
            'guest_name' => $name,
            'guest_email' => str($name)->slug('.').'@example.test',
            'guest_phone' => fake()->numerify('(00) 00000-####'),
            'party_size' => 2,
            'business_date' => '2026-01-01',
            'status' => 'waiting',
            'joined_at' => 0,
        ];
    }
}
