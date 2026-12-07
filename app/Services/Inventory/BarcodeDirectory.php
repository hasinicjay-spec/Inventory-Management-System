<?php

namespace App\Services\Inventory;

use App\Exceptions\InventoryException;
use App\Models\BarcodeRegistry;

class BarcodeDirectory
{
    public function available(string $barcode): bool
    {
        return ! BarcodeRegistry::query()->whereKey($barcode)->exists();
    }

    public function assertAvailable(string $barcode): void
    {
        if (! $this->available($barcode)) {
            throw new InventoryException("Barcode {$barcode} is already used.");
        }
    }

    public function register(string $barcode, string $kind, string $ownerType, int $ownerId): void
    {
        $existing = BarcodeRegistry::query()->find($barcode);

        if ($existing) {
            if ($existing->owner_type === $ownerType && (int) $existing->owner_id === $ownerId) {
                $existing->kind = $kind;
                $existing->save();

                return;
            }

            throw new InventoryException("Barcode {$barcode} is already used.");
        }

        BarcodeRegistry::query()->create([
            'barcode' => $barcode,
            'kind' => $kind,
            'owner_type' => $ownerType,
            'owner_id' => $ownerId,
        ]);
    }

    public function forget(string $barcode): void
    {
        BarcodeRegistry::query()->whereKey($barcode)->delete();
    }
}
