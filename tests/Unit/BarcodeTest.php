<?php

namespace Tests\Unit;

use App\Support\AssortmentCoder;
use App\Support\BarcodeRenderer;
use PHPUnit\Framework\TestCase;

class BarcodeTest extends TestCase
{
    public function test_assortment_code_follows_sorted_unit_codes_and_quantities(): void
    {
        [$canonical, $barcode] = AssortmentCoder::derive([
            ['barcode' => 'U004834', 'quantity' => 2],
            ['barcode' => 'U004832', 'quantity' => 2],
        ]);

        $this->assertSame('U004832*2|U004834*2', $canonical);
        $this->assertSame('AX-U004832x2+U004834x2', $barcode);

        [, $changed] = AssortmentCoder::derive([
            ['barcode' => 'U004832', 'quantity' => 3],
            ['barcode' => 'U004834', 'quantity' => 2],
        ]);

        $this->assertNotSame($barcode, $changed);
    }

    public function test_code_128_svg_keeps_leading_zeroes_in_the_drawing_source(): void
    {
        $svg = (new BarcodeRenderer)->svg('007812', 40);

        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString('007812', $svg);
        $again = (new BarcodeRenderer)->svg('007812', 40);
        $different = (new BarcodeRenderer)->svg('7812', 40);
        $this->assertSame($svg, $again);
        $this->assertNotSame($svg, $different);
    }
}
