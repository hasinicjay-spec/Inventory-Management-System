<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use SimpleXMLElement;
use ZipArchive;

class SpreadsheetTable
{
    /**
     * @return list<list<string>>
     */
    public function read(string $path, string $extension): array
    {
        return match (strtolower($extension)) {
            'csv', 'txt' => $this->readDelimited($path),
            'xlsx' => $this->readXlsx($path),
            default => throw new InventoryException('Upload an Excel workbook (.xlsx) or a CSV file. In Excel, use Save As if the file is the older .xls kind.'),
        };
    }

    /**
     * @return list<list<string>>
     */
    private function readDelimited(string $path): array
    {
        $raw = file_get_contents($path);

        if ($raw === false || $raw === '') {
            throw new InventoryException('That file is empty.');
        }

        if (str_starts_with($raw, "\xFF\xFE") || str_starts_with($raw, "\xFE\xFF")) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'UTF-16');
        }

        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;
        $firstLine = strtok($raw, "\r\n") ?: '';
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new InventoryException('That file could not be read.');
        }

        fwrite($handle, $raw);
        rewind($handle);

        $rows = [];

        while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
            if ($row === [null]) {
                $rows[] = [];

                continue;
            }

            $rows[] = array_map(fn ($cell): string => $this->plain((string) $cell), $row);
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @return list<list<string>>
     */
    private function readXlsx(string $path): array
    {
        $zip = new ZipArchive;

        if ($zip->open($path) !== true) {
            throw new InventoryException('That Excel file could not be read. Save it as .xlsx and try again.');
        }

        try {
            $sheetName = $this->firstSheetName($zip);
            $sheet = $zip->getFromName($sheetName);
            $shared = $zip->getFromName('xl/sharedStrings.xml');

            if ($sheet === false) {
                throw new InventoryException('That Excel file has no sheet to read.');
            }

            if (strlen($sheet) > 3_000_000 || ($shared !== false && strlen($shared) > 3_000_000)) {
                throw new InventoryException('That spreadsheet is too large. Split it into files of about 2,000 items.');
            }

            return $this->sheetRows($sheet, $shared === false ? [] : $this->sharedStrings($shared));
        } finally {
            $zip->close();
        }
    }

    private function firstSheetName(ZipArchive $zip): string
    {
        $workbook = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');

        if ($workbook === false || $rels === false) {
            throw new InventoryException('That Excel file could not be read. Save it as .xlsx and try again.');
        }

        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $office = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006/relationships';
        $sheet = $this->xml($workbook)->children($main)->sheets->sheet[0] ?? null;

        if ($sheet === null) {
            throw new InventoryException('The workbook has no sheet.');
        }

        $id = (string) $sheet->attributes($office)['id'];

        foreach ($this->xml($rels)->children($package)->Relationship as $relationship) {
            $attributes = $relationship->attributes();

            if ((string) $attributes['Id'] !== $id) {
                continue;
            }

            $target = ltrim((string) $attributes['Target'], '/');

            if (! str_starts_with($target, 'xl/')) {
                $target = 'xl/'.$target;
            }

            if (str_contains($target, '..') || ! str_starts_with($target, 'xl/worksheets/')) {
                throw new InventoryException('That Excel file could not be read. Save it as .xlsx and try again.');
            }

            return $target;
        }

        throw new InventoryException('That Excel file could not be read. Save it as .xlsx and try again.');
    }

    /**
     * @return list<string>
     */
    private function sharedStrings(string $xml): array
    {
        $strings = [];

        foreach ($this->xml($xml)->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main')->si as $item) {
            $strings[] = $this->plain($this->textValue($item));
        }

        return $strings;
    }

    /**
     * @param  list<string>  $shared
     * @return list<list<string>>
     */
    private function sheetRows(string $xml, array $shared): array
    {
        $parsed = [];
        $highest = 0;

        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';

        foreach ($this->xml($xml)->children($main)->sheetData->row as $row) {
            $number = (int) $row->attributes()['r'];

            if ($number < 1 || $number > 5000) {
                continue;
            }

            $cells = [];

            foreach ($row->children($main)->c as $cell) {
                $cells[$this->columnIndex((string) $cell->attributes()['r'])] = $this->cellValue($cell, $shared);
            }

            if ($cells === []) {
                $parsed[$number] = [];
            } else {
                $width = max(array_keys($cells)) + 1;
                $line = array_fill(0, $width, '');

                foreach ($cells as $index => $value) {
                    $line[$index] = $value;
                }

                $parsed[$number] = $line;
            }

            $highest = max($highest, $number);
        }

        $rows = [];

        for ($number = 1; $number <= $highest; $number++) {
            $rows[] = $parsed[$number] ?? [];
        }

        return $rows;
    }

    /**
     * @param  list<string>  $shared
     */
    private function cellValue(SimpleXMLElement $cell, array $shared): string
    {
        $type = (string) $cell->attributes()['t'];
        $children = $cell->children('http://schemas.openxmlformats.org/spreadsheetml/2006/main');

        $value = match ($type) {
            's' => $shared[(int) $children->v] ?? '',
            'inlineStr' => $this->textValue($children->is),
            'b' => ((string) $children->v) === '1' ? '1' : '0',
            'e' => '',
            default => (string) $children->v,
        };

        if (preg_match('/^(\d+)\.0+$/', $value, $matches) === 1 && strlen($matches[1]) < 15) {
            $value = $matches[1];
        }

        return $this->plain($value);
    }

    private function textValue(SimpleXMLElement $node): string
    {
        $main = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $children = $node->children($main);

        if (isset($children->t)) {
            return (string) $children->t;
        }

        $text = '';

        foreach ($children->r as $run) {
            $text .= (string) $run->children($main)->t;
        }

        return $text;
    }

    private function columnIndex(string $reference): int
    {
        preg_match('/^[A-Z]+/', strtoupper($reference), $matches);
        $index = 0;

        foreach (str_split($matches[0] ?? 'A') as $letter) {
            $index = ($index * 26) + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function xml(string $xml): SimpleXMLElement
    {
        $parsed = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);

        if ($parsed === false) {
            throw new InventoryException('That Excel file could not be read. Save it as .xlsx and try again.');
        }

        return $parsed;
    }

    private function plain(string $value): string
    {
        $value = str_replace("\u{00A0}", ' ', $value);

        return trim($value);
    }
}
