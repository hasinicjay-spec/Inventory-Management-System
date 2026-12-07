<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use App\Models\Rack;
use App\Models\Transfer;
use App\Models\TransferReceipt;
use App\Models\TransferReceiptLine;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransferReceiptService
{
    public function __construct(
        private readonly LocationAccess $access,
        private readonly BarcodeResolver $resolver,
        private readonly StockMutator $stock,
        private readonly TransferProgress $progress,
    ) {}

    public function open(User $user, string $barcode): TransferReceipt
    {
        $resolved = $this->resolver->resolve($barcode);

        if (! $resolved || ! $resolved->transfer || ! $resolved->transfer->number) {
            throw new InventoryException('Unknown transfer '.trim($barcode).'. Nothing was posted.');
        }

        $transfer = $resolved->transfer;

        if ($transfer->status === 'draft') {
            throw new InventoryException('That transfer is still a draft and has not left the source.');
        }

        $this->access->authorize($user, $transfer->destination_location_id);

        $existing = TransferReceipt::query()
            ->where('transfer_id', $transfer->id)
            ->where('user_id', $user->id)
            ->where('status', 'draft')
            ->first();

        if ($existing) {
            return $existing;
        }

        $defaultRack = Rack::query()
            ->where('location_id', $transfer->destination_location_id)
            ->where('is_active', true)
            ->orderByDesc('is_default_receiving')
            ->orderBy('code')
            ->first();

        return TransferReceipt::query()->create([
            'transfer_id' => $transfer->id,
            'current_rack_id' => $defaultRack?->id,
            'status' => 'draft',
            'user_id' => $user->id,
        ]);
    }

    /**
     * @return array{barcode: string, label: string, pack_count: int, pieces: int}|null
     */
    public function scan(TransferReceipt $receipt, string $barcode, int $packCount, User $user): ?array
    {
        $receipt->loadMissing('transfer');
        $this->access->authorize($user, $receipt->transfer->destination_location_id);

        if ($packCount < 1 || $packCount > 9999) {
            throw new InventoryException('Quantity must be a whole number from 1 to 9999.');
        }

        return DB::transaction(function () use ($receipt, $barcode, $packCount): ?array {
            $receipt = $this->draft($receipt);
            $resolved = $this->resolver->resolve($barcode);

            if (! $resolved) {
                throw new InventoryException('Unknown barcode '.trim($barcode).'. Nothing was posted.');
            }

            if ($resolved->kind === 'rack') {
                $this->useRack($receipt, $resolved->rack);

                return null;
            }

            if (! $resolved->active || $resolved->components === []) {
                throw new InventoryException("Barcode {$resolved->barcode} is inactive. Nothing was posted.");
            }

            if (in_array($resolved->kind, ['transfer', 'goods_receipt', 'document'], true)) {
                throw new InventoryException('Scan the goods that arrived, or a receiving rack. Nothing was posted.');
            }

            $rack = $receipt->currentRack;

            if (! $rack || ! $rack->is_active) {
                throw new InventoryException('Select a receiving rack first. Nothing was posted.');
            }

            $draftPieces = [];

            foreach ($receipt->lines as $line) {
                $draftPieces[$line->sku_id] = ($draftPieces[$line->sku_id] ?? 0) + (int) $line->pieces;
            }

            $rows = $this->progress->rows($receipt->transfer);

            foreach ($resolved->components as $component) {
                $skuId = $component['sku']->id;
                $adding = $component['pieces'] * $packCount;
                $row = $rows->first(fn (array $row): bool => $row['sku']->id === $skuId);

                if (! $row) {
                    throw new InventoryException($component['sku']->label().' is not on this transfer. Nothing was posted.');
                }

                $already = $draftPieces[$skuId] ?? 0;

                if ($already + $adding > $row['outstanding']) {
                    throw new InventoryException(
                        'That scan is more than the '.$row['outstanding'].' outstanding pieces of '
                        .$component['sku']->label().'. Nothing was posted.'
                    );
                }
            }

            $group = (string) Str::uuid();
            $pieces = 0;

            foreach ($resolved->components as $component) {
                $linePieces = $component['pieces'] * $packCount;
                $pieces += $linePieces;

                TransferReceiptLine::query()->create([
                    'transfer_receipt_id' => $receipt->id,
                    'scan_group' => $group,
                    'rack_id' => $rack->id,
                    'sku_id' => $component['sku']->id,
                    'scan_barcode' => $resolved->barcode,
                    'pack_type' => $resolved->packType,
                    'pack_size' => $component['pieces'],
                    'pack_count' => $packCount,
                    'pieces' => $linePieces,
                    'assortment_id' => $resolved->assortment?->id,
                ]);
            }

            return [
                'barcode' => $resolved->barcode,
                'label' => $resolved->label(),
                'pack_count' => $packCount,
                'pieces' => $pieces,
            ];
        });
    }

    public function selectRack(TransferReceipt $receipt, int $rackId, User $user): Rack
    {
        $receipt->loadMissing('transfer');
        $this->access->authorize($user, $receipt->transfer->destination_location_id);
        $rack = Rack::query()->findOrFail($rackId);

        return DB::transaction(function () use ($receipt, $rack): Rack {
            $receipt = $this->draft($receipt);
            $this->useRack($receipt, $rack);

            return $rack;
        });
    }

    public function removeScan(TransferReceipt $receipt, string $scanGroup, User $user): void
    {
        $receipt->loadMissing('transfer');
        $this->access->authorize($user, $receipt->transfer->destination_location_id);

        DB::transaction(function () use ($receipt, $scanGroup): void {
            $receipt = $this->draft($receipt);
            $receipt->lines()->where('scan_group', $scanGroup)->delete();
        });
    }

    public function post(TransferReceipt $receipt, User $user, string $key): PostResult
    {
        $receipt->loadMissing('transfer');
        $this->access->authorize($user, $receipt->transfer->destination_location_id);

        try {
            return DB::transaction(function () use ($receipt, $user, $key): PostResult {
                $receipt = TransferReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();
                $transfer = Transfer::query()->whereKey($receipt->transfer_id)->lockForUpdate()->firstOrFail();

                if ($receipt->status !== 'draft') {
                    return new PostResult($receipt, true);
                }

                $lines = $receipt->lines()->get();

                if ($lines->isEmpty()) {
                    throw new InventoryException('Scan what arrived before posting.');
                }

                $receipt->idempotency_key = $key;
                $receipt->save();

                $bySku = [];
                $byRack = [];

                foreach ($lines as $line) {
                    $bySku[$line->sku_id] = ($bySku[$line->sku_id] ?? 0) + (int) $line->pieces;
                    $keyRack = $line->rack_id.'-'.$line->sku_id;
                    $byRack[$keyRack]['rack_id'] = $line->rack_id;
                    $byRack[$keyRack]['sku_id'] = $line->sku_id;
                    $byRack[$keyRack]['pieces'] = ($byRack[$keyRack]['pieces'] ?? 0) + (int) $line->pieces;
                }

                foreach ($bySku as $skuId => $pieces) {
                    $outstanding = $this->progress->outstandingFor($transfer, (int) $skuId);

                    if ($outstanding <= 0) {
                        throw new InventoryException('An item on this receipt is not expected on the transfer. Nothing was posted.');
                    }

                    if ($pieces > $outstanding) {
                        throw new InventoryException('This receipt is more than the outstanding quantity. Nothing was posted.');
                    }
                }

                $moves = [];

                foreach ($byRack as $group) {
                    $moves[] = [
                        'bucket' => 'on_hand',
                        'rack_id' => $group['rack_id'],
                        'location_id' => $transfer->destination_location_id,
                        'sku_id' => $group['sku_id'],
                        'delta' => $group['pieces'],
                        'transfer_id' => $transfer->id,
                        'document_type' => 'transfer_receipt',
                        'document_id' => $receipt->id,
                        'note' => 'Received from '.($transfer->number ?? 'transfer'),
                    ];
                }

                foreach ($bySku as $skuId => $pieces) {
                    $moves[] = [
                        'bucket' => 'in_transit',
                        'transfer_id' => $transfer->id,
                        'sku_id' => $skuId,
                        'delta' => -$pieces,
                        'location_id' => $transfer->destination_location_id,
                        'document_type' => 'transfer_receipt',
                        'document_id' => $receipt->id,
                        'note' => 'Cleared from transit',
                    ];
                }

                $this->stock->apply($moves, 'receipt:'.$receipt->id, $user->id);

                $receipt->status = 'posted';
                $receipt->posted_by = $user->id;
                $receipt->posted_at = now();
                $receipt->save();

                $this->progress->syncStatus($transfer);

                return new PostResult($receipt->fresh(['transfer']), false);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = TransferReceipt::query()->where('idempotency_key', $key)->first();

            if ($existing) {
                return new PostResult($existing, true);
            }

            throw $exception;
        }
    }

    private function useRack(TransferReceipt $receipt, ?Rack $rack): void
    {
        $receipt->loadMissing('transfer');

        if (! $rack || (int) $rack->location_id !== (int) $receipt->transfer->destination_location_id || ! $rack->is_active) {
            throw new InventoryException('That rack is not an active rack at the destination. Nothing was posted.');
        }

        $receipt->current_rack_id = $rack->id;
        $receipt->save();
    }

    private function draft(TransferReceipt $receipt): TransferReceipt
    {
        $locked = TransferReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== 'draft') {
            throw new InventoryException('This receipt is already posted and cannot be changed.');
        }

        return $locked;
    }
}
