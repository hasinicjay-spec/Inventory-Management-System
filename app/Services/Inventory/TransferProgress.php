<?php

namespace App\Services\Inventory;

use App\Models\Sku;
use App\Models\Transfer;
use App\Models\TransferReceiptLine;
use Illuminate\Support\Collection;

class TransferProgress
{
    /**
     * @return Collection<int, array{sku: Sku, expected: int, received: int, resolved: int, outstanding: int}>
     */
    public function rows(Transfer $transfer): Collection
    {
        $transfer->loadMissing('lines');

        $expected = [];

        foreach ($transfer->lines as $line) {
            $expected[$line->sku_id] = ($expected[$line->sku_id] ?? 0) + (int) $line->pieces;
        }

        $received = TransferReceiptLine::query()
            ->selectRaw('sku_id, SUM(pieces) as pieces')
            ->whereIn('transfer_receipt_id', function ($query) use ($transfer): void {
                $query->select('id')
                    ->from('transfer_receipts')
                    ->where('transfer_id', $transfer->id)
                    ->where('status', 'posted');
            })
            ->groupBy('sku_id')
            ->pluck('pieces', 'sku_id');

        $resolved = $transfer->resolutions()
            ->selectRaw('sku_id, SUM(pieces) as pieces')
            ->groupBy('sku_id')
            ->pluck('pieces', 'sku_id');

        $skus = Sku::query()->whereIn('id', array_keys($expected))->get()->keyBy('id');

        return collect($expected)->map(function (int $pieces, int $skuId) use ($skus, $received, $resolved): array {
            $got = (int) ($received[$skuId] ?? 0);
            $closed = (int) ($resolved[$skuId] ?? 0);

            return [
                'sku' => $skus[$skuId],
                'expected' => $pieces,
                'received' => $got,
                'resolved' => $closed,
                'outstanding' => $pieces - $got - $closed,
            ];
        })->values();
    }

    public function outstandingFor(Transfer $transfer, int $skuId): int
    {
        $row = $this->rows($transfer)->first(fn (array $row): bool => $row['sku']->id === $skuId);

        return $row['outstanding'] ?? 0;
    }

    public function syncStatus(Transfer $transfer): void
    {
        if ($transfer->status === 'draft' || $transfer->status === 'reversed') {
            return;
        }

        $rows = $this->rows($transfer);
        $outstanding = (int) $rows->sum('outstanding');
        $received = (int) $rows->sum('received');
        $resolved = (int) $rows->sum('resolved');

        if ($outstanding > 0 && ($received > 0 || $resolved > 0)) {
            $transfer->status = 'partial';
        } elseif ($outstanding > 0) {
            $transfer->status = 'in_transit';
        } elseif ($resolved > 0) {
            $transfer->status = 'closed';
        } else {
            $transfer->status = 'completed';
        }

        $transfer->save();
    }
}
