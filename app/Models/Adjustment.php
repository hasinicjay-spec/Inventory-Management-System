<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Adjustment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime'];
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function rack(): BelongsTo
    {
        return $this->belongsTo(Rack::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function poster(): BelongsTo
    {
        return $this->belongsTo(User::class, 'posted_by');
    }

    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_adjustment_id');
    }

    public function reversals(): HasMany
    {
        return $this->hasMany(self::class, 'reverses_adjustment_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(AdjustmentLine::class);
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'opening' => 'Opening balance',
            'damage' => 'Damage',
            'loss' => 'Loss',
            'count' => 'Stock count',
            'reversal' => 'Reversal',
            default => $this->type,
        };
    }
}
