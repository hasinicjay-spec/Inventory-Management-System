<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RunsInventory;
use App\Models\Sku;
use App\Models\Transfer;
use App\Models\TransferReceipt;
use App\Services\Inventory\LocationAccess;
use App\Services\Inventory\ProductCatalog;
use App\Services\Inventory\TransferProgress;
use App\Services\Inventory\TransferReceiptService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TransferReceiptController extends Controller
{
    use RunsInventory;

    public function start(Request $request, LocationAccess $access): View
    {
        $ids = $access->ids($request->user());
        $incoming = Transfer::query()
            ->with(['source', 'destination'])
            ->whereIn('status', ['in_transit', 'partial'])
            ->when($ids !== null, fn ($query) => $query->whereIn('destination_location_id', $ids === [] ? [-1] : $ids))
            ->latest()
            ->limit(30)
            ->get();

        return view('receiving.start', compact('incoming'));
    }

    public function open(Request $request, TransferReceiptService $receipts): RedirectResponse
    {
        $data = $request->validate(['barcode' => ['required', 'string', 'max:180']]);

        return $this->guard(function () use ($request, $receipts, $data): RedirectResponse {
            $receipt = $receipts->open($request->user(), $data['barcode']);

            return redirect()->route('receiving.show', $receipt);
        });
    }

    public function show(Request $request, TransferReceipt $receipt, LocationAccess $access, ProductCatalog $catalog, TransferProgress $progress): View
    {
        $receipt->load(['transfer.source', 'transfer.destination.racks', 'transfer.lines', 'lines.sku', 'lines.rack', 'currentRack', 'poster']);
        $access->authorize($request->user(), $receipt->transfer->destination_location_id);

        $rows = $progress->rows($receipt->transfer);
        $draft = [];

        foreach ($receipt->lines as $line) {
            $draft[$line->sku_id] = ($draft[$line->sku_id] ?? 0) + (int) $line->pieces;
        }

        return view('receiving.show', [
            'receipt' => $receipt,
            'groups' => $receipt->lines->groupBy('scan_group'),
            'racks' => $receipt->transfer->destination->racks->where('is_active', true)->sortBy('code'),
            'rows' => $rows,
            'draft' => $draft,
            'matches' => $catalog->search($request->string('find')->toString()),
            'token' => $this->token('idempotency.receiving.'.$receipt->id),
            'total' => (int) $receipt->lines->sum('pieces'),
        ]);
    }

    public function scan(Request $request, TransferReceipt $receipt, TransferReceiptService $receipts): RedirectResponse
    {
        if ($request->filled('rack_id')) {
            return $this->guard(function () use ($request, $receipt, $receipts): RedirectResponse {
                $rack = $receipts->selectRack($receipt, (int) $request->input('rack_id'), $request->user());

                return back()->with('status', 'Receiving rack '.$rack->code.' selected.');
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
            $result = $receipts->scan($receipt, $data['barcode'], (int) ($data['pack_count'] ?? 1), $request->user());

            if ($result === null) {
                return back()->with('status', 'Receiving rack selected.');
            }

            return back()->with('last_scan', $result);
        });
    }

    public function destroyScan(Request $request, TransferReceipt $receipt, string $scanGroup, TransferReceiptService $receipts): RedirectResponse
    {
        return $this->guard(function () use ($request, $receipt, $scanGroup, $receipts): RedirectResponse {
            $receipts->removeScan($receipt, $scanGroup, $request->user());

            return back()->with('status', 'Scan removed.');
        });
    }

    public function post(Request $request, TransferReceipt $receipt, TransferReceiptService $receipts): RedirectResponse
    {
        $data = $request->validate(['idempotency_key' => ['required', 'string', 'max:64']]);

        return $this->guard(function () use ($request, $receipt, $receipts, $data): RedirectResponse {
            $result = $receipts->post($receipt, $request->user(), $data['idempotency_key']);

            return $this->posted(
                $result,
                'idempotency.receiving.'.$receipt->id,
                'Receipt posted. Confirmed pieces were credited.',
                'receiving.show',
            );
        });
    }
}
