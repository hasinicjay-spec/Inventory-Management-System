<?php

namespace App\Http\Controllers;

use App\Models\Rack;
use App\Models\Sku;
use App\Services\Inventory\LocationAccess;
use App\Services\Inventory\ProductCatalog;
use App\Support\WarehouseLayout;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LabelController extends Controller
{
    public function create(Request $request, LocationAccess $access): View
    {
        $ids = $access->ids($request->user());

        return view('labels.create', [
            'skus' => Sku::query()->where('is_active', true)->orderBy('style_number')->orderBy('colour')->orderBy('size')->limit(400)->get(),
            'racks' => Rack::query()->with('location')
                ->where('is_active', true)
                ->when($ids !== null, fn ($query) => $query->whereIn('location_id', $ids === [] ? [-1] : $ids))
                ->orderBy('code')
                ->get(),
        ]);
    }

    public function printAisle(Request $request, LocationAccess $access): View
    {
        $data = $request->validate([
            'aisle' => ['required', 'integer', 'between:1,4'],
        ]);

        $codes = collect(WarehouseLayout::slots())
            ->where('aisle', (int) $data['aisle'])
            ->pluck('code');

        $racks = Rack::query()->with('location')->whereIn('code', $codes)->orderBy('code')->get();
        abort_if($racks->isEmpty(), 404);
        $access->authorize($request->user(), $racks->first()->location_id);

        $labels = $racks->map(fn (Rack $rack): array => [
            'code' => $rack->code,
            'title' => $rack->name,
            'lines' => ['Scan this slot', $rack->code],
        ])->all();

        return view('labels.print', [
            'labels' => $labels,
            'format' => 'sheet',
            'columns' => 3,
            'width' => 50,
            'height' => 30,
        ]);
    }

    public function print(Request $request, LocationAccess $access, ProductCatalog $catalog): View
    {
        $data = $request->validate([
            'sku_ids' => ['nullable', 'array', 'max:200'],
            'sku_ids.*' => ['integer'],
            'rack_ids' => ['nullable', 'array', 'max:120'],
            'rack_ids.*' => ['integer'],
            'copies' => ['required', 'integer', 'min:1', 'max:20'],
            'format' => ['required', 'in:sheet,thermal'],
            'columns' => ['nullable', 'integer', 'min:1', 'max:4'],
            'width_mm' => ['nullable', 'integer', 'min:25', 'max:110'],
            'height_mm' => ['nullable', 'integer', 'min:15', 'max:150'],
        ]);

        $labels = [];

        foreach (Sku::query()->whereIn('id', $data['sku_ids'] ?? [])->orderBy('style_number')->orderBy('colour')->orderBy('size')->get() as $sku) {
            $pack = $sku->packs()->where('pack_size', 12)->first();

            if (! $pack) {
                $pack = $catalog->addPack($sku, 12);
            } elseif (! $pack->is_active) {
                $pack->is_active = true;
                $pack->save();
            }

            $labels[] = [
                'code' => $pack->barcode,
                'title' => $sku->style_number,
                'lines' => [$sku->colour, 'Size '.$sku->size, '1 dozen'],
            ];
        }

        foreach (Rack::query()->with('location')->whereIn('id', $data['rack_ids'] ?? [])->orderBy('code')->get() as $rack) {
            $access->authorize($request->user(), $rack->location_id);
            $labels[] = [
                'code' => $rack->code,
                'title' => $rack->location->name,
                'lines' => [$rack->name ?: 'Slot', $rack->code],
            ];
        }

        $copies = (int) $data['copies'];
        $sheet = [];

        foreach ($labels as $label) {
            for ($i = 0; $i < $copies; $i++) {
                $sheet[] = $label;
            }
        }

        abort_if($labels === [], 422, 'Choose at least one label.');
        abort_if(count($sheet) > 400, 422, 'Too many labels in one batch.');

        return view('labels.print', [
            'labels' => $sheet,
            'format' => $data['format'],
            'columns' => (int) ($data['columns'] ?? 3),
            'width' => (int) ($data['width_mm'] ?? 50),
            'height' => (int) ($data['height_mm'] ?? 30),
        ]);
    }
}
