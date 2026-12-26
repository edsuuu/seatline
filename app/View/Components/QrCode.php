<?php

declare(strict_types=1);

namespace App\View\Components;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Código QR em SVG, sem estilo inline. Sempre escuro sobre branco, nos dois temas: leitor de celular erra o invertido.
 */
final class QrCode extends Component
{
    private const int QUIET_ZONE = 4;

    public string $path = '';

    public int $size;

    public function __construct(string $address, public string $label)
    {
        $matrix = Encoder::encode($address, ErrorCorrectionLevel::M())->getMatrix();
        $this->size = $matrix->getWidth() + 2 * self::QUIET_ZONE;

        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $this->path .= 'M'.($x + self::QUIET_ZONE).' '.($y + self::QUIET_ZONE).'h1v1h-1z';
                }
            }
        }
    }

    public function render(): View
    {
        return view('components.qr-code');
    }
}
