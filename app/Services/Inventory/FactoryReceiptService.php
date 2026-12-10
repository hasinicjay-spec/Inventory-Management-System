<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptLine;
use App\Models\Location;
use App\Models\Rack;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FactoryReceiptService
{
    public function __construct(
        private readonly LocationAccess $access,
        private readonly BarcodeResolver $resolver,
        private readonly BarcodeDirectory $directory,
        private readonly StockMutator $stock,
        private readonly DocumentNumberer $numbers,
    ) {}

    public function start(User $user, int $locationId, string $factoryReference): GoodsReceipt
    {
        $this->access->authorize($user, $locationId);

        $location = Location::query()->findOrFail($locationId);

        if (! $location->is_active) {
            throw new InventoryException('That location is inactive.');
        }

        $reference = trim($factoryReference);

        if ($reference === '') {
            throw new InventoryException('Enter the factory delivery-note reference.');
        }

        return GoodsReceipt::query()->create([
            'status' => 'draft',
            'location_id' => $location->id,
            'factory_reference' => $reference,
            'user_id' => $user->id,
        ]);
    }

    /**
     * @return array{barcode: string, label: string, pack_count: int, pieces: int}|null
     */
    public function scan(GoodsReceipt $receipt, string $barcode, int $packCount, User $user, bool $asDozen = false): ?array
    {
        $this->access->authorize($user, $receipt->location_id);

        if ($packCount < 1 || $packCount > 9999) {
            throw new InventoryException('Quantity must be a whole number from 1 to 9999.');
        }

        return DB::transaction(function () use ($receipt, $barcode, $packCount, $user, $asDozen): ?array {
            $receipt = $this->draft($receipt);
            $resolved = $this->requireKnown($barcode);

            if ($resolved->kind === 'rack') {
                $rack = $this->selectRack($receipt, $resolved->rack, $user);

                return $this->placePending($receipt, $rack);
            }

            if (in_array($resolved->kind, ['transfer', 'goods_receipt', 'document'], true)) {
                throw new InventoryException('That barcode is a document, not goods. Nothing was posted.');
            }

            $rack = $receipt->currentRack;

            if (! $rack || ! $rack->is_active) {
                session()->put($this->pendingKey($receipt->id), [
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

            return $this->recordLines($receipt, $rack, $resolved, $packCount, $asDozen);
        });
    }

    public function placePending(GoodsReceipt $receipt, Rack $rack): ?array
    {
        $pending = session()->get($this->pendingKey($receipt->id));

        if (! is_array($pending)) {
            return null;
        }

        $resolved = $this->requireKnown((string) $pending['barcode']);
        $result = $this->recordLines(
            $receipt,
            $rack,
            $resolved,
            (int) $pending['pack_count'],
            (bool) ($pending['as_dozen'] ?? false),
        );
        session()->forget($this->pendingKey($receipt->id));

        return $result;
    }

    public function selectRack(GoodsReceipt $receipt, Rack|int $rack, User $user): Rack
    {
        $this->access->authorize($user, $receipt->location_id);

        $rack = $rack instanceof Rack ? $rack : Rack::query()->findOrFail($rack);

        return DB::transaction(function () use ($receipt, $rack): Rack {
            $receipt = $this->draft($receipt);

            if ((int) $rack->location_id !== (int) $receipt->location_id || ! $rack->is_active) {
                throw new InventoryException('That rack is not an active rack at this receiving location. Nothing was posted.');
            }

            $receipt->current_rack_id = $rack->id;
            $receipt->save();

            return $rack;
        });
    }

    /**
     * @return array{barcode: string, label: string, pack_count: int, pieces: int}
     */
    private function recordLines(GoodsReceipt $receipt, Rack $rack, ResolvedScan $resolved, int $packCount, bool $asDozen): array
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

            GoodsReceiptLine::query()->create([
                'goods_receipt_id' => $receipt->id,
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

    private function pendingKey(int $receiptId): string
    {
        return 'pending.receipt.'.$receiptId;
    }

    public function removeScan(GoodsReceipt $receipt, string $scanGroup, User $user): void
    {
        $this->access->authorize($user, $receipt->location_id);

        DB::transaction(function () use ($receipt, $scanGroup): void {
            $receipt = $this->draft($receipt);
            $receipt->lines()->where('scan_group', $scanGroup)->delete();
        });
    }

    public function post(GoodsReceipt $receipt, User $user, string $key): PostResult
    {
        $this->access->authorize($user, $receipt->location_id);

        try {
            return DB::transaction(function () use ($receipt, $user, $key): PostResult {
                $receipt = GoodsReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

                if ($receipt->status !== 'draft') {
                    return new PostResult($receipt, true);
                }

                $lines = $receipt->lines()->get();

                if ($lines->isEmpty()) {
                    throw new InventoryException('Scan at least one item before posting.');
                }

                $receipt->idempotency_key = $key;
                $receipt->save();

                $grouped = [];

                foreach ($lines as $line) {
                    $bucket = $line->rack_id.'-'.$line->sku_id;
                    $grouped[$bucket]['rack_id'] = $line->rack_id;
                    $grouped[$bucket]['sku_id'] = $line->sku_id;
                    $grouped[$bucket]['pieces'] = ($grouped[$bucket]['pieces'] ?? 0) + (int) $line->pieces;
                }

                $moves = [];

                foreach ($grouped as $group) {
                    $moves[] = [
                        'bucket' => 'on_hand',
                        'rack_id' => $group['rack_id'],
                        'location_id' => $receipt->location_id,
                        'sku_id' => $group['sku_id'],
                        'delta' => $group['pieces'],
                        'document_type' => 'goods_receipt',
                        'document_id' => $receipt->id,
                        'note' => 'Factory receipt '.$receipt->factory_reference,
                    ];
                }

                $this->stock->apply($moves, 'grn:'.$receipt->id, $user->id);

                $receipt->number = $this->numbers->next('GRN');
                $receipt->status = 'posted';
                $receipt->posted_by = $user->id;
                $receipt->posted_at = now();
                $receipt->save();

                $this->directory->register($receipt->number, 'document', GoodsReceipt::class, $receipt->id);

                return new PostResult($receipt->fresh(), false);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = GoodsReceipt::query()->where('idempotency_key', $key)->first();

            if ($existing) {
                return new PostResult($existing, true);
            }

            throw $exception;
        }
    }

    private function draft(GoodsReceipt $receipt): GoodsReceipt
    {
        $locked = GoodsReceipt::query()->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== 'draft') {
            throw new InventoryException('This goods received note is already posted and cannot be changed.');
        }

        return $locked;
    }

    private function requireKnown(string $barcode): ResolvedScan
    {
        $resolved = $this->resolver->resolve($barcode);

        if (! $resolved) {
            $shown = trim($barcode);
            throw new InventoryException("Unknown barcode {$shown}. Nothing was posted.");
        }

        return $resolved;
    }
}
