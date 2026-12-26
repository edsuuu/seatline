<?php

declare(strict_types=1);

namespace App\Domain;

/**
 * Medidas da planta, em unidades do SVG. O gerente diz a forma e os lugares; o tamanho e as cadeiras saem daqui.
 *
 * @phpstan-type Chair array{x: float, y: float, angle: float}
 */
final class FloorPlan
{
    public const int GRID = 10;

    public const int LIMIT = 3000;

    public const int MARGIN = 30;

    private const int CHAIR_DISTANCE = 9;

    private const int SHORT_SIDE = 96;

    /**
     * @return array{int, int} largura e altura
     */
    public static function size(string $shape, int $seats, bool $isUpright = false): array
    {
        if ($shape === 'rect') {
            $longSide = max(140, 60 + (int) ceil($seats / 2) * 36);

            return $isUpright ? [self::SHORT_SIDE, $longSide] : [$longSide, self::SHORT_SIDE];
        }

        $side = match (true) {
            $seats <= 2 => 84,
            $seats <= 4 => 96,
            $seats <= 6 => 112,
            default => 128,
        };

        return [$side, $side];
    }

    /**
     * Centro e ângulo de cada cadeira, a partir do canto da mesa.
     *
     * @return list<Chair>
     */
    public static function chairs(string $shape, int $width, int $height, int $seats): array
    {
        $seats = min($seats, 24);
        $chairs = [];

        if ($shape === 'round') {
            for ($index = 0; $index < $seats; $index++) {
                $angle = 360 / $seats * $index;
                $chairs[] = [
                    'x' => round($width / 2 + ($width / 2 + self::CHAIR_DISTANCE) * cos(deg2rad($angle)), 1),
                    'y' => round($height / 2 + ($height / 2 + self::CHAIR_DISTANCE) * sin(deg2rad($angle)), 1),
                    'angle' => round($angle + 90, 1),
                ];
            }

            return $chairs;
        }

        foreach (self::seatsBySide($width, $height, $seats) as $side => $count) {
            for ($index = 1; $index <= $count; $index++) {
                $along = $index / ($count + 1);
                $chairs[] = match ($side) {
                    'top' => ['x' => round($width * $along, 1), 'y' => (float) -self::CHAIR_DISTANCE, 'angle' => 0.0],
                    'bottom' => ['x' => round($width * $along, 1), 'y' => (float) ($height + self::CHAIR_DISTANCE), 'angle' => 0.0],
                    'left' => ['x' => (float) -self::CHAIR_DISTANCE, 'y' => round($height * $along, 1), 'angle' => 90.0],
                    default => ['x' => (float) ($width + self::CHAIR_DISTANCE), 'y' => round($height * $along, 1), 'angle' => 90.0],
                };
            }
        }

        return $chairs;
    }

    /**
     * Retângulo que contém tudo, com a margem em volta.
     *
     * @param  list<array{x: int, y: int, width: int, height: int}>  $boxes
     * @return array{x: int, y: int, width: int, height: int}
     */
    public static function frame(array $boxes): array
    {
        if (empty($boxes)) {
            return ['x' => 0, 'y' => 0, 'width' => 640, 'height' => 400];
        }

        $left = min(array_column($boxes, 'x'));
        $top = min(array_column($boxes, 'y'));
        $right = max(array_map(fn (array $box): int => $box['x'] + $box['width'], $boxes));
        $bottom = max(array_map(fn (array $box): int => $box['y'] + $box['height'], $boxes));

        return [
            'x' => $left - self::MARGIN,
            'y' => $top - self::MARGIN,
            'width' => $right - $left + 2 * self::MARGIN,
            'height' => $bottom - $top + 2 * self::MARGIN,
        ];
    }

    public static function snap(int $position): int
    {
        return max(0, min(self::LIMIT, (int) round($position / self::GRID) * self::GRID));
    }

    /**
     * Mesa quadrada reparte pelos quatro lados; a comprida, pelos dois maiores, com a sobra na cabeceira.
     *
     * @return array<string, int>
     */
    private static function seatsBySide(int $width, int $height, int $seats): array
    {
        if ($width === $height) {
            return [
                'top' => intdiv($seats + 3, 4),
                'bottom' => intdiv($seats + 2, 4),
                'left' => intdiv($seats + 1, 4),
                'right' => intdiv($seats, 4),
            ];
        }

        $half = intdiv($seats, 2);

        return $width > $height
            ? ['top' => $half, 'bottom' => $half, 'left' => $seats % 2]
            : ['left' => $half, 'right' => $half, 'top' => $seats % 2];
    }
}
