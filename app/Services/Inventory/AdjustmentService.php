<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use App\Models\Adjustment;
use App\Models\AdjustmentLine;
use App\Models\Location;
use App\Models\Rack;
use App\Models\Sku;
use App\Models\StockBalance;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class AdjustmentService
{
    public function __construct(
        private readonly LocationAccess $access,
        private readonly BarcodeResolver $resolver,
        private readonly StockMutator $stock,
        private readonly DocumentNumberer $numbers,
    ) {}

    public function start(User $user, int $locationId, int $rackId, string $type, string $reason): Adjustment
    {
        $this->assertCanAdjust($user);
        $this->access->authorize($user, $locationId);

        if (! in_array($type, ['opening', 'damage', 'loss', 'count'], true)) {
            throw new InventoryException('Choose an opening balance, damage, loss, or stock count.');
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw new InventoryException('Enter a reason.');
        }

        $location = Location::query()->findOrFail($locationId);
        $rack = Rack::query()->findOrFail($rackId);

        if ((int) $rack->location_id !== (int) $location->id || ! $rack->is_active) {
            throw new InventoryException('Choose an active rack at that location.');
        }

        return Adjustment::query()->create([
            'location_id' => $location->id,
            'rack_id' => $rack->id,
            'type' => $type,
            'status' => 'draft',
            'reason' => $reason,
            'user_id' => $user->id,
        ]);
    }

    /**
     * @return array{barcode: string, label: string, pack_count: int, pieces: int}
     */
    public function scan(Adjustment $adjustment, string $barcode, int $packCount, User $user): array
    {
        $this->guardDraftUser($adjustment, $user);

        if ($adjustment->type === 'count') {
            throw new InventoryException('Enter a counted quantity for a stock count. Scanning is for opening, damage and loss.');
        }

        if ($packCount < 1 || $packCount > 9999) {
            throw new InventoryException('Quantity must be a whole number from 1 to 9999.');
        }

        return DB::transaction(function () use ($adjustment, $barcode, $packCount): array {
            $adjustment = $this->draft($adjustment);
            $resolved = $this->resolver->resolve($barcode);

            if (! $resolved || $resolved->components === []) {
                throw new InventoryException('Unknown barcode '.trim($barcode).'. Nothing was posted.');
            }

            if (in_array($resolved->kind, ['rack', 'transfer', 'goods_receipt', 'document'], true)) {
                throw new InventoryException('Scan a product, pack or assortment. Nothing was posted.');
            }

            if (! $resolved->active) {
                throw new InventoryException("Barcode {$resolved->barcode} is inactive. Nothing was posted.");
            }

            $pieces = 0;
            $sign = $adjustment->type === 'opening' ? 1 : -1;

            foreach ($resolved->components as $component) {
                $linePieces = $component['pieces'] * $packCount;
                $pieces += $linePieces;
                $this->addDeltaLine(
                    $adjustment,
                    $component['sku'],
                    $sign * $linePieces,
                    $resolved->barcode,
                    $resolved->packType,
                    $component['pieces'],
                    $packCount,
                    $linePieces,
                );
            }

            return [
                'barcode' => $resolved->barcode,
                'label' => $resolved->label(),
                'pack_count' => $packCount,
                'pieces' => $pieces,
            ];
        });
    }

    public function setCount(Adjustment $adjustment, int $skuId, int $counted, User $user): void
    {
        $this->guardDraftUser($adjustment, $user);

        if ($adjustment->type !== 'count') {
            throw new InventoryException('Counted quantities are for stock counts.');
        }

        if ($counted < 0 || $counted > 1000000) {
            throw new InventoryException('Enter a counted quantity of zero or more.');
        }

        DB::transaction(function () use ($adjustment, $skuId, $counted): void {
            $adjustment = $this->draft($adjustment);
            $sku = Sku::query()->findOrFail($skuId);
            $expected = $this->currentQuantity($adjustment->rack_id, $sku->id);
            $line = $adjustment->lines()->where('sku_id', $sku->id)->first();

            if ($line) {
                $line->counted_quantity = $counted;
                $line->save();

                return;
            }

            AdjustmentLine::query()->create([
                'adjustment_id' => $adjustment->id,
                'sku_id' => $sku->id,
                'expected_quantity' => $expected,
                'counted_quantity' => $counted,
                'quantity_delta' => 0,
                'pieces' => 0,
            ]);
        });
    }

    public function loadRack(Adjustment $adjustment, User $user): void
    {
        $this->guardDraftUser($adjustment, $user);

        if ($adjustment->type !== 'count') {
            throw new InventoryException('Loading the rack is for stock counts.');
        }

        DB::transaction(function () use ($adjustment): void {
            $adjustment = $this->draft($adjustment);
            $balances = StockBalance::query()
                ->where('rack_id', $adjustment->rack_id)
                ->where('quantity', '>', 0)
                ->get();

            foreach ($balances as $balance) {
                $exists = $adjustment->lines()->where('sku_id', $balance->sku_id)->exists();

                if ($exists) {
                    continue;
                }

                AdjustmentLine::query()->create([
                    'adjustment_id' => $adjustment->id,
                    'sku_id' => $balance->sku_id,
                    'expected_quantity' => (int) $balance->quantity,
                    'counted_quantity' => (int) $balance->quantity,
                    'quantity_delta' => 0,
                    'pieces' => 0,
                ]);
            }
        });
    }

    public function removeLine(Adjustment $adjustment, AdjustmentLine $line, User $user): void
    {
        $this->guardDraftUser($adjustment, $user);

        DB::transaction(function () use ($adjustment, $line): void {
            $adjustment = $this->draft($adjustment);

            if ((int) $line->adjustment_id !== (int) $adjustment->id) {
                abort(404);
            }

            $line->delete();
        });
    }

    public function post(Adjustment $adjustment, User $user, string $key): PostResult
    {
        $this->guardDraftUser($adjustment, $user);

        try {
            return DB::transaction(function () use ($adjustment, $user, $key): PostResult {
                $adjustment = Adjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();

                if ($adjustment->status !== 'draft') {
                    return new PostResult($adjustment, true);
                }

                $lines = $adjustment->lines()->with('sku')->get();

                if ($lines->isEmpty()) {
                    throw new InventoryException('Add at least one line before posting.');
                }

                $adjustment->idempotency_key = $key;
                $adjustment->save();

                $groups = $lines->groupBy('sku_id');
                $moves = [];

                foreach ($groups as $skuId => $group) {
                    $sku = $group->first()->sku;
                    $balance = StockBalance::query()
                        ->where('rack_id', $adjustment->rack_id)
                        ->where('sku_id', $skuId)
                        ->lockForUpdate()
                        ->first();
                    $current = (int) ($balance->quantity ?? 0);
                    $expected = (int) $group->first()->expected_quantity;

                    if ($current !== $expected) {
                        throw new InventoryException(
                            'Balance for '.$sku->label()." changed from {$expected} to {$current}. "
                            .'Reload the count so a recent movement is not overwritten. Nothing was posted.'
                        );
                    }

                    if ($adjustment->type === 'count') {
                        if ($group->contains(fn (AdjustmentLine $line): bool => $line->counted_quantity === null)) {
                            throw new InventoryException('Enter a counted quantity for '.$sku->label().'.');
                        }

                        $counted = (int) $group->first()->counted_quantity;
                        $delta = $counted - $current;
                    } else {
                        $delta = (int) $group->sum('quantity_delta');
                    }

                    if ($current + $delta < 0) {
                        throw new InventoryException('That would make '.$sku->label().' negative. Nothing was posted.');
                    }

                    foreach ($group as $line) {
                        $line->quantity_delta = $adjustment->type === 'count' ? $delta : $line->quantity_delta;
                        $line->balance_before = $current;
                        $line->balance_after = $current + $delta;
                        $line->save();
                    }

                    if ($delta !== 0) {
                        $moves[] = [
                            'bucket' => 'on_hand',
                            'rack_id' => $adjustment->rack_id,
                            'location_id' => $adjustment->location_id,
                            'sku_id' => (int) $skuId,
                            'delta' => $delta,
                            'document_type' => 'adjustment',
                            'document_id' => $adjustment->id,
                            'note' => $adjustment->typeLabel().': '.$adjustment->reason,
                        ];
                    } else {
                        $moves[] = [
                            'bucket' => 'on_hand',
                            'rack_id' => $adjustment->rack_id,
                            'location_id' => $adjustment->location_id,
                            'sku_id' => (int) $skuId,
                            'delta' => 0,
                            'document_type' => 'adjustment',
                            'document_id' => $adjustment->id,
                            'note' => $adjustment->typeLabel().': '.$adjustment->reason,
                        ];
                    }
                }

                $this->stock->apply($moves, 'adj:'.$adjustment->id, $user->id);

                $adjustment->number = $this->numbers->next('ADJ');
                $adjustment->status = 'posted';
                $adjustment->posted_by = $user->id;
                $adjustment->posted_at = now();
                $adjustment->save();

                return new PostResult($adjustment->fresh(), false);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = Adjustment::query()->where('idempotency_key', $key)->first();

            if ($existing) {
                return new PostResult($existing, true);
            }

            throw $exception;
        }
    }

    public function reverse(Adjustment $original, User $user, string $reason, string $key): PostResult
    {
        $this->assertCanAdjust($user);
        $this->access->authorize($user, $original->location_id);

        $reason = trim($reason);

        if ($reason === '') {
            throw new InventoryException('Enter a reason for the reversal.');
        }

        if ($original->status !== 'posted') {
            throw new InventoryException('Only a posted adjustment can be reversed.');
        }

        if ($original->type === 'reversal') {
            throw new InventoryException('Reverse the original adjustment, not the reversal.');
        }

        return DB::transaction(function () use ($original, $user, $reason, $key): PostResult {
            $original = Adjustment::query()->whereKey($original->id)->lockForUpdate()->firstOrFail();

            $already = Adjustment::query()
                ->where('reverses_adjustment_id', $original->id)
                ->where('status', 'posted')
                ->exists();

            if ($already) {
                throw new InventoryException('This adjustment was already reversed.');
            }

            $reversal = Adjustment::query()->create([
                'location_id' => $original->location_id,
                'rack_id' => $original->rack_id,
                'type' => 'reversal',
                'status' => 'draft',
                'reason' => $reason,
                'reverses_adjustment_id' => $original->id,
                'user_id' => $user->id,
                'idempotency_key' => $key,
            ]);

            $nets = [];

            foreach ($original->lines as $line) {
                $nets[$line->sku_id] = ($nets[$line->sku_id] ?? 0) + (int) $line->quantity_delta;
            }

            foreach ($nets as $skuId => $delta) {
                if ($delta === 0) {
                    continue;
                }

                AdjustmentLine::query()->create([
                    'adjustment_id' => $reversal->id,
                    'sku_id' => $skuId,
                    'expected_quantity' => $this->currentQuantity($original->rack_id, (int) $skuId),
                    'quantity_delta' => -$delta,
                    'pieces' => abs($delta),
                    'scan_barcode' => null,
                    'pack_type' => 'reversal',
                    'pack_count' => 1,
                ]);
            }

            if ($reversal->lines()->count() === 0) {
                throw new InventoryException('There is nothing to reverse.');
            }

            return $this->post($reversal, $user, $key);
        });
    }

    private function addDeltaLine(
        Adjustment $adjustment,
        Sku $sku,
        int $delta,
        string $barcode,
        string $packType,
        int $packSize,
        int $packCount,
        int $pieces,
    ): void {
        $existing = $adjustment->lines()->where('sku_id', $sku->id)->first();

        AdjustmentLine::query()->create([
            'adjustment_id' => $adjustment->id,
            'sku_id' => $sku->id,
            'expected_quantity' => $existing->expected_quantity ?? $this->currentQuantity($adjustment->rack_id, $sku->id),
            'quantity_delta' => $delta,
            'scan_barcode' => $barcode,
            'pack_type' => $packType,
            'pack_size' => $packSize,
            'pack_count' => $packCount,
            'pieces' => $pieces,
        ]);
    }

    private function currentQuantity(int $rackId, int $skuId): int
    {
        return (int) (StockBalance::query()
            ->where('rack_id', $rackId)
            ->where('sku_id', $skuId)
            ->value('quantity') ?? 0);
    }

    private function assertCanAdjust(User $user): void
    {
        if (! $user->canAdjustStock()) {
            abort(403, 'You are not allowed to adjust stock.');
        }
    }

    private function guardDraftUser(Adjustment $adjustment, User $user): void
    {
        $this->assertCanAdjust($user);
        $this->access->authorize($user, $adjustment->location_id);
    }

    private function draft(Adjustment $adjustment): Adjustment
    {
        $locked = Adjustment::query()->whereKey($adjustment->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== 'draft') {
            throw new InventoryException('This adjustment is already posted and cannot be changed.');
        }

        return $locked;
    }
}
