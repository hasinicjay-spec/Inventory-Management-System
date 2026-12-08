@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Locations</h1>
    <p class="mt-2 text-stone-600">One main warehouse and three stores. Names can change. Rack codes such as A-02-04 are what the scanner reads.</p>
    <div class="mt-6 grid gap-4">
        @foreach ($locations as $location)
            <section class="card p-5">
                <form method="POST" action="{{ route('locations.update', $location) }}" class="flex flex-wrap items-end gap-3" data-no-refocus>
                    @csrf @method('PUT')
                    <div>
                        <p class="text-xs uppercase tracking-wide text-stone-500">{{ $location->typeLabel() }} · {{ $location->code }}</p>
                        <input class="field mt-1" name="name" value="{{ $location->name }}" data-no-refocus>
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_active" value="1" @checked($location->is_active)> Active</label>
                    <button class="btn btn-quiet" type="submit">Save name</button>
                </form>
                <div class="mt-4 grid gap-2">
                    @foreach ($location->racks as $rack)
                        <form method="POST" action="{{ route('racks.update', $rack) }}" class="grid gap-2 rounded-xl bg-sand p-3 sm:grid-cols-[8rem_1fr_auto_auto_auto] sm:items-center" data-no-refocus>
                            @csrf @method('PUT')
                            <input class="field font-mono" name="code" value="{{ $rack->code }}" data-no-refocus>
                            <input class="field" name="name" value="{{ $rack->name }}" placeholder="Name" data-no-refocus>
                            <label class="text-xs"><input type="checkbox" name="is_default_receiving" value="1" @checked($rack->is_default_receiving)> Default bin</label>
                            <label class="text-xs"><input type="checkbox" name="is_active" value="1" @checked($rack->is_active)> Active</label>
                            <button class="btn btn-quiet" type="submit">Save</button>
                        </form>
                    @endforeach
                </div>
                <form method="POST" action="{{ route('locations.racks.store', $location) }}" class="mt-3 flex flex-wrap gap-2" data-no-refocus>
                    @csrf
                    <input class="field w-40 font-mono" name="code" placeholder="A-04-01" data-no-refocus required>
                    <input class="field w-56" name="name" placeholder="Name" data-no-refocus>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="is_default_receiving" value="1"> Default receiving bin</label>
                    <button class="btn btn-primary" type="submit">Add rack</button>
                </form>
            </section>
        @endforeach
    </div>
@endsection
