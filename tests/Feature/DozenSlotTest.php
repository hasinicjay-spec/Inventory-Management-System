<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\Rack;
use Tests\InventoryTestCase;

class DozenSlotTest extends InventoryTestCase
{
    public function test_a_dozen_scan_lands_twelve_pieces_in_the_scanned_slot(): void
    {
        $this->actingAs($this->admin())->post(route('products.store'), [
            'style_number' => '246',
            'colour' => 'Dark Blue',
            'size' => '27',
            'unit_barcode' => 'U000027',
        ]);

        $warehouse = Location::query()->where('code', 'WH')->firstOrFail();
        $this->assertSame('Warehouse', $warehouse->name);
        $this->assertSame('Sarathee Collection', Location::query()->where('code', 'S1')->value('name'));
        $this->assertSame('Sarathee Factory', Location::query()->where('code', 'FAC')->value('name'));
        $this->assertSame(8 + 16 + 8 + 16 + 8 + 16 + 8 + 15, Rack::query()->where('location_id', $warehouse->id)->where('is_active', true)->count());

        $this->post(route('receipts.store'), [
            'location_id' => $warehouse->id,
            'factory_reference' => 'FAC-1',
        ]);
        $receipt = GoodsReceipt::query()->firstOrFail();

        $this->post(route('receipts.scan', $receipt), [
            'barcode' => '4-B-15',
            'as_dozen' => '1',
        ])->assertRedirect();
        $this->post(route('receipts.scan', $receipt), [
            'barcode' => 'U000027',
            'as_dozen' => '1',
            'pack_count' => 1,
        ])->assertRedirect();

        $this->assertSame(12, (int) $receipt->lines()->sum('pieces'));
        $this->post(route('receipts.post', $receipt), ['idempotency_key' => $this->key()])->assertRedirect();
        $this->assertSame(12, $this->onHand('4-B-15', 'U000027'));
        $this->assertSame(0, $this->onHand('1-A-01', 'U000027'));
    }
}
