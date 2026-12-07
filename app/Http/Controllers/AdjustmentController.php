<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RunsInventory;
use App\Models\Adjustment;
use App\Models\AdjustmentLine;
use App\Models\Location;
use App\Models\Sku;
use App\Services\Inventory\AdjustmentService;
use App\Services\Inventory\LocationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdjustmentController extends Controller
{
    use RunsInventory;

    public function index(Request $request, LocationAccess $access): View
    {
        abort_unless($request->user()->canAdjustStock(), 403, 'You are not allowed to adjust stock.');

        $adjustments = $access->scopeLocations(Adjustment::query()->with(['location', 'rack']), $request->user())
            ->latest()
            ->paginate(20);

        $locations = Location::query()->with('racks')->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (Location $location): bool => $access->allows($request->user(), $location->id));

        return view('adjustments.index', compact('adjustments', 'locations'));
    }

    public function store(Request $request, AdjustmentService $adjustments): RedirectResponse
    {
        $data = $request->validate([
            'location_id' => ['required', 'integer'],
            'rack_id' => ['required', 'integer'],
            'type' => ['required', 'in:opening,damage,loss,count'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        return $this->guard(function () use ($request, $adjustments, $data): RedirectResponse {
            $adjustment = $adjustments->start(
                $request->user(),
                (int) $data['location_id'],
                (int) $data['rack_id'],
                $data['type'],
                $data['reason'],
            );

            return redirect()->route('adjustments.show', $adjustment);
        });
    }

    public function show(Request $request, Adjustment $adjustment, LocationAccess $access): View
    {
        abort_unless($request->user()->canAdjustStock(), 403, 'You are not allowed to adjust stock.');
        $access->authorize($request->user(), $adjustment->location_id);
        $adjustment->load(['lines.sku', 'location', 'rack', 'user', 'poster', 'reversalOf', 'reversals']);

        return view('adjustments.show', [
            'adjustment' => $adjustment,
            'token' => $this->token('idempotency.adjustment.'.$adjustment->id),
            'skus' => Sku::query()->where('is_active', true)->orderBy('style_number')->limit(300)->get(),
        ]);
    }

    public function scan(Request $request, Adjustment $adjustment, AdjustmentService $adjustments): RedirectResponse
    {
        $data = $request->validate([
            'barcode' => ['required', 'string', 'max:180'],
            'pack_count' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ]);

        return $this->guard(function () use ($request, $adjustment, $adjustments, $data): RedirectResponse {
            $result = $adjustments->scan($adjustment, $data['barcode'], (int) ($data['pack_count'] ?? 1), $request->user());

            return back()->with('last_scan', $result);
        });
    }

    public function setCount(Request $request, Adjustment $adjustment, AdjustmentService $adjustments): RedirectResponse
    {
        $data = $request->validate([
            'sku_id' => ['required', 'integer', 'exists:skus,id'],
            'counted_quantity' => ['required', 'integer', 'min:0'],
        ]);

        return $this->guard(function () use ($request, $adjustment, $adjustments, $data): RedirectResponse {
            $adjustments->setCount($adjustment, (int) $data['sku_id'], (int) $data['counted_quantity'], $request->user());

            return back()->with('status', 'Counted quantity saved.');
        });
    }

    public function loadRack(Request $request, Adjustment $adjustment, AdjustmentService $adjustments): RedirectResponse
    {
        return $this->guard(function () use ($request, $adjustment, $adjustments): RedirectResponse {
            $adjustments->loadRack($adjustment, $request->user());

            return back()->with('status', 'On-hand quantities loaded. Change any count that differs.');
        });
    }

    public function destroyLine(Request $request, Adjustment $adjustment, AdjustmentLine $line, AdjustmentService $adjustments): RedirectResponse
    {
        return $this->guard(function () use ($request, $adjustment, $line, $adjustments): RedirectResponse {
            $adjustments->removeLine($adjustment, $line, $request->user());

            return back()->with('status', 'Line removed.');
        });
    }

    public function post(Request $request, Adjustment $adjustment, AdjustmentService $adjustments): RedirectResponse
    {
        $data = $request->validate(['idempotency_key' => ['required', 'string', 'max:64']]);

        return $this->guard(function () use ($request, $adjustment, $adjustments, $data): RedirectResponse {
            $result = $adjustments->post($adjustment, $request->user(), $data['idempotency_key']);

            return $this->posted($result, 'idempotency.adjustment.'.$adjustment->id, 'Adjustment '.$result->document->number.' posted.', 'adjustments.show');
        });
    }

    public function reverse(Request $request, Adjustment $adjustment, AdjustmentService $adjustments): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);

        return $this->guard(function () use ($request, $adjustment, $adjustments, $data): RedirectResponse {
            $result = $adjustments->reverse($adjustment, $request->user(), $data['reason'], $data['idempotency_key']);

            return redirect()
                ->route('adjustments.show', $result->document)
                ->with('status', 'Reversal '.$result->document->number.' posted and linked to the original.');
        });
    }
}
