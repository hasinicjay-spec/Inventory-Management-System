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
     * Upper row is 8 slots on every aisle. Lower row is 16, except aisle 4 which has 15.
     *
     * @return list<array{code: string, name: string, aisle: int, row: string, slot: int}>
     */
    public static function slots(): array
    {
        $lower = [1 => 16, 2 => 16, 3 => 16, 4 => 15];
        $slots = [];

        foreach ($lower as $aisle => $down) {
            foreach (['up' => 8, 'down' => $down] as $row => $count) {
                $letter = $row === 'up' ? 'U' : 'D';

                for ($slot = 1; $slot <= $count; $slot++) {
                    $slots[] = [
                        'code' => sprintf('%d-%s-%02d', $aisle, $letter, $slot),
                        'name' => "Aisle {$aisle}, {$row}, slot {$slot}",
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
