@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">{{ $person->name }}</h1>
    <form method="POST" action="{{ route('users.update', $person) }}" class="card mt-6 grid gap-3 p-5 md:grid-cols-2" data-no-refocus>
        @csrf @method('PUT')
        <input class="field" name="name" value="{{ $person->name }}" required data-no-refocus>
        <input class="field" name="email" type="email" value="{{ $person->email }}" required data-no-refocus>
        <input class="field" name="password" type="password" placeholder="New password, optional" data-no-refocus>
        <input class="field" name="password_confirmation" type="password" placeholder="Confirm new password" data-no-refocus>
        <select class="field" name="role" data-no-refocus>
            @foreach (['admin' => 'Admin', 'warehouse' => 'Warehouse staff', 'store' => 'Store staff'] as $value => $label)
                <option value="{{ $value }}" @selected($person->role === $value)>{{ $label }}</option>
            @endforeach
        </select>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="can_adjust" value="1" @checked($person->can_adjust)> Can adjust stock</label>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($person->is_active)> Active</label>
        <div class="md:col-span-2 flex flex-wrap gap-3 text-sm">
            @foreach ($locations as $location)
                <label><input type="checkbox" name="location_ids[]" value="{{ $location->id }}" @checked($person->locations->contains($location))> {{ $location->name }}</label>
            @endforeach
        </div>
        <button class="btn btn-primary w-fit" type="submit">Save user</button>
    </form>
@endsection
