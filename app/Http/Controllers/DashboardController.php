<?php

namespace App\Http\Controllers;

use App\Models\GoodsReceipt;
use App\Models\StockBalance;
use App\Models\Transfer;
use App\Models\TransitBalance;
use App\Services\Inventory\LocationAccess;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, LocationAccess $access): View
    {
        $user = $request->user();
        $ids = $access->ids($user);

        $onHand = StockBalance::query()
            ->when($ids !== null, fn ($query) => $query->whereIn('rack_id', function ($racks) use ($ids): void {
                $racks->select('id')->from('racks')->whereIn('location_id', $ids === [] ? [-1] : $ids);
            }))
            ->sum('quantity');

        $visibleTransfers = Transfer::query()->where('status', '!=', 'draft');
        $access->scopeLocations($visibleTransfers, $user, 'source_location_id');

        if ($ids !== null) {
            $visibleTransfers = Transfer::query()
                ->where('status', '!=', 'draft')
                ->where(function ($query) use ($ids): void {
                    $query->whereIn('source_location_id', $ids === [] ? [-1] : $ids)
                        ->orWhereIn('destination_location_id', $ids === [] ? [-1] : $ids);
                });
        }

        $inTransit = (int) TransitBalance::query()
            ->where('quantity', '>', 0)
            ->whereIn('transfer_id', $visibleTransfers->select('id'))
            ->sum('quantity');

        $receipts = $access->scopeLocations(GoodsReceipt::query(), $user)
            ->latest()
            ->limit(6)
            ->get();

        $transfers = (clone $visibleTransfers)->latest()->limit(6)->get();

        return view('dashboard', [
            'onHand' => (int) $onHand,
            'inTransit' => $inTransit,
            'receipts' => $receipts,
            'transfers' => $transfers,
        ]);
    }
}
