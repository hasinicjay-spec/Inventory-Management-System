<?php

namespace Tests\Feature;

use App\Models\Rack;
use App\Models\Sku;
use Tests\InventoryTestCase;

class LabelPrintTest extends InventoryTestCase
{
    public function test_selected_products_print_together_as_dozens(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        foreach (['27', '32'] as $size) {
            $this->post(route('products.store'), [
                'style_number' => '246',
                'colour' => 'Dark Blue',
                'size' => $size,
                'unit_barcode' => 'U000'.$size,
            ]);
        }

        $ids = Sku::query()->orderBy('size')->pluck('id')->all();
        $slot = Rack::query()->where('code', '1-A-01')->value('id');

        $page = $this->get(route('labels.create'));
        $page->assertOk();
        $page->assertSee('data-label-search', false);
        $page->assertSee('name="sku_ids[]"', false);
        $page->assertDontSee('1 piece');

        $print = $this->post(route('labels.print'), [
            'sku_ids' => $ids,
            'rack_ids' => [$slot],
            'copies' => 1,
            'format' => 'sheet',
            'columns' => 3,
        ]);

        $print->assertOk();
        $print->assertSee('U00027-P12');
        $print->assertSee('U00032-P12');
        $print->assertSee('1-A-01');
        $print->assertSee('1 dozen');
        $print->assertDontSee('1 piece');
    }
}
