<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use App\Models\Rack;
use App\Models\Transfer;
use App\Models\TransferResolution;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ResolutionService
{
    public function __construct(
        private readonly StockMutator $stock,
        private readonly TransferProgress $progress,
    ) {}

    public function resolve(
        Transfer $transfer,
        User $user,
        int $skuId,
        string $type,
        int $pieces,
        ?int $returnRackId,
        string $reason,
        string $key,
    ): TransferResolution {
        if (! $user->isAdmin()) {
            abort(403, 'Only an admin can resolve a shortage.');
        }

        if (! in_array($type, ['verified_loss', 'physical_return'], true)) {
            throw new InventoryException('Choose a verified loss or a physical return.');
        }

        $reason = trim($reason);

        if ($reason === '' || $pieces < 1) {
            throw new InventoryException('Enter the pieces and a reason.');
        }

        return DB::transaction(function () use ($transfer, $user, $skuId, $type, $pieces, $returnRackId, $reason, $key): TransferResolution {
            $transfer = Transfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

            if ($transfer->status === 'draft') {
                throw new InventoryException('Confirm the transfer before recording a discrepancy.');
            }

            $existing = TransferResolution::query()->where('idempotency_key', $key)->first();

            if ($existing) {
                return $existing;
            }

            $outstanding = $this->progress->outstandingFor($transfer, $skuId);

            if ($pieces > $outstanding) {
                throw new InventoryException("Only {$outstanding} pieces are still outstanding. Nothing was posted.");
            }

            $returnRack = null;

            if ($type === 'physical_return') {
                $returnRack = Rack::query()->find($returnRackId);

                if (! $returnRack || (int) $returnRack->location_id !== (int) $transfer->source_location_id) {
                    throw new InventoryException('Choose a rack at the source location for the return.');
                }
            }

            $resolution = TransferResolution::query()->create([
                'transfer_id' => $transfer->id,
                'sku_id' => $skuId,
                'resolution_type' => $type,
                'pieces' => $pieces,
                'return_rack_id' => $returnRack?->id,
                'reason' => $reason,
                'idempotency_key' => $key,
                'user_id' => $user->id,
            ]);

            $moves = [[
                'bucket' => 'in_transit',
                'transfer_id' => $transfer->id,
                'sku_id' => $skuId,
                'delta' => -$pieces,
                'document_type' => 'transfer_resolution',
                'document_id' => $resolution->id,
                'note' => $type === 'verified_loss' ? 'Verified loss: '.$reason : 'Physical return: '.$reason,
            ]];

            if ($returnRack) {
                $moves[] = [
                    'bucket' => 'on_hand',
                    'rack_id' => $returnRack->id,
                    'location_id' => $returnRack->location_id,
                    'sku_id' => $skuId,
                    'delta' => $pieces,
                    'transfer_id' => $transfer->id,
                    'document_type' => 'transfer_resolution',
                    'document_id' => $resolution->id,
                    'note' => 'Returned to '.$returnRack->code,
                ];
            }

            $this->stock->apply($moves, 'resolve:'.$resolution->id, $user->id);
            $this->progress->syncStatus($transfer);

            return $resolution;
        });
    }
}
