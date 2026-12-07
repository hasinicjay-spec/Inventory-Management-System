<?php

namespace App\Services\Inventory;

use App\Models\Assortment;
use App\Models\BarcodeAlias;
use App\Models\BarcodeRegistry;
use App\Models\GoodsReceipt;
use App\Models\PackDefinition;
use App\Models\Rack;
use App\Models\Sku;
use App\Models\Transfer;

class BarcodeResolver
{
    public function resolve(string $raw): ?ResolvedScan
    {
        $barcode = trim($raw);

        if ($barcode === '') {
            return null;
        }

        $entry = BarcodeRegistry::query()->find($barcode);

        if (! $entry) {
            return null;
        }

        return match ($entry->kind) {
            'unit' => $this->unit(Sku::query()->find($entry->owner_id), $barcode, 'unit'),
            'alias' => $this->alias($entry->owner_id, $barcode),
            'pack' => $this->pack($entry->owner_id, $barcode),
            'assortment' => $this->assortment($entry->owner_id, $barcode),
            'rack' => $this->rack($entry->owner_id, $barcode),
            'document' => $this->document($entry->owner_type, (int) $entry->owner_id, $barcode),
            default => null,
        };
    }

    private function unit(?Sku $sku, string $barcode, string $packType): ResolvedScan
    {
        return new ResolvedScan(
            kind: $packType === 'alias' ? 'alias' : 'unit',
            barcode: $barcode,
            active: (bool) $sku?->is_active,
            sku: $sku,
            components: $sku ? [['sku' => $sku, 'pieces' => 1]] : [],
            piecesPerScan: 1,
            packType: $packType,
        );
    }

    private function alias(int $aliasId, string $barcode): ResolvedScan
    {
        $alias = BarcodeAlias::query()->with('sku')->find($aliasId);

        return $this->unit($alias?->sku, $barcode, 'alias');
    }

    private function pack(int $packId, string $barcode): ResolvedScan
    {
        $pack = PackDefinition::query()->with('sku')->find($packId);
        $sku = $pack?->sku;

        return new ResolvedScan(
            kind: 'pack',
            barcode: $barcode,
            active: (bool) ($pack?->is_active && $sku?->is_active),
            sku: $sku,
            pack: $pack,
            components: $sku ? [['sku' => $sku, 'pieces' => (int) $pack->pack_size]] : [],
            piecesPerScan: (int) ($pack->pack_size ?? 0),
            packType: 'pack',
        );
    }

    private function assortment(int $assortmentId, string $barcode): ResolvedScan
    {
        $assortment = Assortment::query()->with('components.sku')->find($assortmentId);
        $components = [];
        $pieces = 0;
        $active = (bool) $assortment?->is_active;

        foreach ($assortment?->components ?? [] as $component) {
            if (! $component->sku || ! $component->sku->is_active) {
                $active = false;
            }

            $components[] = ['sku' => $component->sku, 'pieces' => (int) $component->quantity];
            $pieces += (int) $component->quantity;
        }

        return new ResolvedScan(
            kind: 'assortment',
            barcode: $barcode,
            active: $active && $components !== [],
            assortment: $assortment,
            components: $components,
            piecesPerScan: $pieces,
            packType: 'assortment',
        );
    }

    private function rack(int $rackId, string $barcode): ResolvedScan
    {
        $rack = Rack::query()->with('location')->find($rackId);

        return new ResolvedScan(
            kind: 'rack',
            barcode: $barcode,
            active: (bool) ($rack?->is_active && $rack?->location?->is_active),
            rack: $rack,
        );
    }

    private function document(string $ownerType, int $ownerId, string $barcode): ResolvedScan
    {
        if ($ownerType === Transfer::class) {
            return new ResolvedScan(
                kind: 'transfer',
                barcode: $barcode,
                transfer: Transfer::query()->find($ownerId),
            );
        }

        if ($ownerType === GoodsReceipt::class) {
            return new ResolvedScan(
                kind: 'goods_receipt',
                barcode: $barcode,
                goodsReceipt: GoodsReceipt::query()->find($ownerId),
            );
        }

        return new ResolvedScan(kind: 'document', barcode: $barcode, active: false);
    }
}
