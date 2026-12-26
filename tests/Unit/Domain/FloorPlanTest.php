<?php

declare(strict_types=1);

use App\Domain\FloorPlan;

it('draws one chair per seat outside the table top', function (string $shape, int $seats, bool $isUpright): void {
    [$width, $height] = FloorPlan::size($shape, $seats, $isUpright);
    $chairs = FloorPlan::chairs($shape, $width, $height, $seats);

    expect($chairs)->toHaveCount($seats);
    foreach ($chairs as $chair) {
        $isOutside = $shape === 'round'
            ? hypot($chair['x'] - $width / 2, $chair['y'] - $height / 2) > $width / 2
            : $chair['x'] < 0 || $chair['y'] < 0 || $chair['x'] > $width || $chair['y'] > $height;
        expect($isOutside)->toBeTrue();
    }
})->with([
    ['round', 1, false], ['round', 6, false], ['square', 3, false], ['square', 4, false], ['rect', 5, false], ['rect', 8, true],
]);

it('frames everything with a margin and gives an empty room a size', function (): void {
    $boxes = [['x' => 100, 'y' => 60, 'width' => 84, 'height' => 84], ['x' => 400, 'y' => 300, 'width' => 96, 'height' => 96]];

    expect(FloorPlan::frame($boxes))->toBe(['x' => 70, 'y' => 30, 'width' => 456, 'height' => 396])
        ->and(FloorPlan::frame([])['width'])->toBeGreaterThan(0);
});
