@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Rack move</h1>
    <p class="mt-2 text-stone-600">Move pieces between racks in the same location. Nothing moves until you post.</p>
    <form method="POST" action="{{ route('moves.store') }}" class="card mt-6 grid gap-3 p-5 md:grid-cols-4 md:items-end" data-no-refocus>
        @csrf
        <label class="text-sm md:col-span-4">Location
            <select class="field mt-1" name="location_id" data-no-refocus required>
                @foreach ($locations as $location)
                    <option value="{{ $location->id }}">{{ $location->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">From rack
            <select class="field mt-1" name="from_rack_id" data-no-refocus required>
                @foreach ($locations as $location)
                    @foreach ($location->racks as $rack)
                        <option value="{{ $rack->id }}">{{ $location->code }} {{ $rack->code }}</option>
                    @endforeach
                @endforeach
            </select>
        </label>
        <label class="text-sm">To rack
            <select class="field mt-1" name="to_rack_id" data-no-refocus required>
                @foreach ($locations as $location)
                    @foreach ($location->racks as $rack)
                        <option value="{{ $rack->id }}">{{ $location->code }} {{ $rack->code }}</option>
                    @endforeach
                @endforeach
            </select>
        </label>
        <button class="btn btn-primary" type="submit">Start move</button>
    </form>
    <div class="mt-6 grid gap-3">
        @foreach ($moves as $move)
            <a class="card flex justify-between px-4 py-3" href="{{ route('moves.show', $move) }}">
                <span>{{ $move->number ?? 'Draft' }} · {{ $move->fromRack->code }} → {{ $move->toRack->code }}</span>
                <span class="text-xs uppercase">{{ $move->status }}</span>
            </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $moves->links() }}</div>
@endsection
