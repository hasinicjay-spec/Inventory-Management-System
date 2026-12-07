<?php

namespace App\Support;

use App\Exceptions\InventoryException;

class AssortmentCoder
{
    /**
     * Barcode and canonical key are a pure function of the sorted unit barcodes and quantities.
     * The same contents always resolve to the same code. Any change produces a new code.
     *
     * @param  list<array{barcode: string, quantity: int}>  $pairs
     * @return array{0: string, 1: string} canonical key, barcode
     */
    public static function derive(array $pairs): array
    {
        usort($pairs, fn (array $a, array $b): int => strcmp($a['barcode'], $b['barcode']));

        $canonical = implode('|', array_map(
            fn (array $pair): string => $pair['barcode'].'*'.$pair['quantity'],
            $pairs,
        ));

        $barcode = 'AX-'.implode('+', array_map(
            fn (array $pair): string => $pair['barcode'].'x'.$pair['quantity'],
            $pairs,
        ));

        if (strlen($barcode) > 180) {
            throw new InventoryException('That assortment barcode would be too long. Use shorter unit barcodes.');
        }

        return [$canonical, $barcode];
    }
}
