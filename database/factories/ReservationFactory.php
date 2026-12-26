<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Reservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Reserva já encerrada, com cliente inventado: histórico de permanência para os testes e para a casa de exemplo.
 *
 * @extends Factory<Reservation>
 */
final class ReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->firstName().' '.fake()->lastName();

        return [
            'source' => 'public',
            'guest_name' => $name,
            'guest_email' => str($name)->slug('.').'@example.test',
            'guest_phone' => fake()->numerify('(00) 00000-####'),
            'party_size' => 2,
            'start_slot' => 1,
            'slot_count' => 6,
            'business_date' => '2026-01-01',
            'status' => 'completed',
            'table_label' => '1',
        ];
    }

    public function stayed(string $businessDate, int $seatedAt, int $minutes): self
    {
        return $this->state([
            'business_date' => $businessDate,
            'start_slot' => intdiv($seatedAt, 900),
            'seated_at' => $seatedAt,
            'left_at' => $seatedAt + $minutes * 60,
        ]);
    }
}
