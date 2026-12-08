<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TransferResolution extends Model
{
    protected $guarded = ['id'];

    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }

    public function returnRack(): BelongsTo
    {
        return $this->belongsTo(Rack::class, 'return_rack_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
