<?php

namespace App\Http\Controllers;

use App\Models\Rack;
use App\Models\Sku;
use App\Models\StockBalance;
use App\Models\StockLedger;
use App\Models\TransitBalance;
use App\Services\Inventory\BarcodeResolver;
use App\Services\Inventory\LocationAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LookupController extends Controller
{
    public function index(Request $request, BarcodeResolver $resolver, LocationAccess $access): View
    {
        $q = trim($request->string('q')->toString());
        $resolved = $q === '' ? null : $resolver->resolve($q);
        $skus = collect();

        if ($resolved?->sku) {
            $skus = collect([$resolved->sku]);
        } elseif ($resolved?->assortment) {
            $skus = $resolved->assortment->components->pluck('sku')->filter();
        } elseif ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $skus = Sku::query()
                ->where('style_number', 'like', $like)
                ->orWhere('colour', 'like', $like)
                ->orWhere('size', 'like', $like)
                ->orWhere('unit_barcode', $q)
                ->orderBy('style_number')
                ->limit(40)
                ->get();
        }

        return view('lookup.index', [
            'q' => $q,
            'resolved' => $resolved,
            'skus' => $skus,
            'rack' => $resolved?->rack,
            'rackBalances' => $resolved?->rack
                ? $this->balancesForRack($resolved->rack, $access, $request->user())
                : collect(),
        ]);
    }

    public function show(Request $request, Sku $sku, LocationAccess $access): View
    {
        $ids = $access->ids($request->user());
        $balances = StockBalance::query()
            ->with('rack.location')
            ->where('sku_id', $sku->id)
            ->where('quantity', '>', 0)
            ->when($ids !== null, fn ($query) => $query->whereHas('rack', fn ($rack) => $rack->whereIn('location_id', $ids === [] ? [-1] : $ids)))
            ->get()
            ->sortBy(fn (StockBalance $balance): string => $balance->rack->location->name.$balance->rack->code);

        $transit = TransitBalance::query()
            ->with('transfer.source', 'transfer.destination')
            ->where('sku_id', $sku->id)
            ->where('quantity', '>', 0)
            ->when($ids !== null, function ($query) use ($ids): void {
                $pool = $ids === [] ? [-1] : $ids;
                $query->whereHas('transfer', function ($transfer) use ($pool): void {
                    $transfer->whereIn('source_location_id', $pool)->orWhereIn('destination_location_id', $pool);
                });
            })
            ->get();

        $ledger = StockLedger::query()
            ->with(['rack', 'location', 'user'])
            ->where('sku_id', $sku->id)
            ->when($ids !== null, function ($query) use ($ids): void {
                $pool = $ids === [] ? [-1] : $ids;
                $query->where(function ($inner) use ($pool): void {
                    $inner->whereIn('location_id', $pool)
                        ->orWhereIn('transfer_id', function ($transfers) use ($pool): void {
                            $transfers->select('id')->from('transfers')
                                ->whereIn('source_location_id', $pool)
                                ->orWhereIn('destination_location_id', $pool);
                        });
                });
            })
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->limit(80)
            ->get();

        return view('lookup.show', compact('sku', 'balances', 'transit', 'ledger'));
    }

    private function balancesForRack(Rack $rack, LocationAccess $access, $user)
    {
        $access->authorize($user, $rack->location_id);

        return StockBalance::query()->with('sku')->where('rack_id', $rack->id)->where('quantity', '>', 0)->get();
    }
}
