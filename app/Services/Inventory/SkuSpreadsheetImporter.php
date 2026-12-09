<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use App\Models\BarcodeAlias;
use App\Models\Sku;

class SkuSpreadsheetImporter
{
    public function __construct(
        private readonly SpreadsheetTable $tables,
        private readonly ProductCatalog $catalog,
    ) {}

    /**
     * @return array{created: int, skipped: int, updated: int, errors: list<string>}
     */
    public function import(string $path, string $extension): array
    {
        $rows = $this->tables->read($path, $extension);
        $headerAt = null;
        $columns = null;

        foreach ($rows as $index => $row) {
            if ($index > 15) {
                break;
            }

            $mapped = $this->mapHeaders($row);

            if ($mapped !== null) {
                $headerAt = $index;
                $columns = $mapped;
                break;
            }
        }

        if ($columns === null || $headerAt === null) {
            throw new InventoryException('The first row needs style number, colour, and size. Download the template if the column names are different.');
        }

        $result = ['created' => 0, 'skipped' => 0, 'updated' => 0, 'errors' => []];
        $dataRows = 0;

        foreach (array_slice($rows, $headerAt + 1, null, true) as $index => $row) {
            $line = $index + 1;
            $style = $this->cell($row, $columns['style']);
            $colour = $this->cell($row, $columns['colour']);
            $size = $this->cell($row, $columns['size']);

            if ($style === '' && $colour === '' && $size === '') {
                continue;
            }

            $dataRows++;

            if ($dataRows > 2000) {
                $result['errors'][] = 'Stopped after 2,000 items. Split the rest into another file.';
                break;
            }

            if ($style === '' || $colour === '' || $size === '') {
                $this->addError($result, "Row {$line} needs a style number, colour, and size.");

                continue;
            }

            if (strlen($style) > 40 || strlen($colour) > 60 || strlen($size) > 20) {
                $this->addError($result, "Row {$line} has a style, colour, or size that is too long.");

                continue;
            }

            try {
                $this->storeRow($result, $line, $style, $colour, $size, $row, $columns);
            } catch (InventoryException $exception) {
                $this->addError($result, "Row {$line}: {$exception->getMessage()}");
            }
        }

        if ($dataRows === 0) {
            throw new InventoryException('The file has column names but no items. Add one row for each style, colour, and size.');
        }

        return $result;
    }

    public function template(): string
    {
        return "\xEF\xBB\xBF"."style number,colour,size,unit barcode,factory barcode,packs\n";
    }

    /**
     * @param  array{created: int, skipped: int, updated: int, errors: list<string>}  $result
     */
    public function summary(array $result): string
    {
        $parts = ["Added {$result['created']} ".($result['created'] === 1 ? 'item' : 'items').'.'];

        if ($result['skipped'] > 0) {
            $parts[] = "{$result['skipped']} ".($result['skipped'] === 1 ? 'was' : 'were').' already in the list.';
        }

        if ($result['updated'] > 0) {
            $parts[] = "Updated {$result['updated']} ".($result['updated'] === 1 ? 'item that was' : 'items that were').' already there.';
        }

        $problems = count($result['errors']);

        if ($problems > 0) {
            $parts[] = "{$problems} ".($problems === 1 ? 'row needs' : 'rows need').' a correction.';
        }

        return implode(' ', $parts);
    }

    /**
     * @param  array{style: int, colour: int, barcode: ?int, factory: ?int, packs: ?int}  $columns
     * @param  array{created: int, skipped: int, updated: int, errors: list<string>}  $result
     * @param  list<string>  $row
     */
    private function storeRow(array &$result, int $line, string $style, string $colour, string $size, array $row, array $columns): void
    {
        $barcode = $this->cell($row, $columns['barcode']);
        $factory = $this->cell($row, $columns['factory']);
        $packs = $this->packSizes($this->cell($row, $columns['packs']));
        $existing = Sku::query()
            ->where('style_number', $style)
            ->where('colour', $colour)
            ->where('size', $size)
            ->first();

        if ($existing) {
            if ($barcode !== '' && $barcode !== $existing->unit_barcode) {
                $this->addError($result, "Row {$line} is already saved as {$existing->unit_barcode}. The unit barcode was left as it is.");
            }

            $changed = false;

            if ($this->attachAlias($existing, $factory)) {
                $changed = true;
            }

            foreach ($packs as $packSize) {
                $before = $existing->packs()->where('pack_size', $packSize)->exists();
                $this->catalog->addPack($existing, $packSize);
                $changed = $changed || ! $before;
            }

            if ($changed) {
                $result['updated']++;
            } else {
                $result['skipped']++;
            }

            return;
        }

        $sku = $this->catalog->createSku([
            'style_number' => $style,
            'colour' => $colour,
            'size' => $size,
            'unit_barcode' => $barcode !== '' ? $barcode : $this->catalog->nextUnitBarcode(),
        ], $packs);

        $result['created']++;
        $this->attachAlias($sku, $factory);
    }

    private function attachAlias(Sku $sku, string $factory): bool
    {
        if ($factory === '') {
            return false;
        }

        $alias = BarcodeAlias::query()->where('barcode', $factory)->first();

        if ($alias?->sku_id === $sku->id) {
            return false;
        }

        $this->catalog->addAlias($sku, $factory);

        return true;
    }

    /**
     * @param  list<string>  $row
     * @return array{style: int, colour: int, size: int, barcode: ?int, factory: ?int, packs: ?int}|null
     */
    private function mapHeaders(array $row): ?array
    {
        $headers = [];

        foreach ($row as $index => $header) {
            $key = strtolower(trim(preg_replace('/[\s_]+/', ' ', $header) ?? ''));

            if ($key !== '') {
                $headers[$key] = $index;
            }
        }

        $style = $this->header($headers, ['style number', 'style no', 'style #', 'style code', 'style', 'stylenumber']);
        $colour = $this->header($headers, ['colour', 'color', 'colour name', 'color name']);
        $size = $this->header($headers, ['size', 'sizes']);

        if ($style === null || $colour === null || $size === null) {
            return null;
        }

        return [
            'style' => $style,
            'colour' => $colour,
            'size' => $size,
            'barcode' => $this->header($headers, ['unit barcode', 'unit code', 'barcode', 'sku barcode']),
            'factory' => $this->header($headers, ['factory barcode', 'factory code', 'supplier barcode', 'alias']),
            'packs' => $this->header($headers, ['packs', 'pack sizes', 'pack size', 'pack']),
        ];
    }

    /**
     * @param  array<string, int>  $headers
     * @param  list<string>  $names
     */
    private function header(array $headers, array $names): ?int
    {
        foreach ($names as $name) {
            if (array_key_exists($name, $headers)) {
                return $headers[$name];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $row
     */
    private function cell(array $row, ?int $index): string
    {
        if ($index === null) {
            return '';
        }

        return trim((string) ($row[$index] ?? ''));
    }

    /**
     * @return list<int>
     */
    private function packSizes(string $value): array
    {
        if ($value === '') {
            return [];
        }

        $sizes = [];

        foreach (preg_split('/\D+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $size) {
            $number = (int) $size;

            if ($number >= 2 && $number <= 999) {
                $sizes[] = $number;
            }
        }

        return array_values(array_unique($sizes));
    }

    /**
     * @param  array{created: int, skipped: int, updated: int, errors: list<string>}  $result
     */
    private function addError(array &$result, string $message): void
    {
        if (count($result['errors']) < 30) {
            $result['errors'][] = $message;
        }
    }
}
