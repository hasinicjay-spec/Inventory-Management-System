<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use App\Models\Assortment;
use App\Models\BarcodeAlias;
use App\Models\PackDefinition;
use App\Models\Sku;
use App\Support\AssortmentCoder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ProductCatalog
{
    public function __construct(
        private readonly BarcodeDirectory $directory,
        private readonly DocumentNumberer $numbers,
    ) {}

    /**
     * @param  array{style_number: string, colour: string, size: string, unit_barcode: string}  $data
     * @param  list<int>  $packSizes
     */
    public function createSku(array $data, array $packSizes = []): Sku
    {
        try {
            return DB::transaction(function () use ($data, $packSizes): Sku {
                $barcode = $this->cleanBarcode($data['unit_barcode']);
                $this->directory->assertAvailable($barcode);

                $sku = Sku::query()->create([
                    'style_number' => trim($data['style_number']),
                    'colour' => trim($data['colour']),
                    'size' => trim($data['size']),
                    'unit_barcode' => $barcode,
                    'is_active' => true,
                ]);

                $this->directory->register($barcode, 'unit', Sku::class, $sku->id);

                foreach (array_unique($packSizes) as $size) {
                    $this->addPack($sku, (int) $size);
                }

                return $sku;
            });
        } catch (QueryException $exception) {
            if (str_contains($exception->getMessage(), 'skus_style_number_colour_size_unique')) {
                throw new InventoryException('That style, colour and size already exists.');
            }

            throw $exception;
        }
    }

    public function nextUnitBarcode(): string
    {
        return DB::transaction(function (): string {
            for ($attempt = 0; $attempt < 5; $attempt++) {
                $code = 'U'.str_pad((string) $this->numbers->nextRaw('UNIT'), 6, '0', STR_PAD_LEFT);

                if ($this->directory->available($code)) {
                    return $code;
                }
            }

            throw new InventoryException('Could not assign a unit barcode. Try again.');
        });
    }

    public function addPack(Sku $sku, int $size): PackDefinition
    {
        if ($size < 2 || $size > 999) {
            throw new InventoryException('Pack size must be a whole number from 2 to 999.');
        }

        $existing = PackDefinition::query()
            ->where('sku_id', $sku->id)
            ->where('pack_size', $size)
            ->first();

        if ($existing) {
            return $existing;
        }

        $code = $sku->unit_barcode.'-P'.$size;
        $this->directory->assertAvailable($code);

        $pack = PackDefinition::query()->create([
            'sku_id' => $sku->id,
            'pack_size' => $size,
            'barcode' => $code,
            'is_active' => true,
        ]);

        $this->directory->register($code, 'pack', PackDefinition::class, $pack->id);

        return $pack;
    }

    public function addAlias(Sku $sku, string $barcode): BarcodeAlias
    {
        $barcode = $this->cleanBarcode($barcode);

        if ($barcode === $sku->unit_barcode) {
            throw new InventoryException('The factory barcode must be different from the unit barcode.');
        }

        $this->directory->assertAvailable($barcode);

        $alias = BarcodeAlias::query()->create([
            'sku_id' => $sku->id,
            'barcode' => $barcode,
            'source' => 'factory',
        ]);

        $this->directory->register($barcode, 'alias', BarcodeAlias::class, $alias->id);

        return $alias;
    }

    /**
     * @param  list<array{sku: Sku, quantity: int}>  $components
     */
    public function saveAssortment(array $components, ?string $name = null): Assortment
    {
        if (count($components) < 2) {
            throw new InventoryException('An assortment needs at least two SKUs. Use a pack for a single size.');
        }

        $seen = [];
        $pairs = [];

        foreach ($components as $component) {
            $sku = $component['sku'];
            $quantity = (int) $component['quantity'];

            if ($quantity < 1) {
                throw new InventoryException('Each assortment line needs a whole number of pieces.');
            }

            if (isset($seen[$sku->id])) {
                throw new InventoryException('List each SKU once. Combine quantities on a single line.');
            }

            $seen[$sku->id] = true;
            $pairs[] = [
                'barcode' => $sku->unit_barcode,
                'quantity' => $quantity,
                'sku' => $sku,
            ];
        }

        [$canonical, $barcode] = AssortmentCoder::derive($pairs);

        $existing = Assortment::query()->where('canonical_key', $canonical)->first();

        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($pairs, $canonical, $barcode, $name): Assortment {
            $this->directory->assertAvailable($barcode);

            $assortment = Assortment::query()->create([
                'barcode' => $barcode,
                'canonical_key' => $canonical,
                'name' => $name ? trim($name) : null,
                'is_active' => true,
            ]);

            foreach ($pairs as $pair) {
                $assortment->components()->create([
                    'sku_id' => $pair['sku']->id,
                    'quantity' => $pair['quantity'],
                ]);
            }

            $this->directory->register($barcode, 'assortment', Assortment::class, $assortment->id);

            return $assortment;
        });
    }

    public function search(string $term): Collection
    {
        $term = trim($term);

        if ($term === '') {
            return collect();
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return Sku::query()
            ->where('is_active', true)
            ->where(function ($query) use ($term, $like): void {
                $query->where('style_number', 'like', $like)
                    ->orWhere('colour', 'like', $like)
                    ->orWhere('size', 'like', $like)
                    ->orWhere('unit_barcode', $term);
            })
            ->orderBy('style_number')
            ->orderBy('colour')
            ->orderBy('size')
            ->limit(20)
            ->get();
    }

    public function cleanBarcode(string $barcode): string
    {
        $barcode = trim($barcode);

        if ($barcode === '' || preg_match('/^[!-~]+$/', $barcode) !== 1) {
            throw new InventoryException('Barcodes may use letters, digits and symbols, and leading zeroes are kept. Spaces are not allowed.');
        }

        if (strlen($barcode) > 64) {
            throw new InventoryException('That barcode is too long.');
        }

        foreach (['GRN-', 'TOG-', 'MOV-', 'ADJ-', 'AX-'] as $prefix) {
            if (str_starts_with($barcode, $prefix)) {
                throw new InventoryException("Barcodes starting with {$prefix} are reserved for documents and assortments.");
            }
        }

        return $barcode;
    }
}
