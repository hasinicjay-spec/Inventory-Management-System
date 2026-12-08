<?php

namespace App\Services\Inventory;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class LocationAccess
{
    public function allows(User $user, int $locationId): bool
    {
        if (! $user->is_active) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        return $user->locations()->whereKey($locationId)->exists();
    }

    /**
     * @return list<int>|null null means every location
     */
    public function ids(User $user): ?array
    {
        if ($user->isAdmin()) {
            return null;
        }

        return $user->locations()->pluck('locations.id')->map(fn ($id): int => (int) $id)->all();
    }

    public function authorize(User $user, int $locationId): void
    {
        if (! $this->allows($user, $locationId)) {
            abort(403, 'You cannot access that location.');
        }
    }

    public function authorizeAny(User $user, int ...$locationIds): void
    {
        foreach ($locationIds as $locationId) {
            if ($this->allows($user, $locationId)) {
                return;
            }
        }

        abort(403, 'You cannot access that location.');
    }

    public function scopeLocations(Builder $query, User $user, string $column = 'location_id'): Builder
    {
        $ids = $this->ids($user);

        if ($ids === null) {
            return $query;
        }

        return $query->whereIn($column, $ids === [] ? [-1] : $ids);
    }
}
