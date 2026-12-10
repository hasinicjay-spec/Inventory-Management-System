<?php

namespace Database\Seeders;

use App\Models\Location;
use App\Models\Rack;
use App\Services\Inventory\BarcodeDirectory;
use App\Support\WarehouseLayout;
use Illuminate\Database\Seeder;

class LocationSeeder extends Seeder
{
    public function run(): void
    {
        $directory = app(BarcodeDirectory::class);
        $warehouse = null;

        foreach (WarehouseLayout::places() as $place) {
            $location = Location::query()->updateOrCreate(
                ['code' => $place['code']],
                ['name' => $place['name'], 'type' => $place['type'], 'is_active' => true],
            );

            if ($location->isWarehouse()) {
                $warehouse = $location;

                continue;
            }

            $this->rack($directory, $location, $location->code.'-RECV', 'Receiving', true);
        }

        foreach (WarehouseLayout::slots() as $slot) {
            $this->rack($directory, $warehouse, $slot['code'], $slot['name'], false);
        }

        Rack::query()
            ->whereIn('code', ['A-01-01', 'A-02-04', 'A-03-01', 'B-01-01'])
            ->whereDoesntHave('balances', fn ($query) => $query->where('quantity', '>', 0))
            ->update(['is_active' => false]);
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

        if ($rack->location_id === $location->id) {
            $rack->fill([
                'name' => $name,
                'is_default_receiving' => $default,
                'is_active' => true,
            ])->save();
        }

        $directory->register($rack->code, 'rack', Rack::class, $rack->id);
    }
}
