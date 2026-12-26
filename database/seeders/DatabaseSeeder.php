<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DiningTable;
use App\Models\ServicePeriod;
use App\Models\TableCombination;
use App\Models\User;
use App\Models\Venue;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Casa de exemplo. Tudo aqui é inventado: casa, clientes, e-mails em example.test e telefones com DDD 00.
 */
final class DatabaseSeeder extends Seeder
{
    /** @var list<array{string, string, int, int, int, int, int, int}> mesa, forma, x, y, largura, altura, mínimo e máximo de lugares */
    private const array TABLES = [
        ['1', 'round', 60, 60, 72, 72, 1, 2],
        ['2', 'round', 200, 60, 72, 72, 1, 2],
        ['3', 'round', 340, 60, 72, 72, 1, 2],
        ['4', 'square', 60, 200, 88, 88, 2, 4],
        ['5', 'square', 200, 200, 88, 88, 2, 4],
        ['6', 'square', 340, 200, 88, 88, 2, 4],
        ['7', 'square', 480, 200, 88, 88, 2, 4],
        ['8', 'rect', 60, 350, 150, 88, 4, 6],
        ['9', 'rect', 270, 350, 150, 88, 4, 6],
        ['10', 'rect', 480, 350, 180, 88, 6, 8],
        ['11', 'round', 480, 60, 72, 72, 1, 2],
        ['12', 'round', 620, 60, 72, 72, 1, 2],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('A casa de exemplo não roda em produção. Use php artisan seatline:install.');
        }

        if (Venue::query()->exists()) {
            $this->command?->warn('A casa já existe. Nada foi mudado.');

            return;
        }

        Venue::factory()->create([
            'fixtures' => [
                ['label' => 'Balcão', 'x' => 620, 'y' => 200, 'width' => 60, 'height' => 110],
                ['label' => 'Entrada', 'x' => 0, 'y' => 200, 'width' => 24, 'height' => 100],
            ],
        ]);

        foreach (range(0, 6) as $weekday) {
            ServicePeriod::query()->create(['weekday' => $weekday, 'name' => 'Almoço', 'opens_at' => 12 * 60, 'closes_at' => 15 * 60, 'last_seating_minutes' => 60]);
            ServicePeriod::query()->create(['weekday' => $weekday, 'name' => 'Jantar', 'opens_at' => 18 * 60, 'closes_at' => 60, 'last_seating_minutes' => 90]);
        }

        foreach (self::TABLES as [$label, $shape, $x, $y, $width, $height, $minimum, $maximum]) {
            DiningTable::query()->create([
                'label' => $label, 'shape' => $shape, 'x' => $x, 'y' => $y, 'width' => $width, 'height' => $height,
                'min_seats' => $minimum, 'max_seats' => $maximum,
            ]);
        }

        foreach ([['4+5', 5, 8], ['8+9', 7, 12]] as [$name, $minimum, $maximum]) {
            $combination = TableCombination::query()->create(['name' => $name, 'min_seats' => $minimum, 'max_seats' => $maximum]);
            $combination->tables()->attach(DiningTable::query()->whereIn('label', explode('+', $name))->pluck('id'));
        }

        $this->call(NightSeeder::class);

        $configured = (string) config('seatline.demo_password');
        $password = $configured === '' ? Str::password(16, symbols: false) : $configured;
        User::factory()->create(['name' => 'Gerente de exemplo', 'email' => 'gerente@example.test', 'password' => $password, 'role' => 'manager']);

        $this->command?->info('Acesso de exemplo: gerente@example.test'.($configured === '' ? "  senha: {$password}" : ''));
    }
}
