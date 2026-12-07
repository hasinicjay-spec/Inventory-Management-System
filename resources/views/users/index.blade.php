@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Users</h1>
    <form method="POST" action="{{ route('users.store') }}" class="card mt-6 grid gap-3 p-5 md:grid-cols-2" data-no-refocus>
        @csrf
        <input class="field" name="name" placeholder="Name" required data-no-refocus>
        <input class="field" name="email" type="email" placeholder="Email" required data-no-refocus>
        <input class="field" name="password" type="password" placeholder="Password, 12 or more" required data-no-refocus>
        <input class="field" name="password_confirmation" type="password" placeholder="Confirm password" required data-no-refocus>
        <select class="field" name="role" data-no-refocus>
            <option value="warehouse">Warehouse staff</option>
            <option value="store">Store staff</option>
            <option value="admin">Admin</option>
        </select>
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="can_adjust" value="1"> Can adjust stock</label>
        <div class="md:col-span-2 flex flex-wrap gap-3 text-sm">
            @foreach ($locations as $location)
                <label><input type="checkbox" name="location_ids[]" value="{{ $location->id }}"> {{ $location->name }}</label>
            @endforeach
        </div>
        <button class="btn btn-primary w-fit" type="submit">Create user</button>
    </form>
    <div class="mt-6 grid gap-2">
        @foreach ($users as $person)
            <a class="card flex justify-between px-4 py-3" href="{{ route('users.edit', $person) }}">
                <span>{{ $person->name }} · {{ $person->email }}</span>
                <span class="text-sm text-stone-500">{{ $person->roleLabel() }}{{ $person->is_active ? '' : ' · inactive' }}</span>
            </a>
        @endforeach
    </div>
@endsection
