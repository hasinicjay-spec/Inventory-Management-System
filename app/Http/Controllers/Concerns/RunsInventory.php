<?php

namespace App\Http\Controllers\Concerns;

use App\Exceptions\InventoryException;
use App\Services\Inventory\PostResult;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

trait RunsInventory
{
    protected function guard(Closure $callback): RedirectResponse
    {
        try {
            return $callback();
        } catch (InventoryException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }
    }

    protected function token(string $name): string
    {
        $token = session($name);

        if (! is_string($token) || $token === '') {
            $token = (string) Str::uuid();
            session([$name => $token]);
        }

        return $token;
    }

    protected function posted(PostResult $result, string $name, string $created, string $showRoute): RedirectResponse
    {
        session()->forget($name);

        return redirect()
            ->route($showRoute, $result->document)
            ->with('status', $result->alreadyPosted ? 'Already posted. Stock was not changed again.' : $created);
    }
}
