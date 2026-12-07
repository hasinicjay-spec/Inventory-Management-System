<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RunsInventory;
use App\Models\Location;
use App\Models\RackMove;
use App\Models\Sku;
use App\Services\Inventory\LocationAccess;
use App\Services\Inventory\ProductCatalog;
use App\Services\Inventory\RackMoveService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RackMoveController extends Controller
{
    use RunsInventory;

    public function index(Request $request, LocationAccess $access): View
    {
        $moves = $access->scopeLocations(RackMove::query()->with(['location', 'fromRack', 'toRack']), $request->user())
            ->latest()
            ->paginate(20);

        $locations = Location::query()->with('racks')->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (Location $location): bool => $access->allows($request->user(), $location->id));

        return view('moves.index', compact('moves', 'locations'));
    }

    public function store(Request $request, RackMoveService $moves): RedirectResponse
    {
        $data = $request->validate([
            'location_id' => ['required', 'integer'],
            'from_rack_id' => ['required', 'integer'],
            'to_rack_id' => ['required', 'integer'],
        ]);

        return $this->guard(function () use ($request, $moves, $data): RedirectResponse {
            $move = $moves->start($request->user(), (int) $data['location_id'], (int) $data['from_rack_id'], (int) $data['to_rack_id']);

            return redirect()->route('moves.show', $move);
        });
    }

    public function show(Request $request, RackMove $move, LocationAccess $access, ProductCatalog $catalog): View
    {
        $access->authorize($request->user(), $move->location_id);
        $move->load(['lines.sku', 'location', 'fromRack', 'toRack', 'user', 'poster']);

        return view('moves.show', [
            'move' => $move,
            'groups' => $move->lines->groupBy('scan_group'),
            'matches' => $catalog->search($request->string('find')->toString()),
            'token' => $this->token('idempotency.move.'.$move->id),
            'total' => (int) $move->lines->sum('pieces'),
        ]);
    }

    public function scan(Request $request, RackMove $move, RackMoveService $moves): RedirectResponse
    {
        if ($request->filled('sku_id')) {
            $sku = Sku::query()->findOrFail($request->integer('sku_id'));
            $request->merge(['barcode' => $sku->unit_barcode]);
        }

        $data = $request->validate([
            'barcode' => ['required', 'string', 'max:180'],
            'pack_count' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ]);

        return $this->guard(function () use ($request, $move, $moves, $data): RedirectResponse {
            $result = $moves->scan($move, $data['barcode'], (int) ($data['pack_count'] ?? 1), $request->user());

            return back()->with('last_scan', $result);
        });
    }

    public function destroyScan(Request $request, RackMove $move, string $scanGroup, RackMoveService $moves): RedirectResponse
    {
        return $this->guard(function () use ($request, $move, $scanGroup, $moves): RedirectResponse {
            $moves->removeScan($move, $scanGroup, $request->user());

            return back()->with('status', 'Scan removed.');
        });
    }

    public function post(Request $request, RackMove $move, RackMoveService $moves): RedirectResponse
    {
        $data = $request->validate(['idempotency_key' => ['required', 'string', 'max:64']]);

        return $this->guard(function () use ($request, $move, $moves, $data): RedirectResponse {
            $result = $moves->post($move, $request->user(), $data['idempotency_key']);

            return $this->posted($result, 'idempotency.move.'.$move->id, 'Rack move '.$result->document->number.' posted.', 'moves.show');
        });
    }
}
