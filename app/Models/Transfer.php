<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Transfer extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'source_location_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'destination_location_id');
    }

    public function currentRack(): BelongsTo
    {
        return $this->belongsTo(Rack::class, 'current_rack_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(TransferLine::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(TransferReceipt::class);
    }

    public function resolutions(): HasMany
    {
        return $this->hasMany(TransferResolution::class);
    }

    public function transitBalances(): HasMany
    {
        return $this->hasMany(TransitBalance::class);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }
}
