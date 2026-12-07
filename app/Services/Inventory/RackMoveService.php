<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use App\Models\Location;
use App\Models\Rack;
use App\Models\RackMove;
use App\Models\RackMoveLine;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RackMoveService
{
    public function __construct(
        private readonly LocationAccess $access,
        private readonly BarcodeResolver $resolver,
        private readonly StockMutator $stock,
        private readonly DocumentNumberer $numbers,
    ) {}

    public function start(User $user, int $locationId, int $fromRackId, int $toRackId): RackMove
    {
        $this->access->authorize($user, $locationId);

        $location = Location::query()->findOrFail($locationId);
        $from = Rack::query()->findOrFail($fromRackId);
        $to = Rack::query()->findOrFail($toRackId);

        if ((int) $from->location_id !== (int) $location->id || (int) $to->location_id !== (int) $location->id) {
            throw new InventoryException('Both racks must belong to the same location.');
        }

        if ($from->id === $to->id) {
            throw new InventoryException('Choose two different racks.');
        }

        if (! $from->is_active || ! $to->is_active) {
            throw new InventoryException('Both racks must be active.');
        }

        return RackMove::query()->create([
            'location_id' => $location->id,
            'from_rack_id' => $from->id,
            'to_rack_id' => $to->id,
            'status' => 'draft',
            'user_id' => $user->id,
        ]);
    }

    /**
     * @return array{barcode: string, label: string, pack_count: int, pieces: int}
     */
    public function scan(RackMove $move, string $barcode, int $packCount, User $user): array
    {
        $this->access->authorize($user, $move->location_id);

        if ($packCount < 1 || $packCount > 9999) {
            throw new InventoryException('Quantity must be a whole number from 1 to 9999.');
        }

        return DB::transaction(function () use ($move, $barcode, $packCount): array {
            $move = $this->draft($move);
            $resolved = $this->resolver->resolve($barcode);

            if (! $resolved) {
                throw new InventoryException('Unknown barcode '.trim($barcode).'. Nothing was posted.');
            }

            if ($resolved->kind === 'rack' || in_array($resolved->kind, ['transfer', 'goods_receipt', 'document'], true)) {
                throw new InventoryException('Scan the goods to move. Nothing was posted.');
            }

            if (! $resolved->active || $resolved->components === []) {
                throw new InventoryException("Barcode {$resolved->barcode} is inactive. Nothing was posted.");
            }

            $group = (string) Str::uuid();
            $pieces = 0;

            foreach ($resolved->components as $component) {
                $linePieces = $component['pieces'] * $packCount;
                $pieces += $linePieces;

                RackMoveLine::query()->create([
                    'rack_move_id' => $move->id,
                    'scan_group' => $group,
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

    public function removeScan(RackMove $move, string $scanGroup, User $user): void
    {
        $this->access->authorize($user, $move->location_id);

        DB::transaction(function () use ($move, $scanGroup): void {
            $move = $this->draft($move);
            $move->lines()->where('scan_group', $scanGroup)->delete();
        });
    }

    public function post(RackMove $move, User $user, string $key): PostResult
    {
        $this->access->authorize($user, $move->location_id);

        try {
            return DB::transaction(function () use ($move, $user, $key): PostResult {
                $move = RackMove::query()->whereKey($move->id)->lockForUpdate()->firstOrFail();

                if ($move->status !== 'draft') {
                    return new PostResult($move, true);
                }

                $lines = $move->lines()->get();

                if ($lines->isEmpty()) {
                    throw new InventoryException('Scan at least one item before moving stock.');
                }

                $move->idempotency_key = $key;
                $move->save();

                $totals = [];

                foreach ($lines as $line) {
                    $totals[$line->sku_id] = ($totals[$line->sku_id] ?? 0) + (int) $line->pieces;
                }

                $moves = [];

                foreach ($totals as $skuId => $pieces) {
                    $moves[] = [
                        'bucket' => 'on_hand',
                        'rack_id' => $move->from_rack_id,
                        'location_id' => $move->location_id,
                        'sku_id' => $skuId,
                        'delta' => -$pieces,
                        'document_type' => 'rack_move',
                        'document_id' => $move->id,
                        'note' => 'Rack move out',
                    ];
                    $moves[] = [
                        'bucket' => 'on_hand',
                        'rack_id' => $move->to_rack_id,
                        'location_id' => $move->location_id,
                        'sku_id' => $skuId,
                        'delta' => $pieces,
                        'document_type' => 'rack_move',
                        'document_id' => $move->id,
                        'note' => 'Rack move in',
                    ];
                }

                $this->stock->apply($moves, 'move:'.$move->id, $user->id);

                $move->number = $this->numbers->next('MOV');
                $move->status = 'posted';
                $move->posted_by = $user->id;
                $move->posted_at = now();
                $move->save();

                return new PostResult($move->fresh(), false);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = RackMove::query()->where('idempotency_key', $key)->first();

            if ($existing) {
                return new PostResult($existing, true);
            }

            throw $exception;
        }
    }

    private function draft(RackMove $move): RackMove
    {
        $locked = RackMove::query()->whereKey($move->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== 'draft') {
            throw new InventoryException('This rack move is already posted and cannot be changed.');
        }

        return $locked;
    }
}
