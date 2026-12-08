<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use App\Models\Rack;
use App\Models\Sku;
use App\Models\StockBalance;
use App\Models\StockLedger;
use App\Models\TransitBalance;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class StockMutator
{
    /**
     * Apply on-hand and in-transit moves inside the caller's transaction.
     * Rows are locked with SELECT … FOR UPDATE in a stable order.
     *
     * @param  list<array{
     *     bucket: string,
     *     sku_id: int,
     *     delta: int,
     *     rack_id?: int|null,
     *     location_id?: int|null,
     *     transfer_id?: int|null,
     *     document_type: string,
     *     document_id: int,
     *     note?: string|null
     * }>  $moves
     */
    public function apply(array $moves, string $postingKey, int $userId): void
    {
        $moves = array_values($moves);

        usort($moves, function (array $a, array $b): int {
            return [
                ($a['bucket'] ?? '') === 'on_hand' ? 0 : 1,
                $a['rack_id'] ?? 0,
                $a['transfer_id'] ?? 0,
                $a['sku_id'],
            ] <=> [
                ($b['bucket'] ?? '') === 'on_hand' ? 0 : 1,
                $b['rack_id'] ?? 0,
                $b['transfer_id'] ?? 0,
                $b['sku_id'],
            ];
        });

        foreach ($moves as $index => $move) {
            if ($move['bucket'] === 'on_hand') {
                $after = $this->applyOnHand((int) $move['rack_id'], (int) $move['sku_id'], (int) $move['delta']);
            } else {
                $after = $this->applyTransit((int) $move['transfer_id'], (int) $move['sku_id'], (int) $move['delta']);
            }

            $before = $after - (int) $move['delta'];

            StockLedger::query()->create([
                'entry_key' => $postingKey.':'.$index,
                'posting_key' => $postingKey,
                'document_type' => $move['document_type'],
                'document_id' => $move['document_id'],
                'sku_id' => $move['sku_id'],
                'location_id' => $move['location_id'] ?? null,
                'rack_id' => $move['rack_id'] ?? null,
                'transfer_id' => $move['transfer_id'] ?? null,
                'bucket' => $move['bucket'],
                'quantity_delta' => $move['delta'],
                'balance_before' => $before,
                'balance_after' => $after,
                'user_id' => $userId,
                'note' => $move['note'] ?? null,
                'occurred_at' => now(),
            ]);
        }
    }

    private function applyOnHand(int $rackId, int $skuId, int $delta): int
    {
        $balance = $this->lockOnHand($rackId, $skuId);
        $before = (int) $balance->quantity;
        $after = $before + $delta;

        if ($after < 0) {
            $sku = Sku::query()->find($skuId);
            $rack = Rack::query()->find($rackId);

            throw new InventoryException(
                'Not enough pieces of '.($sku?->label() ?? 'that SKU')
                .' on rack '.($rack->code ?? $rackId)
                .". Available {$before}, requested ".abs($delta).'. Nothing was posted.'
            );
        }

        $balance->quantity = $after;
        $balance->save();

        return $after;
    }

    private function applyTransit(int $transferId, int $skuId, int $delta): int
    {
        $balance = $this->lockTransit($transferId, $skuId);
        $before = (int) $balance->quantity;
        $after = $before + $delta;

        if ($after < 0) {
            throw new InventoryException('In-transit quantity would go negative. Nothing was posted.');
        }

        $balance->quantity = $after;
        $balance->save();

        return $after;
    }

    private function lockOnHand(int $rackId, int $skuId): StockBalance
    {
        $row = StockBalance::query()
            ->where('rack_id', $rackId)
            ->where('sku_id', $skuId)
            ->lockForUpdate()
            ->first();

        if ($row) {
            return $row;
        }

        try {
            StockBalance::query()->create([
                'rack_id' => $rackId,
                'sku_id' => $skuId,
                'quantity' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            // The other transaction inserted the row.
        }

        return StockBalance::query()
            ->where('rack_id', $rackId)
            ->where('sku_id', $skuId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function lockTransit(int $transferId, int $skuId): TransitBalance
    {
        $row = TransitBalance::query()
            ->where('transfer_id', $transferId)
            ->where('sku_id', $skuId)
            ->lockForUpdate()
            ->first();

        if ($row) {
            return $row;
        }

        try {
            TransitBalance::query()->create([
                'transfer_id' => $transferId,
                'sku_id' => $skuId,
                'quantity' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            // The other transaction inserted the row.
        }

        return TransitBalance::query()
            ->where('transfer_id', $transferId)
            ->where('sku_id', $skuId)
            ->lockForUpdate()
            ->firstOrFail();
    }

    public function quantityOnRack(int $rackId, int $skuId): int
    {
        return (int) (StockBalance::query()
            ->where('rack_id', $rackId)
            ->where('sku_id', $skuId)
            ->value('quantity') ?? 0);
    }

    /**
     * Used by the concurrency test. Deducts pieces under a row lock.
     */
    public function deductForTest(int $rackId, int $skuId, int $pieces, int $userId): void
    {
        DB::transaction(function () use ($rackId, $skuId, $pieces, $userId): void {
            $this->apply([[
                'bucket' => 'on_hand',
                'rack_id' => $rackId,
                'sku_id' => $skuId,
                'delta' => -$pieces,
                'document_type' => 'adjustment',
                'document_id' => 0,
                'note' => 'Concurrency check',
            ]], 'race:'.bin2hex(random_bytes(8)), $userId);
        });
    }
}
