<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RunsInventory;
use App\Models\Assortment;
use App\Models\BarcodeAlias;
use App\Models\PackDefinition;
use App\Models\Sku;
use App\Services\Inventory\BarcodeDirectory;
use App\Services\Inventory\ProductCatalog;
use App\Services\Inventory\SkuSpreadsheetImporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class ProductController extends Controller
{
    use RunsInventory;

    public function index(Request $request): View
    {
        $q = trim($request->string('q')->toString());
        $skus = Sku::query()->with(['packs', 'aliases'])->orderBy('style_number')->orderBy('colour')->orderBy('size');

        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $skus->where(function ($query) use ($q, $like): void {
                $query->where('style_number', 'like', $like)
                    ->orWhere('colour', 'like', $like)
                    ->orWhere('size', 'like', $like)
                    ->orWhere('unit_barcode', $q);
            });
        }

        return view('products.index', [
            'skus' => $skus->paginate(30)->withQueryString(),
            'assortments' => Assortment::query()->with('components.sku')->latest()->limit(20)->get(),
            'allSkus' => Sku::query()->where('is_active', true)->orderBy('style_number')->limit(400)->get(),
            'q' => $q,
        ]);
    }

    public function template(SkuSpreadsheetImporter $importer): Response
    {
        return response($importer->template(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="sarathee-items.csv"',
        ]);
    }

    public function import(Request $request, SkuSpreadsheetImporter $importer): RedirectResponse
    {
        $request->validate([
            'sheet' => ['required', 'file', 'max:2048'],
        ], [
            'sheet.required' => 'Choose an Excel or CSV file.',
            'sheet.max' => 'That file is larger than 2 MB. Split it and upload again.',
        ]);

        $file = $request->file('sheet');
        $extension = strtolower($file?->getClientOriginalExtension() ?: $file?->extension() ?: '');

        return $this->guard(function () use ($importer, $file, $extension): RedirectResponse {
            $result = $importer->import($file->getRealPath(), $extension);
            $summary = $importer->summary($result);
            $tone = $result['created'] === 0 && $result['updated'] === 0 && $result['errors'] !== []
                ? 'error'
                : 'status';

            return back()->with($tone, $summary)->with('import_report', $result);
        });
    }

    public function store(Request $request, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate([
            'style_number' => ['required', 'string', 'max:40'],
            'colour' => ['required', 'string', 'max:60'],
            'size' => ['required', 'string', 'max:20'],
            'unit_barcode' => ['nullable', 'string', 'max:64'],
            'generate_barcode' => ['nullable', 'boolean'],
            'pack_sizes' => ['nullable', 'array'],
            'pack_sizes.*' => ['integer', 'min:2', 'max:999'],
            'custom_pack_size' => ['nullable', 'integer', 'min:2', 'max:999'],
        ]);

        return $this->guard(function () use ($catalog, $data): RedirectResponse {
            $barcode = $data['generate_barcode'] ?? false
                ? $catalog->nextUnitBarcode()
                : (string) ($data['unit_barcode'] ?? '');

            $sizes = array_map('intval', $data['pack_sizes'] ?? []);

            if (! empty($data['custom_pack_size'])) {
                $sizes[] = (int) $data['custom_pack_size'];
            }

            $sku = $catalog->createSku([
                'style_number' => $data['style_number'],
                'colour' => $data['colour'],
                'size' => $data['size'],
                'unit_barcode' => $barcode,
            ], $sizes);

            return redirect()->route('products.edit', $sku)->with('status', 'SKU '.$sku->unit_barcode.' saved.');
        });
    }

    public function edit(Sku $sku): View
    {
        $sku->load(['aliases', 'packs']);

        return view('products.edit', compact('sku'));
    }

    public function update(Request $request, Sku $sku): RedirectResponse
    {
        $data = $request->validate([
            'style_number' => ['required', 'string', 'max:40'],
            'colour' => ['required', 'string', 'max:60'],
            'size' => ['required', 'string', 'max:20'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $sku->fill([
            'style_number' => trim($data['style_number']),
            'colour' => trim($data['colour']),
            'size' => trim($data['size']),
            'is_active' => $request->boolean('is_active'),
        ])->save();

        return back()->with('status', 'Product updated. The unit barcode stays the same.');
    }

    public function storeAlias(Request $request, Sku $sku, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate(['barcode' => ['required', 'string', 'max:64']]);

        return $this->guard(function () use ($sku, $catalog, $data): RedirectResponse {
            $catalog->addAlias($sku, $data['barcode']);

            return back()->with('status', 'Factory barcode saved with leading zeroes intact.');
        });
    }

    public function destroyAlias(Sku $sku, BarcodeAlias $alias): RedirectResponse
    {
        abort_unless($alias->sku_id === $sku->id, 404);
        app(BarcodeDirectory::class)->forget($alias->barcode);
        $alias->delete();

        return back()->with('status', 'Factory barcode removed.');
    }

    public function storePack(Request $request, Sku $sku, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate(['pack_size' => ['required', 'integer', 'min:2', 'max:999']]);

        return $this->guard(function () use ($sku, $catalog, $data): RedirectResponse {
            $pack = $catalog->addPack($sku, (int) $data['pack_size']);

            return back()->with('status', 'Pack '.$pack->barcode.' is ready to scan.');
        });
    }

    public function destroyPack(Sku $sku, PackDefinition $pack): RedirectResponse
    {
        abort_unless($pack->sku_id === $sku->id, 404);
        $pack->is_active = false;
        $pack->save();

        return back()->with('status', 'Pack deactivated. Existing history is unchanged.');
    }

    public function storeAssortment(Request $request, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:80'],
            'sku_id' => ['required', 'array', 'min:2'],
            'sku_id.*' => ['nullable', 'integer', 'exists:skus,id'],
            'quantity' => ['required', 'array'],
            'quantity.*' => ['nullable', 'integer', 'min:1'],
        ]);

        return $this->guard(function () use ($catalog, $data): RedirectResponse {
            $components = [];

            foreach ($data['sku_id'] as $index => $skuId) {
                if (! $skuId) {
                    continue;
                }

                $components[] = [
                    'sku' => Sku::query()->findOrFail($skuId),
                    'quantity' => (int) ($data['quantity'][$index] ?? 0),
                ];
            }

            $assortment = $catalog->saveAssortment($components, $data['name'] ?? null);

            return back()->with('status', 'Assortment '.$assortment->barcode.' saved. The same contents keep this code.');
        });
    }
}
