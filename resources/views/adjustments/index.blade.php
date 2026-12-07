@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Adjustments</h1>
    <p class="mt-2 max-w-2xl text-stone-600">Opening balances, damage, loss and stock counts. A count shows the system quantity, what you counted, and the difference. Posting checks the balance again so a recent movement cannot be overwritten.</p>
    <form method="POST" action="{{ route('adjustments.store') }}" class="card mt-6 grid gap-3 p-5 md:grid-cols-2" data-no-refocus>
        @csrf
        <label class="text-sm">Location
            <select class="field mt-1" name="location_id" data-no-refocus required>
                @foreach ($locations as $location)
                    <option value="{{ $location->id }}">{{ $location->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">Rack
            <select class="field mt-1" name="rack_id" data-no-refocus required>
                @foreach ($locations as $location)
                    @foreach ($location->racks as $rack)
                        <option value="{{ $rack->id }}">{{ $location->code }} {{ $rack->code }}</option>
                    @endforeach
                @endforeach
            </select>
        </label>
        <label class="text-sm">Type
            <select class="field mt-1" name="type" data-no-refocus>
                <option value="opening">Opening balance</option>
                <option value="damage">Damage</option>
                <option value="loss">Loss</option>
                <option value="count">Stock count</option>
            </select>
        </label>
        <label class="text-sm">Reason
            <input class="field mt-1" name="reason" data-no-refocus required>
        </label>
        <button class="btn btn-primary w-fit" type="submit">Start adjustment</button>
    </form>
    <div class="mt-6 grid gap-3">
        @foreach ($adjustments as $adjustment)
            <a class="card flex justify-between px-4 py-3" href="{{ route('adjustments.show', $adjustment) }}">
                <span>{{ $adjustment->number ?? 'Draft' }} · {{ $adjustment->typeLabel() }} · {{ $adjustment->rack->code }}</span>
                <span class="text-xs uppercase">{{ $adjustment->status }}</span>
            </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $adjustments->links() }}</div>
@endsection
