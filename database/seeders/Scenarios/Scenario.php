<?php

declare(strict_types=1);

namespace Database\Seeders\Scenarios;

use App\Domain\FloorPlan;
use App\Models\DiningTable;
use App\Models\ServicePeriod;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Casa montada para o teste de página, num estado que a casa de exemplo não tem. Tudo inventado.
 */
abstract class Scenario extends Seeder
{
    abstract protected function build(): void;

    final public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Cenário de teste não roda em produção.');
        }

        fake()->seed(13);
        $password = (string) config('seatline.demo_password');
        User::factory()->create(['name' => 'Gerente de exemplo', 'email' => 'gerente@example.test', 'password' => $password, 'role' => 'manager']);
        User::factory()->create(['name' => 'Recepção de exemplo', 'email' => 'recepcao@example.test', 'password' => $password, 'role' => 'host']);

        $this->build();
    }

    protected function openEveryNight(int $closesAt, int $lastSeatingMinutes): void
    {
        foreach (range(0, 6) as $weekday) {
            ServicePeriod::query()->create(['weekday' => $weekday, 'name' => 'Jantar', 'opens_at' => 18 * 60, 'closes_at' => $closesAt, 'last_seating_minutes' => $lastSeatingMinutes]);
        }
    }

    protected function table(int $number, string $shape, int $x, int $y, int $seats): DiningTable
    {
        [$width, $height] = FloorPlan::size($shape, $seats);

        return DiningTable::query()->create([
            'label' => (string) $number, 'shape' => $shape, 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height,
            'min_seats' => 1, 'max_seats' => $seats,
        ]);
    }
}
