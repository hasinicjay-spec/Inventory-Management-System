<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Location extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function racks(): HasMany
    {
        return $this->hasMany(Rack::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class);
    }

    public function isWarehouse(): bool
    {
        return $this->type === 'warehouse';
    }

    public function typeLabel(): string
    {
        return $this->isWarehouse() ? 'Warehouse' : 'Store';
    }
}
