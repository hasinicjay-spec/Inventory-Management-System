<?php

namespace App\Services\Inventory;

use App\Models\Assortment;
use App\Models\GoodsReceipt;
use App\Models\PackDefinition;
use App\Models\Rack;
use App\Models\Sku;
use App\Models\Transfer;

class ResolvedScan
{
    /**
     * @param  list<array{sku: Sku, pieces: int}>  $components
     */
    public function __construct(
        public string $kind,
        public string $barcode,
        public bool $active = true,
        public ?Sku $sku = null,
        public ?PackDefinition $pack = null,
        public ?Assortment $assortment = null,
        public ?Rack $rack = null,
        public ?Transfer $transfer = null,
        public ?GoodsReceipt $goodsReceipt = null,
        public array $components = [],
        public int $piecesPerScan = 0,
        public string $packType = 'unit',
    ) {}

    public function label(): string
    {
        if ($this->rack) {
            return 'Rack '.$this->rack->code;
        }

        if ($this->transfer) {
            return $this->transfer->number ?? 'Transfer';
        }

        if ($this->goodsReceipt) {
            return $this->goodsReceipt->number ?? 'Goods received note';
        }

        if ($this->assortment) {
            $parts = array_map(
                fn (array $component): string => $component['sku']->label().' × '.$component['pieces'],
                $this->components,
            );

            return 'Assortment '.implode(', ', $parts);
        }

        if ($this->sku && $this->pack) {
            return $this->sku->label().' · pack of '.$this->pack->pack_size;
        }

        if ($this->sku && $this->packType === 'alias') {
            return $this->sku->label().' · factory barcode';
        }

        if ($this->sku) {
            return $this->sku->label().' · 1 piece';
        }

        return $this->barcode;
    }
}
