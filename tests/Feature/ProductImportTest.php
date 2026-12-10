<?php

namespace Tests\Feature;

use App\Models\PackDefinition;
use App\Models\Sku;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\InventoryTestCase;
use ZipArchive;

class ProductImportTest extends InventoryTestCase
{
    public function test_csv_upload_keeps_leading_zeroes_and_assigns_a_blank_barcode(): void
    {
        $csv = <<<'CSV'
style number,color,size,unit barcode,factory barcode,packs
246,Dark Blue,32,U004812,007812,"6,12"
246,Dark Blue,34,,,
,Indigo,30,,,
CSV;

        $this->actingAs($this->admin())
            ->from(route('products.index'))
            ->post(route('products.import'), ['sheet' => $this->upload($csv, 'items.csv', 'text/csv')])
            ->assertRedirect(route('products.index'));

        $first = Sku::query()->where('size', '32')->firstOrFail();
        $this->assertSame('U004812', $first->unit_barcode);
        $this->assertSame('007812', $first->aliases()->value('barcode'));
        $this->assertSame(['U004812-P6', 'U004812-P12'], $first->packs()->orderBy('pack_size')->pluck('barcode')->all());

        $second = Sku::query()->where('size', '34')->firstOrFail();
        $this->assertSame('U000001', $second->unit_barcode);
        $this->assertSame(2, Sku::query()->count());
    }

    public function test_uploading_the_same_sheet_again_does_not_create_duplicates(): void
    {
        $csv = "style number,colour,size\n246,Dark Blue,32\n";
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('products.import'), [
            'sheet' => $this->upload($csv, 'items.csv', 'text/csv'),
        ])->assertRedirect();

        $this->actingAs($admin)->post(route('products.import'), [
            'sheet' => $this->upload($csv, 'items.csv', 'text/csv'),
        ])->assertRedirect();

        $this->assertSame(1, Sku::query()->count());
    }

    public function test_xlsx_upload_reads_text_cells_and_skips_a_bad_row(): void
    {
        $path = $this->xlsx([
            ['Style Number', 'Colour', 'Size', 'Unit barcode'],
            ['100', 'Black', '30', '007812'],
            ['100', 'Black', ''],
            ['100', 'Black', '32', ''],
        ]);

        $response = $this->actingAs($this->admin())
            ->from(route('products.index'))
            ->post(route('products.import'), [
                'sheet' => new UploadedFile($path, 'items.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true),
            ]);

        $response->assertRedirect(route('products.index'));
        $report = $response->getSession()->get('import_report');
        $this->assertIsArray($report, (string) $response->getSession()->get('error'));
        $this->assertSame(2, $report['created']);
        $this->assertCount(1, $report['errors']);

        $this->assertSame('007812', Sku::query()->where('size', '30')->value('unit_barcode'));
        $this->assertSame('U000001', Sku::query()->where('size', '32')->value('unit_barcode'));
    }

    public function test_store_staff_cannot_import_products(): void
    {
        $this->actingAs($this->staff(User::Store, 'S1'))
            ->post(route('products.import'), [
                'sheet' => $this->upload("style,colour,size\n1,Blue,32\n", 'items.csv', 'text/csv'),
            ])
            ->assertForbidden();

        $this->assertSame(0, Sku::query()->count());
        $this->assertSame(0, PackDefinition::query()->count());
    }

    public function test_template_is_a_csv_an_admin_can_download(): void
    {
        $response = $this->actingAs($this->admin())->get(route('products.template'));

        $response->assertOk();
        $this->assertStringContainsString('style number,colour,size', $response->getContent());
    }

    private function upload(string $contents, string $name, string $mime): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'sheet');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, $mime, null, true);
    }

    /**
     * @param  list<list<string>>  $rows
     */
    private function xlsx(array $rows): string
    {
        $strings = [];
        $index = [];
        $sheetRows = '';

        foreach ($rows as $rowNumber => $row) {
            $cells = '';

            foreach ($row as $column => $value) {
                if (! array_key_exists($value, $index)) {
                    $index[$value] = count($strings);
                    $strings[] = htmlspecialchars($value, ENT_XML1);
                }

                $letter = chr(65 + $column);
                $cells .= '<c r="'.$letter.($rowNumber + 1).'" t="s"><v>'.$index[$value].'</v></c>';
            }

            $sheetRows .= '<row r="'.($rowNumber + 1).'">'.$cells.'</row>';
        }

        $shared = '';

        foreach ($strings as $value) {
            $shared .= '<si><t>'.$value.'</t></si>';
        }

        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/sharedStrings.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sharedStrings+xml"/></Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Items" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/sharedStrings" Target="sharedStrings.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0" encoding="UTF-8"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'.$shared.'</sst>');
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$sheetRows.'</sheetData></worksheet>');
        $zip->close();

        return $path;
    }
}
