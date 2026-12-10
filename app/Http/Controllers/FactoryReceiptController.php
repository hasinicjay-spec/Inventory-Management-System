<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RunsInventory;
use App\Models\GoodsReceipt;
use App\Models\Location;
use App\Models\Sku;
use App\Services\Inventory\FactoryReceiptService;
use App\Services\Inventory\LocationAccess;
use App\Services\Inventory\ProductCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class FactoryReceiptController extends Controller
{
    use RunsInventory;

    public function index(Request $request, LocationAccess $access): View
    {
        $receipts = $access->scopeLocations(GoodsReceipt::query()->with('location'), $request->user())
            ->latest()
            ->paginate(20);

        $locations = Location::query()->where('is_active', true)->orderBy('name')->get()
            ->filter(fn (Location $location): bool => $access->allows($request->user(), $location->id));

        return view('receipts.index', compact('receipts', 'locations'));
    }

    public function store(Request $request, FactoryReceiptService $receipts): RedirectResponse
    {
        $data = $request->validate([
            'location_id' => ['required', 'integer', 'exists:locations,id'],
            'factory_reference' => ['required', 'string', 'max:120'],
        ]);

        return $this->guard(function () use ($request, $receipts, $data): RedirectResponse {
            $receipt = $receipts->start($request->user(), (int) $data['location_id'], $data['factory_reference']);

            return redirect()->route('receipts.show', $receipt);
        });
    }

    public function show(Request $request, GoodsReceipt $receipt, LocationAccess $access, ProductCatalog $catalog): View
    {
        $access->authorize($request->user(), $receipt->location_id);
        $receipt->load(['lines.sku', 'lines.rack', 'location.racks', 'user', 'poster', 'currentRack']);

        return view('receipts.show', [
            'receipt' => $receipt,
            'groups' => $receipt->lines->groupBy('scan_group'),
            'racks' => $receipt->location->racks->where('is_active', true)->sortBy('code'),
            'matches' => $catalog->search($request->string('find')->toString()),
            'token' => $this->token('idempotency.receipt.'.$receipt->id),
            'total' => (int) $receipt->lines->sum('pieces'),
        ]);
    }

    public function scan(Request $request, GoodsReceipt $receipt, FactoryReceiptService $receipts): RedirectResponse
    {
        if ($request->filled('rack_id')) {
            return $this->guard(function () use ($request, $receipt, $receipts): RedirectResponse {
                $rack = $receipts->selectRack($receipt, (int) $request->input('rack_id'), $request->user());
                $placed = $receipts->placePending($receipt, $rack);

                if ($placed) {
                    return back()->with('last_scan', $placed);
                }

                return back()->with('status', 'Slot '.$rack->code.' selected. Scan the dozen to put it there.');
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

        return $this->guard(function () use ($request, $receipt, $receipts, $data): RedirectResponse {
            $result = $receipts->scan(
                $receipt,
                $data['barcode'],
                (int) ($data['pack_count'] ?? 1),
                $request->user(),
                $request->boolean('as_dozen'),
            );

            if ($result === null) {
                return back()->with('status', 'Slot selected. Scan the dozen, or scan the dozen first and the slot second.');
            }

            if (! empty($result['waiting'])) {
                return back()->with('status', $result['label'].' noted. Now scan the slot.');
            }

            return back()->with('last_scan', $result);
        });
    }

    public function destroyScan(Request $request, GoodsReceipt $receipt, string $scanGroup, FactoryReceiptService $receipts): RedirectResponse
    {
        return $this->guard(function () use ($request, $receipt, $scanGroup, $receipts): RedirectResponse {
            $receipts->removeScan($receipt, $scanGroup, $request->user());

            return back()->with('status', 'Scan removed.');
        });
    }

    public function post(Request $request, GoodsReceipt $receipt, FactoryReceiptService $receipts): RedirectResponse
    {
        $data = $request->validate(['idempotency_key' => ['required', 'string', 'max:64']]);

        return $this->guard(function () use ($request, $receipt, $receipts, $data): RedirectResponse {
            $result = $receipts->post($receipt, $request->user(), $data['idempotency_key']);

            return $this->posted($result, 'idempotency.receipt.'.$receipt->id, 'Goods received note '.$result->document->number.' posted.', 'receipts.show');
        });
    }

    public function print(Request $request, GoodsReceipt $receipt, LocationAccess $access): View
    {
        $access->authorize($request->user(), $receipt->location_id);
        abort_unless($receipt->status === 'posted', 404);
        $receipt->load(['lines.sku', 'lines.rack', 'location', 'poster']);

        return view('receipts.print', [
            'receipt' => $receipt,
            'groups' => $receipt->lines->groupBy('scan_group'),
        ]);
    }
}
