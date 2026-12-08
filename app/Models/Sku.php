<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Sku extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function aliases(): HasMany
    {
        return $this->hasMany(BarcodeAlias::class);
    }

    public function packs(): HasMany
    {
        return $this->hasMany(PackDefinition::class);
    }

    public function label(): string
    {
        return $this->style_number.' · '.$this->colour.' · '.$this->size;
    }
}
