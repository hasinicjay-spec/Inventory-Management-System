<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use App\Models\Location;
use App\Models\Rack;
use App\Models\Transfer;
use App\Models\TransferLine;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DispatchService
{
    public function __construct(
        private readonly LocationAccess $access,
        private readonly BarcodeResolver $resolver,
        private readonly BarcodeDirectory $directory,
        private readonly StockMutator $stock,
        private readonly DocumentNumberer $numbers,
    ) {}

    public function start(User $user, int $sourceId, int $destinationId, ?string $notes = null): Transfer
    {
        $this->access->authorize($user, $sourceId);

        if ($sourceId === $destinationId) {
            throw new InventoryException('Choose a different destination.');
        }

        $source = Location::query()->findOrFail($sourceId);
        $destination = Location::query()->findOrFail($destinationId);

        if (! $source->is_active || ! $destination->is_active) {
            throw new InventoryException('Source and destination must be active locations.');
        }

        return Transfer::query()->create([
            'status' => 'draft',
            'source_location_id' => $source->id,
            'destination_location_id' => $destination->id,
            'user_id' => $user->id,
            'notes' => $notes ? trim($notes) : null,
        ]);
    }

    /**
     * @return array{barcode: string, label: string, pack_count: int, pieces: int}|null
     */
    public function scan(Transfer $transfer, string $barcode, int $packCount, User $user, bool $asDozen = false): ?array
    {
        $this->access->authorize($user, $transfer->source_location_id);

        if ($packCount < 1 || $packCount > 9999) {
            throw new InventoryException('Quantity must be a whole number from 1 to 9999.');
        }

        return DB::transaction(function () use ($transfer, $barcode, $packCount, $asDozen): ?array {
            $transfer = $this->draft($transfer);
            $resolved = $this->requireKnown($barcode);

            if ($resolved->kind === 'rack') {
                $this->useRack($transfer, $resolved->rack);

                return $this->placePending($transfer, $resolved->rack);
            }

            if (in_array($resolved->kind, ['transfer', 'goods_receipt', 'document'], true)) {
                throw new InventoryException('That barcode is a document, not goods. Nothing was posted.');
            }

            $rack = $transfer->currentRack;

            if (! $rack || ! $rack->is_active) {
                session()->put($this->pendingKey($transfer->id), [
                    'barcode' => $resolved->barcode,
                    'pack_count' => $packCount,
                    'as_dozen' => $asDozen,
                ]);

                return [
                    'barcode' => $resolved->barcode,
                    'label' => $resolved->label(),
                    'pack_count' => $packCount,
                    'pieces' => 0,
                    'waiting' => true,
                ];
            }

            return $this->recordLines($transfer, $rack, $resolved, $packCount, $asDozen);
        });
    }

    public function placePending(Transfer $transfer, Rack $rack): ?array
    {
        $pending = session()->get($this->pendingKey($transfer->id));

        if (! is_array($pending)) {
            return null;
        }

        $resolved = $this->requireKnown((string) $pending['barcode']);
        $result = $this->recordLines(
            $transfer,
            $rack,
            $resolved,
            (int) $pending['pack_count'],
            (bool) ($pending['as_dozen'] ?? false),
        );
        session()->forget($this->pendingKey($transfer->id));

        return $result;
    }

    /**
     * @return array{barcode: string, label: string, pack_count: int, pieces: int}
     */
    private function recordLines(Transfer $transfer, Rack $rack, ResolvedScan $resolved, int $packCount, bool $asDozen): array
    {
        if (! $resolved->active || $resolved->components === []) {
            throw new InventoryException("Barcode {$resolved->barcode} is inactive. Nothing was posted.");
        }

        $group = (string) Str::uuid();
        $pieces = 0;
        $dozen = $asDozen && in_array($resolved->packType, ['unit', 'alias'], true) ? 12 : 1;

        foreach ($resolved->components as $component) {
            $linePieces = $component['pieces'] * $packCount * $dozen;
            $pieces += $linePieces;

            TransferLine::query()->create([
                'transfer_id' => $transfer->id,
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
    }

    private function pendingKey(int $transferId): string
    {
        return 'pending.transfer.'.$transferId;
    }

    public function selectRack(Transfer $transfer, int $rackId, User $user): Rack
    {
        $this->access->authorize($user, $transfer->source_location_id);

        $rack = Rack::query()->findOrFail($rackId);

        return DB::transaction(function () use ($transfer, $rack): Rack {
            $transfer = $this->draft($transfer);
            $this->useRack($transfer, $rack);

            return $rack;
        });
    }

    public function removeScan(Transfer $transfer, string $scanGroup, User $user): void
    {
        $this->access->authorize($user, $transfer->source_location_id);

        DB::transaction(function () use ($transfer, $scanGroup): void {
            $transfer = $this->draft($transfer);
            $transfer->lines()->where('scan_group', $scanGroup)->delete();
        });
    }

    public function post(Transfer $transfer, User $user, string $key): PostResult
    {
        $this->access->authorize($user, $transfer->source_location_id);

        try {
            return DB::transaction(function () use ($transfer, $user, $key): PostResult {
                $transfer = Transfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

                if ($transfer->status !== 'draft') {
                    return new PostResult($transfer, true);
                }

                $lines = $transfer->lines()->get();

                if ($lines->isEmpty()) {
                    throw new InventoryException('Scan at least one item before confirming the transfer.');
                }

                $transfer->idempotency_key = $key;
                $transfer->save();

                $onHand = [];
                $transit = [];

                foreach ($lines as $line) {
                    $handKey = $line->rack_id.'-'.$line->sku_id;
                    $onHand[$handKey]['rack_id'] = $line->rack_id;
                    $onHand[$handKey]['sku_id'] = $line->sku_id;
                    $onHand[$handKey]['pieces'] = ($onHand[$handKey]['pieces'] ?? 0) + (int) $line->pieces;
                    $transit[$line->sku_id] = ($transit[$line->sku_id] ?? 0) + (int) $line->pieces;
                }

                $moves = [];

                foreach ($onHand as $group) {
                    $moves[] = [
                        'bucket' => 'on_hand',
                        'rack_id' => $group['rack_id'],
                        'location_id' => $transfer->source_location_id,
                        'sku_id' => $group['sku_id'],
                        'delta' => -$group['pieces'],
                        'document_type' => 'transfer',
                        'document_id' => $transfer->id,
                        'transfer_id' => $transfer->id,
                        'note' => 'Dispatch to transit',
                    ];
                }

                foreach ($transit as $skuId => $pieces) {
                    $moves[] = [
                        'bucket' => 'in_transit',
                        'transfer_id' => $transfer->id,
                        'sku_id' => $skuId,
                        'delta' => $pieces,
                        'document_type' => 'transfer',
                        'document_id' => $transfer->id,
                        'note' => 'Placed in transit',
                    ];
                }

                $this->stock->apply($moves, 'tog:'.$transfer->id, $user->id);

                $transfer->number = $this->numbers->next('TOG');
                $transfer->status = 'in_transit';
                $transfer->dispatched_by = $user->id;
                $transfer->confirmed_at = now();
                $transfer->save();

                $this->directory->register($transfer->number, 'document', Transfer::class, $transfer->id);

                return new PostResult($transfer->fresh(), false);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = Transfer::query()->where('idempotency_key', $key)->first();

            if ($existing) {
                return new PostResult($existing, true);
            }

            throw $exception;
        }
    }

    private function useRack(Transfer $transfer, ?Rack $rack): void
    {
        if (! $rack || (int) $rack->location_id !== (int) $transfer->source_location_id || ! $rack->is_active) {
            throw new InventoryException('That rack is not an active rack at the source location. Nothing was posted.');
        }

        $transfer->current_rack_id = $rack->id;
        $transfer->save();
    }

    private function draft(Transfer $transfer): Transfer
    {
        $locked = Transfer::query()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== 'draft') {
            throw new InventoryException('This transfer is already confirmed and cannot be changed.');
        }

        return $locked;
    }

    private function requireKnown(string $barcode): ResolvedScan
    {
        $resolved = $this->resolver->resolve($barcode);

        if (! $resolved) {
            throw new InventoryException('Unknown barcode '.trim($barcode).'. Nothing was posted.');
        }

        return $resolved;
    }
}
