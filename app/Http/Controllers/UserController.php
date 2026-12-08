<?php

namespace App\Http\Controllers;

use App\Exceptions\InventoryException;
use App\Http\Controllers\Concerns\RunsInventory;
use App\Models\Location;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    use RunsInventory;

    public function index(): View
    {
        return view('users.index', [
            'users' => User::query()->with('locations')->orderBy('name')->get(),
            'locations' => Location::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, true);

        return $this->guard(function () use ($data): RedirectResponse {
            $user = User::query()->create([
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'role' => $data['role'],
                'can_adjust' => $data['role'] === User::Admin || ($data['can_adjust'] ?? false),
                'is_active' => true,
            ]);

            $this->syncLocations($user, $data);

            return back()->with('status', $user->name.' can sign in.');
        });
    }

    public function edit(User $user): View
    {
        return view('users.edit', [
            'person' => $user->load('locations'),
            'locations' => Location::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $this->validated($request, false, $user);

        return $this->guard(function () use ($request, $user, $data): RedirectResponse {
            if ($user->is($request->user()) && $data['role'] !== User::Admin) {
                throw new InventoryException('You cannot remove your own admin access.');
            }

            if ($user->is($request->user()) && ! $request->boolean('is_active')) {
                throw new InventoryException('You cannot deactivate your own account.');
            }

            $user->name = $data['name'];
            $user->email = $data['email'];
            $user->role = $data['role'];
            $user->can_adjust = $data['role'] === User::Admin || $request->boolean('can_adjust');
            $user->is_active = $request->boolean('is_active');

            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }

            $user->save();
            $this->syncLocations($user, $data);

            return back()->with('status', 'User updated.');
        });
    }

    private function validated(Request $request, bool $creating, ?User $user = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user)],
            'password' => [$creating ? 'required' : 'nullable', 'string', 'min:12', 'confirmed'],
            'role' => ['required', Rule::in([User::Admin, User::Warehouse, User::Store])],
            'can_adjust' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'location_ids' => ['nullable', 'array'],
            'location_ids.*' => ['integer', 'exists:locations,id'],
        ]);
    }

    private function syncLocations(User $user, array $data): void
    {
        $ids = $data['location_ids'] ?? [];

        if ($user->role !== User::Admin && $ids === []) {
            throw new InventoryException('Warehouse and store staff need at least one location.');
        }

        $user->locations()->sync($user->role === User::Admin ? $ids : $ids);
    }
}
