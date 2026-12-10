<?php

namespace App\Support;

class WarehouseLayout
{
    /**
     * @return list<array{code: string, name: string, type: string}>
     */
    public static function places(): array
    {
        return [
            ['code' => 'WH', 'name' => 'Warehouse', 'type' => 'warehouse'],
            ['code' => 'S1', 'name' => 'Sarathee Collection', 'type' => 'store'],
            ['code' => 'S2', 'name' => 'Sarathee Fashion', 'type' => 'store'],
            ['code' => 'S3', 'name' => 'Gaiko Denim', 'type' => 'store'],
            ['code' => 'FAC', 'name' => 'Sarathee Factory', 'type' => 'factory'],
        ];
    }

    /**
     * Row A is the upper 8 slots. Row B is the lower row: 16 slots, except aisle 4 which has 15.
     *
     * @return list<array{code: string, name: string, aisle: int, row: string, slot: int}>
     */
    public static function slots(): array
    {
        $rowB = [1 => 16, 2 => 16, 3 => 16, 4 => 15];
        $slots = [];

        foreach ($rowB as $aisle => $lower) {
            foreach (['A' => 8, 'B' => $lower] as $row => $count) {
                for ($slot = 1; $slot <= $count; $slot++) {
                    $slots[] = [
                        'code' => sprintf('%d-%s-%02d', $aisle, $row, $slot),
                        'name' => "Aisle {$aisle}, row {$row}, slot {$slot}",
                        'aisle' => $aisle,
                        'row' => $row,
                        'slot' => $slot,
                    ];
                }
            }
        }

        return $slots;
    }
}
