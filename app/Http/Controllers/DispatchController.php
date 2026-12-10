<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RunsInventory;
use App\Models\Location;
use App\Models\Sku;
use App\Models\Transfer;
use App\Services\Inventory\DispatchService;
use App\Services\Inventory\LocationAccess;
use App\Services\Inventory\ProductCatalog;
use App\Services\Inventory\ResolutionService;
use App\Services\Inventory\TransferProgress;
use App\Support\TransferPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DispatchController extends Controller
{
    use RunsInventory;

    public function index(Request $request, LocationAccess $access): View
    {
        $user = $request->user();
        $ids = $access->ids($user);
        $transfers = Transfer::query()->with(['source', 'destination'])->latest();

        if ($ids !== null) {
            $pool = $ids === [] ? [-1] : $ids;
            $transfers->where(function ($query) use ($pool): void {
                $query->whereIn('source_location_id', $pool)->orWhereIn('destination_location_id', $pool);
            });
        }

        $locations = Location::query()->where('is_active', true)->orderBy('name')->get();

        return view('transfers.index', [
            'transfers' => $transfers->paginate(20),
            'sources' => $locations->filter(fn (Location $location): bool => $access->allows($user, $location->id)),
            'destinations' => $locations,
        ]);
    }

    public function store(Request $request, DispatchService $dispatches): RedirectResponse
    {
        $data = $request->validate([
            'source_location_id' => ['required', 'integer', 'exists:locations,id'],
            'destination_location_id' => ['required', 'integer', 'exists:locations,id'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->guard(function () use ($request, $dispatches, $data): RedirectResponse {
            $transfer = $dispatches->start(
                $request->user(),
                (int) $data['source_location_id'],
                (int) $data['destination_location_id'],
                $data['notes'] ?? null,
            );

            return redirect()->route('transfers.show', $transfer);
        });
    }

    public function show(Request $request, Transfer $transfer, LocationAccess $access, ProductCatalog $catalog, TransferProgress $progress): View
    {
        $access->authorizeAny($request->user(), $transfer->source_location_id, $transfer->destination_location_id);
        $transfer->load([
            'lines.sku', 'lines.rack', 'source.racks', 'destination.racks',
            'user', 'dispatcher', 'resolutions.sku', 'resolutions.returnRack', 'currentRack',
        ]);

        return view('transfers.show', [
            'transfer' => $transfer,
            'groups' => $transfer->lines->groupBy('scan_group'),
            'racks' => $transfer->source->racks->where('is_active', true)->sortBy('code'),
            'sourceRacks' => $transfer->source->racks->where('is_active', true)->sortBy('code'),
            'matches' => $catalog->search($request->string('find')->toString()),
            'token' => $this->token('idempotency.transfer.'.$transfer->id),
            'resolveToken' => (string) Str::uuid(),
            'total' => (int) $transfer->lines->sum('pieces'),
            'progress' => $transfer->isDraft() ? collect() : $progress->rows($transfer),
        ]);
    }

    public function scan(Request $request, Transfer $transfer, DispatchService $dispatches): RedirectResponse
    {
        if ($request->filled('rack_id')) {
            return $this->guard(function () use ($request, $transfer, $dispatches): RedirectResponse {
                $rack = $dispatches->selectRack($transfer, (int) $request->input('rack_id'), $request->user());
                $placed = $dispatches->placePending($transfer, $rack);

                if ($placed) {
                    return back()->with('last_scan', $placed);
                }

                return back()->with('status', 'Slot '.$rack->code.' selected. Scan the dozen to take it out.');
            });
        }

        if ($request->filled('sku_id')) {
            $sku = Sku::query()->findOrFail($request->integer('sku_id'));
            $request->merge(['barcode' => $sku->unit_barcode]);
        }

        $data = $request->validate([
            'barcode' => ['required', 'string', 'max:180'],
            'pack_count' => ['nullable', 'integer', 'min:1', 'max:9999'],
        ]);

        return $this->guard(function () use ($request, $transfer, $dispatches, $data): RedirectResponse {
            $result = $dispatches->scan(
                $transfer,
                $data['barcode'],
                (int) ($data['pack_count'] ?? 1),
                $request->user(),
                $request->boolean('as_dozen'),
            );

            if ($result === null) {
                return back()->with('status', 'Slot selected. Scan the dozen to take it out.');
            }

            if (! empty($result['waiting'])) {
                return back()->with('status', $result['label'].' noted. Now scan the slot it leaves.');
            }

            return back()->with('last_scan', $result);
        });
    }

    public function destroyScan(Request $request, Transfer $transfer, string $scanGroup, DispatchService $dispatches): RedirectResponse
    {
        return $this->guard(function () use ($request, $transfer, $scanGroup, $dispatches): RedirectResponse {
            $dispatches->removeScan($transfer, $scanGroup, $request->user());

            return back()->with('status', 'Scan removed.');
        });
    }

    public function post(Request $request, Transfer $transfer, DispatchService $dispatches): RedirectResponse
    {
        $data = $request->validate(['idempotency_key' => ['required', 'string', 'max:64']]);

        return $this->guard(function () use ($request, $transfer, $dispatches, $data): RedirectResponse {
            $result = $dispatches->post($transfer, $request->user(), $data['idempotency_key']);

            return $this->posted(
                $result,
                'idempotency.transfer.'.$transfer->id,
                'Transfer '.$result->document->number.' confirmed. Pieces are in transit.',
                'transfers.show',
            );
        });
    }

    public function print(Request $request, Transfer $transfer, LocationAccess $access): View
    {
        $access->authorizeAny($request->user(), $transfer->source_location_id, $transfer->destination_location_id);
        abort_if($transfer->isDraft(), 404);
        $transfer->load(['lines.sku', 'lines.rack', 'source', 'destination', 'dispatcher']);

        return view('transfers.print', ['transfer' => $transfer]);
    }

    public function pdf(Request $request, Transfer $transfer, LocationAccess $access, TransferPdf $documents): Response
    {
        $access->authorizeAny($request->user(), $transfer->source_location_id, $transfer->destination_location_id);
        abort_if($transfer->isDraft(), 404);
        $transfer->load(['lines.sku', 'lines.rack', 'source', 'destination', 'dispatcher']);
        $filename = $transfer->number.'.pdf';

        return response($documents->render($transfer), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    public function resolve(Request $request, Transfer $transfer, ResolutionService $resolutions): RedirectResponse
    {
        $data = $request->validate([
            'sku_id' => ['required', 'integer'],
            'resolution_type' => ['required', 'in:verified_loss,physical_return'],
            'pieces' => ['required', 'integer', 'min:1'],
            'return_rack_id' => ['nullable', 'integer'],
            'reason' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'max:64'],
        ]);

        return $this->guard(function () use ($request, $transfer, $resolutions, $data): RedirectResponse {
            $resolutions->resolve(
                $transfer,
                $request->user(),
                (int) $data['sku_id'],
                $data['resolution_type'],
                (int) $data['pieces'],
                $data['return_rack_id'] ? (int) $data['return_rack_id'] : null,
                $data['reason'],
                $data['idempotency_key'],
            );

            return back()->with('status', 'Discrepancy recorded. The original dispatch was left unchanged.');
        });
    }
}
