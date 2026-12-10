<?php

namespace App\Http\Controllers;

use App\Models\Location;
use App\Models\PackDefinition;
use App\Models\Rack;
use App\Models\Sku;
use App\Services\Inventory\LocationAccess;
use App\Support\WarehouseLayout;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LabelController extends Controller
{
    public function create(Request $request, LocationAccess $access): View
    {
        $ids = $access->ids($request->user());

        return view('labels.create', [
            'skus' => Sku::query()->where('is_active', true)->orderBy('style_number')->limit(400)->get(),
            'packs' => PackDefinition::query()->with('sku')->where('is_active', true)->orderBy('barcode')->limit(400)->get(),
            'racks' => Rack::query()->with('location')
                ->where('is_active', true)
                ->when($ids !== null, fn ($query) => $query->whereIn('location_id', $ids === [] ? [-1] : $ids))
                ->orderBy('code')
                ->get(),
            'locations' => Location::query()->orderBy('name')->get(),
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

    public function print(Request $request, LocationAccess $access): View
    {
        $data = $request->validate([
            'kind' => ['required', 'in:unit,pack,rack'],
            'unit_ids' => ['nullable', 'array', 'max:80'],
            'unit_ids.*' => ['integer'],
            'pack_ids' => ['nullable', 'array', 'max:80'],
            'pack_ids.*' => ['integer'],
            'rack_ids' => ['nullable', 'array', 'max:80'],
            'rack_ids.*' => ['integer'],
            'copies' => ['required', 'integer', 'min:1', 'max:80'],
            'format' => ['required', 'in:sheet,thermal'],
            'columns' => ['nullable', 'integer', 'min:1', 'max:4'],
            'width_mm' => ['nullable', 'integer', 'min:25', 'max:110'],
            'height_mm' => ['nullable', 'integer', 'min:15', 'max:150'],
        ]);

        $labels = [];

        if ($data['kind'] === 'unit') {
            foreach (Sku::query()->whereIn('id', $data['unit_ids'] ?? [])->get() as $sku) {
                $labels[] = [
                    'code' => $sku->unit_barcode,
                    'title' => $sku->style_number,
                    'lines' => [$sku->colour, 'Size '.$sku->size, '1 piece'],
                ];
            }
        }

        if ($data['kind'] === 'pack') {
            foreach (PackDefinition::query()->with('sku')->whereIn('id', $data['pack_ids'] ?? [])->get() as $pack) {
                $labels[] = [
                    'code' => $pack->barcode,
                    'title' => $pack->sku->style_number,
                    'lines' => [$pack->sku->colour, 'Size '.$pack->sku->size, $pack->pack_size.' pieces per pack'],
                ];
            }
        }

        if ($data['kind'] === 'rack') {
            foreach (Rack::query()->with('location')->whereIn('id', $data['rack_ids'] ?? [])->get() as $rack) {
                $access->authorize($request->user(), $rack->location_id);
                $labels[] = [
                    'code' => $rack->code,
                    'title' => $rack->location->name,
                    'lines' => [$rack->code, $rack->name ?: 'Rack'],
                ];
            }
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
