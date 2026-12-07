<?php

namespace Tests;

use App\Models\Location;
use App\Models\Rack;
use App\Models\Sku;
use App\Models\StockBalance;
use App\Models\Transfer;
use App\Models\TransitBalance;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

abstract class InventoryTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(LocationSeeder::class);
    }

    protected function admin(): User
    {
        return User::factory()->create([
            'role' => User::Admin,
            'can_adjust' => true,
        ]);
    }

    protected function staff(string $role, string $locationCode, bool $adjust = false): User
    {
        $user = User::factory()->create([
            'role' => $role,
            'can_adjust' => $adjust,
        ]);
        $user->locations()->attach(Location::query()->where('code', $locationCode)->value('id'));

        return $user;
    }

    protected function onHand(string $rackCode, string $barcode): int
    {
        $rack = Rack::query()->where('code', $rackCode)->firstOrFail();
        $sku = Sku::query()->where('unit_barcode', $barcode)->firstOrFail();

        return (int) (StockBalance::query()->where('rack_id', $rack->id)->where('sku_id', $sku->id)->value('quantity') ?? 0);
    }

    protected function transitPieces(Transfer $transfer, string $barcode): int
    {
        $sku = Sku::query()->where('unit_barcode', $barcode)->firstOrFail();

        return (int) (TransitBalance::query()->where('transfer_id', $transfer->id)->where('sku_id', $sku->id)->value('quantity') ?? 0);
    }

    protected function key(): string
    {
        return (string) Str::uuid();
    }
}
