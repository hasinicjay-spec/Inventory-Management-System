<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PackDefinition extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'pack_size' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function sku(): BelongsTo
    {
        return $this->belongsTo(Sku::class);
    }
}
