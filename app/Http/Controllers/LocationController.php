<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RunsInventory;
use App\Models\Location;
use App\Models\Rack;
use App\Services\Inventory\BarcodeDirectory;
use App\Services\Inventory\ProductCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LocationController extends Controller
{
    use RunsInventory;

    public function index(): View
    {
        return view('locations.index', [
            'locations' => Location::query()->with(['racks' => fn ($query) => $query->orderBy('code')])->orderBy('type')->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Location $location): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $location->name = trim($data['name']);
        $location->is_active = $request->boolean('is_active');
        $location->save();

        return back()->with('status', 'Location name updated.');
    }

    public function storeRack(Request $request, Location $location, BarcodeDirectory $directory, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:80'],
            'is_default_receiving' => ['nullable', 'boolean'],
        ]);

        return $this->guard(function () use ($request, $location, $directory, $catalog, $data): RedirectResponse {
            $code = $catalog->cleanBarcode($data['code']);
            $directory->assertAvailable($code);

            if ($request->boolean('is_default_receiving')) {
                Rack::query()->where('location_id', $location->id)->update(['is_default_receiving' => false]);
            }

            $rack = Rack::query()->create([
                'location_id' => $location->id,
                'code' => $code,
                'name' => $data['name'] ? trim($data['name']) : null,
                'is_default_receiving' => $request->boolean('is_default_receiving'),
                'is_active' => true,
            ]);

            $directory->register($code, 'rack', Rack::class, $rack->id);

            return back()->with('status', 'Rack '.$rack->code.' added.');
        });
    }

    public function updateRack(Request $request, Rack $rack, BarcodeDirectory $directory, ProductCatalog $catalog): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40'],
            'name' => ['nullable', 'string', 'max:80'],
            'is_active' => ['nullable', 'boolean'],
            'is_default_receiving' => ['nullable', 'boolean'],
        ]);

        return $this->guard(function () use ($request, $rack, $directory, $catalog, $data): RedirectResponse {
            $code = $catalog->cleanBarcode($data['code']);

            if ($code !== $rack->code) {
                $directory->assertAvailable($code);
            }

            if ($request->boolean('is_default_receiving')) {
                Rack::query()->where('location_id', $rack->location_id)->whereKeyNot($rack->id)->update(['is_default_receiving' => false]);
            }

            $previous = $rack->code;
            $rack->code = $code;
            $rack->name = $data['name'] ? trim($data['name']) : null;
            $rack->is_active = $request->boolean('is_active');
            $rack->is_default_receiving = $request->boolean('is_default_receiving');
            $rack->save();

            if ($previous !== $code) {
                $directory->forget($previous);
                $directory->register($code, 'rack', Rack::class, $rack->id);
            }

            return back()->with('status', 'Rack updated.');
        });
    }
}
