<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RackMoveLine extends Model
{
    protected $guarded = ['id'];

    public function move(): BelongsTo
    {
        return $this->belongsTo(RackMove::class, 'rack_move_id');
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }
}
