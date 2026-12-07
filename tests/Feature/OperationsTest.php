<?php

namespace Tests\Feature;

use App\Models\Adjustment;
use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\Rack;
use App\Models\RackMove;
use App\Models\Sku;
use App\Models\StockLedger;
use App\Models\Transfer;
use App\Models\User;
use RuntimeException;
use Tests\InventoryTestCase;

class OperationsTest extends InventoryTestCase
{
    public function test_direct_factory_receipt_into_store_2_does_not_touch_the_warehouse(): void
    {
        $store = $this->staff(User::Store, 'S2');
        $this->actingAs($this->admin())->post(route('products.store'), [
            'style_number' => '246',
            'colour' => 'Dark Blue',
            'size' => '32',
            'unit_barcode' => 'U004812',
        ])->assertRedirect();

        $this->actingAs($store)->post(route('receipts.store'), [
            'location_id' => Location::query()->where('code', 'S2')->value('id'),
            'factory_reference' => 'DN-S2',
        ])->assertRedirect();

        $receipt = GoodsReceipt::query()->firstOrFail();
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'S2-RECV']);
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'U004812', 'pack_count' => 4]);
        $this->post(route('receipts.post', $receipt), ['idempotency_key' => $this->key()]);

        $this->assertSame(4, $this->onHand('S2-RECV', 'U004812'));
        $this->assertSame(0, $this->onHand('A-02-04', 'U004812'));
    }

    public function test_mixed_six_pack_credits_two_pieces_to_each_of_three_sizes(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        foreach (['32', '34', '36'] as $index => $size) {
            $this->post(route('products.store'), [
                'style_number' => '246',
                'colour' => 'Dark Blue',
                'size' => $size,
                'unit_barcode' => 'U00481'.($index + 1),
            ]);
        }

        $ids = Sku::query()->orderBy('unit_barcode')->pluck('id');
        $this->post(route('assortments.store'), [
            'sku_id' => [$ids[0], $ids[1], $ids[2], null],
            'quantity' => [2, 2, 2, null],
        ])->assertRedirect();

        $barcode = 'AX-U004811x2+U004812x2+U004813x2';
        $warehouseId = Location::query()->where('code', 'WH')->value('id');
        $this->post(route('receipts.store'), [
            'location_id' => $warehouseId,
            'factory_reference' => 'MIX-1',
        ]);
        $receipt = GoodsReceipt::query()->firstOrFail();
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'A-02-04']);
        $this->post(route('receipts.scan', $receipt), ['barcode' => $barcode]);
        $this->post(route('receipts.post', $receipt), ['idempotency_key' => $this->key()]);

        $this->assertSame(2, $this->onHand('A-02-04', 'U004811'));
        $this->assertSame(2, $this->onHand('A-02-04', 'U004812'));
        $this->assertSame(2, $this->onHand('A-02-04', 'U004813'));

        $this->post(route('assortments.store'), [
            'sku_id' => [$ids[0], $ids[1], $ids[2]],
            'quantity' => [2, 2, 1],
        ])->assertSessionHas('status');
        $this->assertDatabaseHas('assortments', ['barcode' => 'AX-U004811x2+U004812x2+U004813x1']);
        $this->assertDatabaseHas('assortments', ['barcode' => $barcode]);
    }

    public function test_rack_move_adjustment_reversal_and_stale_count(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $this->post(route('products.store'), [
            'style_number' => '100',
            'colour' => 'Black',
            'size' => '30',
            'unit_barcode' => 'U000100',
        ]);

        $warehouseId = Location::query()->where('code', 'WH')->value('id');
        $rackA = Rack::query()->where('code', 'A-02-04')->value('id');
        $rackB = Rack::query()->where('code', 'A-01-01')->value('id');

        $this->post(route('adjustments.store'), [
            'location_id' => $warehouseId,
            'rack_id' => $rackA,
            'type' => 'opening',
            'reason' => 'Opening',
        ]);
        $opening = Adjustment::query()->firstOrFail();
        $this->post(route('adjustments.scan', $opening), ['barcode' => 'U000100', 'pack_count' => 10]);
        $this->post(route('adjustments.post', $opening), ['idempotency_key' => $this->key()]);
        $this->assertSame(10, $this->onHand('A-02-04', 'U000100'));

        $this->post(route('adjustments.reverse', $opening), [
            'reason' => 'Entered on the wrong day',
            'idempotency_key' => $this->key(),
        ])->assertRedirect();
        $this->assertSame(0, $this->onHand('A-02-04', 'U000100'));
        $this->assertSame(1, Adjustment::query()->where('type', 'reversal')->where('status', 'posted')->count());

        $this->post(route('adjustments.reverse', $opening), [
            'reason' => 'Again',
            'idempotency_key' => $this->key(),
        ])->assertSessionHas('error');

        $this->post(route('adjustments.store'), [
            'location_id' => $warehouseId,
            'rack_id' => $rackA,
            'type' => 'opening',
            'reason' => 'Opening again',
        ]);
        $second = Adjustment::query()->where('status', 'draft')->firstOrFail();
        $this->post(route('adjustments.scan', $second), ['barcode' => 'U000100', 'pack_count' => 8]);
        $this->post(route('adjustments.post', $second), ['idempotency_key' => $this->key()]);

        $this->post(route('moves.store'), [
            'location_id' => $warehouseId,
            'from_rack_id' => $rackA,
            'to_rack_id' => $rackB,
        ]);
        $move = RackMove::query()->firstOrFail();
        $this->post(route('moves.scan', $move), ['barcode' => 'U000100', 'pack_count' => 3]);
        $this->assertSame(8, $this->onHand('A-02-04', 'U000100'));
        $this->post(route('moves.post', $move), ['idempotency_key' => $this->key()]);
        $this->assertSame(5, $this->onHand('A-02-04', 'U000100'));
        $this->assertSame(3, $this->onHand('A-01-01', 'U000100'));

        $this->post(route('adjustments.store'), [
            'location_id' => $warehouseId,
            'rack_id' => $rackA,
            'type' => 'count',
            'reason' => 'Count',
        ]);
        $count = Adjustment::query()->where('type', 'count')->firstOrFail();
        $skuId = Sku::query()->where('unit_barcode', 'U000100')->value('id');
        $this->post(route('adjustments.count', $count), ['sku_id' => $skuId, 'counted_quantity' => 5]);

        $this->post(route('moves.store'), [
            'location_id' => $warehouseId,
            'from_rack_id' => $rackA,
            'to_rack_id' => $rackB,
        ]);
        $later = RackMove::query()->where('status', 'draft')->firstOrFail();
        $this->post(route('moves.scan', $later), ['barcode' => 'U000100', 'pack_count' => 1]);
        $this->post(route('moves.post', $later), ['idempotency_key' => $this->key()]);

        $this->post(route('adjustments.post', $count), ['idempotency_key' => $this->key()])->assertSessionHas('error');
        $this->assertSame(4, $this->onHand('A-02-04', 'U000100'));
        $this->assertSame('draft', $count->fresh()->status);

        $entry = StockLedger::query()->firstOrFail();
        $this->expectException(RuntimeException::class);
        $entry->delete();
    }

    public function test_leading_zeroes_unauthorised_receipt_and_guards(): void
    {
        $admin = $this->admin();
        $store1 = $this->staff(User::Store, 'S1');
        $store2 = $this->staff(User::Store, 'S2');
        $this->actingAs($admin)->post(route('products.store'), [
            'style_number' => '9',
            'colour' => 'Raw',
            'size' => '28',
            'unit_barcode' => 'U000009',
        ]);
        $sku = Sku::query()->where('unit_barcode', 'U000009')->firstOrFail();
        $this->post(route('products.aliases.store', $sku), ['barcode' => '007812'])->assertRedirect();
        $this->post(route('products.packs.store', $sku), ['pack_size' => 12])->assertRedirect();

        $warehouseId = Location::query()->where('code', 'WH')->value('id');
        $storeId = Location::query()->where('code', 'S1')->value('id');
        $this->post(route('receipts.store'), [
            'location_id' => $warehouseId,
            'factory_reference' => 'ZERO',
        ]);
        $receipt = GoodsReceipt::query()->firstOrFail();
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'A-02-04']);
        $this->post(route('receipts.scan', $receipt), ['barcode' => '007812', 'pack_count' => 2]);
        $this->post(route('receipts.scan', $receipt), ['barcode' => '7812'])->assertSessionHas('error');
        $this->post(route('receipts.post', $receipt), ['idempotency_key' => $this->key()]);
        $this->assertSame(2, $this->onHand('A-02-04', 'U000009'));

        $this->post(route('transfers.store'), [
            'source_location_id' => $warehouseId,
            'destination_location_id' => $storeId,
        ]);
        $transfer = Transfer::query()->firstOrFail();
        $this->post(route('transfers.scan', $transfer), ['barcode' => 'A-02-04']);
        $this->post(route('transfers.scan', $transfer), ['barcode' => 'U000009', 'pack_count' => 2]);
        $this->post(route('transfers.post', $transfer), ['idempotency_key' => $this->key()]);

        $this->actingAs($store2)->post(route('receiving.open'), ['barcode' => $transfer->fresh()->number])->assertForbidden();
        $this->assertSame(2, $this->transitPieces($transfer->fresh(), 'U000009'));

        $transfer->refresh();
        $this->actingAs($store1)->post(route('receiving.open'), ['barcode' => $transfer->number])->assertRedirect();
        $storeReceipt = $transfer->receipts()->firstOrFail();
        $this->post(route('receiving.scan', $storeReceipt), ['barcode' => 'U000100'])->assertSessionHas('error');
        $this->actingAs($admin);
        $this->post(route('products.store'), [
            'style_number' => '8',
            'colour' => 'Raw',
            'size' => '29',
            'unit_barcode' => 'U000008',
        ]);
        $this->actingAs($store1);
        $this->post(route('receiving.scan', $storeReceipt), ['barcode' => 'U000008'])->assertSessionHas('error');
        $this->post(route('receiving.scan', $storeReceipt), ['barcode' => 'U000009-P12'])->assertSessionHas('error');
        $this->assertSame(2, $this->transitPieces($transfer->fresh(), 'U000009'));
        $this->assertSame(0, $this->onHand('S1-RECV', 'U000009'));

        $this->actingAs($admin)->post(route('transfers.store'), [
            'source_location_id' => $warehouseId,
            'destination_location_id' => $storeId,
        ]);
        $tooMany = Transfer::query()->where('status', 'draft')->firstOrFail();
        $this->post(route('transfers.scan', $tooMany), ['barcode' => 'A-02-04']);
        $this->post(route('transfers.scan', $tooMany), ['barcode' => 'U000009', 'pack_count' => 50]);
        $this->post(route('transfers.post', $tooMany), ['idempotency_key' => $this->key()])->assertSessionHas('error');
        $this->assertSame(0, $this->onHand('A-02-04', 'U000009'));
        $this->assertSame('draft', $tooMany->fresh()->status);
    }

    public function test_login_page_shows_the_brand_and_create_admin_has_no_default_password(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Sarathee IMS')->assertSee('sarathee-logo.png', false);

        $this->artisan('inventory:create-admin', [
            '--name' => 'Floor Admin',
            '--email' => 'admin@example.com',
            '--password' => 'correct-horse',
        ])->assertSuccessful();

        $this->assertDatabaseCount('users', 1);
        $this->post(route('login'), [
            'email' => 'admin@example.com',
            'password' => 'correct-horse',
        ])->assertRedirect(route('dashboard'));
    }
}
