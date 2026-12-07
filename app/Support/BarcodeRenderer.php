<?php

namespace App\Support;

use Picqer\Barcode\BarcodeGeneratorSVG;

class BarcodeRenderer
{
    public function svg(string $code, float $height = 56, float $widthFactor = 1.35): string
    {
        $generator = new BarcodeGeneratorSVG;

        return $generator->getBarcode($code, BarcodeGeneratorSVG::TYPE_CODE_128, $widthFactor, $height, '#1c1917');
    }
}
