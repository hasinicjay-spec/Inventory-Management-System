<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Rack;
use App\Services\Inventory\BarcodeDirectory;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $directory = app(BarcodeDirectory::class);

        $warehouse = Location::query()->firstOrCreate(
            ['code' => 'WH'],
            ['name' => 'Main Warehouse', 'type' => 'warehouse', 'is_active' => true],
        );

        $stores = [
            ['code' => 'S1', 'name' => 'Store 1'],
            ['code' => 'S2', 'name' => 'Store 2'],
            ['code' => 'S3', 'name' => 'Store 3'],
        ];

        foreach ([
            ['A-01-01', 'Aisle A, bay 01, level 01', false],
            ['A-02-04', 'Aisle A, bay 02, level 04', false],
            ['A-03-01', 'Aisle A, bay 03, level 01', false],
            ['B-01-01', 'Aisle B, bay 01, level 01', false],
        ] as [$code, $name, $default]) {
            $this->rack($directory, $warehouse, $code, $name, $default);
        }

        foreach ($stores as $store) {
            $location = Location::query()->firstOrCreate(
                ['code' => $store['code']],
                ['name' => $store['name'], 'type' => 'store', 'is_active' => true],
            );

            $this->rack($directory, $location, $store['code'].'-RECV', 'Default receiving bin', true);
        }
    }

    private function rack(BarcodeDirectory $directory, Location $location, string $code, string $name, bool $default): void
    {
        $rack = Rack::query()->firstOrCreate(
            ['code' => $code],
            [
                'location_id' => $location->id,
                'name' => $name,
                'is_default_receiving' => $default,
                'is_active' => true,
            ],
        );

        $directory->register($rack->code, 'rack', Rack::class, $rack->id);
    }
}
