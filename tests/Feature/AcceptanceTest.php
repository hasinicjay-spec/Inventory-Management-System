<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\Transfer;
use App\Models\User;
use Tests\InventoryTestCase;

class AcceptanceTest extends InventoryTestCase
{
    public function test_factory_receipt_dispatch_and_partial_store_receipt(): void
    {
        $admin = $this->admin();
        $warehouse = $this->staff(User::Warehouse, 'WH');
        $store = $this->staff(User::Store, 'S1');
        $warehouseId = Location::query()->where('code', 'WH')->value('id');
        $storeId = Location::query()->where('code', 'S1')->value('id');

        $this->actingAs($admin)->post(route('products.store'), [
            'style_number' => '246',
            'colour' => 'Dark Blue',
            'size' => '32',
            'unit_barcode' => 'U004812',
            'pack_sizes' => [6, 12],
        ])->assertRedirect();

        $this->actingAs($warehouse)->post(route('receipts.store'), [
            'location_id' => $warehouseId,
            'factory_reference' => 'DN-100',
        ])->assertRedirect();

        $receipt = GoodsReceipt::query()->firstOrFail();

        $this->post(route('receipts.scan', $receipt), ['barcode' => 'NO-SUCH'])->assertRedirect();
        $this->assertSame(0, $receipt->lines()->count());
        $receipt->refresh();
        $this->assertSame('draft', $receipt->status);

        $this->post(route('receipts.scan', $receipt), ['barcode' => 'A-02-04'])->assertRedirect();
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'U004812-P12'])->assertRedirect();
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'U004812-P12'])->assertRedirect();
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'U004812-P6'])->assertRedirect();
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'U004812'])->assertRedirect();
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'U004812'])->assertRedirect();

        $this->assertSame(0, $this->onHand('A-02-04', 'U004812'));
        $this->assertSame(32, (int) $receipt->lines()->sum('pieces'));

        $key = $this->key();
        $this->post(route('receipts.post', $receipt), ['idempotency_key' => $key])->assertRedirect();
        $this->post(route('receipts.post', $receipt), ['idempotency_key' => $key])->assertRedirect();
        $this->post(route('receipts.post', $receipt), ['idempotency_key' => $this->key()])->assertRedirect();

        $this->assertSame(32, $this->onHand('A-02-04', 'U004812'));
        $receipt->refresh();
        $this->assertMatchesRegularExpression('/^GRN-\d{4}-\d{6}$/', (string) $receipt->number);
        $this->assertSame(1, GoodsReceipt::query()->where('status', 'posted')->count());

        $this->actingAs($warehouse)->post(route('transfers.store'), [
            'source_location_id' => $warehouseId,
            'destination_location_id' => $storeId,
        ])->assertRedirect();

        $transfer = Transfer::query()->firstOrFail();
        $this->post(route('transfers.scan', $transfer), ['barcode' => 'A-02-04'])->assertRedirect();
        $this->post(route('transfers.scan', $transfer), ['barcode' => 'U004812-P12'])->assertRedirect();
        $this->post(route('transfers.scan', $transfer), ['barcode' => 'U004812'])->assertRedirect();
        $this->assertSame(32, $this->onHand('A-02-04', 'U004812'));

        $this->post(route('transfers.post', $transfer), ['idempotency_key' => $this->key()])->assertRedirect();
        $transfer->refresh();

        $this->assertSame(19, $this->onHand('A-02-04', 'U004812'));
        $this->assertSame(13, $this->transitPieces($transfer, 'U004812'));
        $this->assertSame(0, $this->onHand('S1-RECV', 'U004812'));
        $this->assertMatchesRegularExpression('/^TOG-\d{4}-\d{6}$/', (string) $transfer->number);

        $this->actingAs($store)->post(route('receiving.open'), ['barcode' => $transfer->number])->assertRedirect();
        $storeReceipt = $transfer->receipts()->firstOrFail();
        $this->post(route('receiving.scan', $storeReceipt), ['barcode' => 'U004812-P12'])->assertRedirect();
        $this->post(route('receiving.post', $storeReceipt), ['idempotency_key' => $this->key()])->assertRedirect();

        $this->assertSame(12, $this->onHand('S1-RECV', 'U004812'));
        $this->assertSame(1, $this->transitPieces($transfer->fresh(), 'U004812'));

        $this->post(route('receiving.open'), ['barcode' => $transfer->number])->assertRedirect();
        $second = $transfer->receipts()->where('status', 'draft')->firstOrFail();
        $this->post(route('receiving.scan', $second), ['barcode' => 'U004812'])->assertRedirect();
        $this->post(route('receiving.post', $second), ['idempotency_key' => $this->key()])->assertRedirect();

        $this->assertSame(13, $this->onHand('S1-RECV', 'U004812'));
        $this->assertSame(0, $this->transitPieces($transfer->fresh(), 'U004812'));
        $this->assertSame('completed', $transfer->fresh()->status);

        $print = $this->get(route('transfers.print', $transfer));
        $print->assertOk();
        $print->assertSee($transfer->number);
        $this->assertSame(1, Transfer::query()->count());
    }
}
