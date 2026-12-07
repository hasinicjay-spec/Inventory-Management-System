<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

class StockLedger extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'quantity_delta' => 'integer',
            'balance_before' => 'integer',
            'balance_after' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new RuntimeException('The stock ledger is append-only.');
        });

        static::deleting(function (): void {
            throw new RuntimeException('The stock ledger is append-only.');
        });
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function rack(): BelongsTo
    {
        return $this->belongsTo(Rack::class);
    }

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function documentUrl(): ?string
    {
        return match ($this->document_type) {
            'goods_receipt' => route('receipts.show', $this->document_id),
            'transfer' => route('transfers.show', $this->document_id),
            'transfer_receipt' => route('receiving.show', $this->document_id),
            'rack_move' => route('moves.show', $this->document_id),
            'adjustment' => route('adjustments.show', $this->document_id),
            'transfer_resolution' => $this->transfer_id ? route('transfers.show', $this->transfer_id) : null,
            default => null,
        };
    }

    public function documentLabel(): string
    {
        return match ($this->document_type) {
            'goods_receipt' => 'Goods received note',
            'transfer' => 'Transfer of goods',
            'transfer_receipt' => 'Store receipt',
            'rack_move' => 'Rack move',
            'adjustment' => 'Adjustment',
            'transfer_resolution' => 'Discrepancy',
            default => $this->document_type,
        };
    }
}
