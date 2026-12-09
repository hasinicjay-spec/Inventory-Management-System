<?php

namespace Tests\Feature;

use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\Transfer;
use App\Models\User;
use Tests\InventoryTestCase;

class TransferPdfTest extends InventoryTestCase
{
    public function test_a_confirmed_tog_can_be_saved_as_a_pdf(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->post(route('products.store'), [
            'style_number' => '246',
            'colour' => 'Dark Blue',
            'size' => '32',
            'unit_barcode' => 'U004812',
        ]);

        $warehouse = Location::query()->where('code', 'WH')->firstOrFail();
        $store = Location::query()->where('code', 'S1')->firstOrFail();
        $this->post(route('receipts.store'), [
            'location_id' => $warehouse->id,
            'factory_reference' => 'DN-PDF',
        ]);
        $receipt = GoodsReceipt::query()->firstOrFail();
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'A-02-04']);
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'U004812', 'pack_count' => 2]);
        $this->post(route('receipts.post', $receipt), ['idempotency_key' => $this->key()]);

        $this->post(route('transfers.store'), [
            'source_location_id' => $warehouse->id,
            'destination_location_id' => $store->id,
        ]);
        $transfer = Transfer::query()->firstOrFail();
        $this->get(route('transfers.pdf', $transfer))->assertNotFound();

        $this->post(route('transfers.scan', $transfer), ['barcode' => 'A-02-04']);
        $this->post(route('transfers.scan', $transfer), ['barcode' => 'U004812', 'pack_count' => 2]);
        $this->post(route('transfers.post', $transfer), ['idempotency_key' => $this->key()]);
        $transfer->refresh();

        $pdf = $this->get(route('transfers.pdf', $transfer));
        $pdf->assertOk();
        $pdf->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('filename="'.$transfer->number.'.pdf"', (string) $pdf->headers->get('content-disposition'));
        $body = $pdf->getContent();
        $this->assertStringStartsWith('%PDF', $body);
        $this->assertStringContainsString($transfer->number, $body);
        $this->assertStringContainsString('Dark Blue', $body);
        $this->assertStringContainsString('Total 2 pieces', $body);

        $print = $this->get(route('transfers.print', $transfer));
        $print->assertOk();
        $print->assertSee('Save PDF');
        $print->assertSee($transfer->number);
    }

    public function test_store_staff_at_another_store_cannot_download_the_pdf(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('products.store'), [
            'style_number' => '246',
            'colour' => 'Dark Blue',
            'size' => '32',
            'unit_barcode' => 'U004812',
        ]);
        $warehouse = Location::query()->where('code', 'WH')->firstOrFail();
        $store = Location::query()->where('code', 'S1')->firstOrFail();
        $this->post(route('receipts.store'), [
            'location_id' => $warehouse->id,
            'factory_reference' => 'DN-PDF-2',
        ]);
        $receipt = GoodsReceipt::query()->firstOrFail();
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'A-02-04']);
        $this->post(route('receipts.scan', $receipt), ['barcode' => 'U004812']);
        $this->post(route('receipts.post', $receipt), ['idempotency_key' => $this->key()]);
        $this->post(route('transfers.store'), [
            'source_location_id' => $warehouse->id,
            'destination_location_id' => $store->id,
        ]);
        $transfer = Transfer::query()->firstOrFail();
        $this->post(route('transfers.scan', $transfer), ['barcode' => 'A-02-04']);
        $this->post(route('transfers.scan', $transfer), ['barcode' => 'U004812']);
        $this->post(route('transfers.post', $transfer), ['idempotency_key' => $this->key()]);

        $this->actingAs($this->staff(User::Store, 'S2'))
            ->get(route('transfers.pdf', $transfer))
            ->assertForbidden();
    }
}
