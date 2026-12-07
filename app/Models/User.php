<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'role', 'can_adjust', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const Admin = 'admin';

    public const Warehouse = 'warehouse';

    public const Store = 'store';

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'can_adjust' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class);
    }

    public function isAdmin(): bool
    {
        return $this->role === self::Admin;
    }

    public function canAdjustStock(): bool
    {
        return $this->isAdmin() || $this->can_adjust;
    }

    public function roleLabel(): string
    {
        return match ($this->role) {
            self::Admin => 'Admin',
            self::Warehouse => 'Warehouse staff',
            self::Store => 'Store staff',
            default => $this->role,
        };
    }
}
