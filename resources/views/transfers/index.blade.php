@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Dispatch transfer</h1>
    <p class="mt-2 max-w-2xl text-stone-600">A draft has no stock effect. Confirmation checks each source rack, deducts the pieces, and puts them in transit under a TOG number.</p>
    <form method="POST" action="{{ route('transfers.store') }}" class="card mt-6 grid gap-3 p-5 md:grid-cols-3 md:items-end" data-no-refocus>
        @csrf
        <label class="text-sm">From
            <select class="field mt-1" name="source_location_id" data-no-refocus required>
                @foreach ($sources as $location)
                    <option value="{{ $location->id }}">{{ $location->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-sm">To
            <select class="field mt-1" name="destination_location_id" data-no-refocus required>
                @foreach ($destinations as $location)
                    <option value="{{ $location->id }}">{{ $location->name }}</option>
                @endforeach
            </select>
        </label>
        <button class="btn btn-primary" type="submit">Start draft</button>
    </form>
    <div class="mt-6 grid gap-3">
        @foreach ($transfers as $transfer)
            <a class="card flex items-center justify-between px-4 py-3" href="{{ route('transfers.show', $transfer) }}">
                <span><span class="font-semibold">{{ $transfer->number ?? 'Draft' }}</span> <span class="text-stone-500">{{ $transfer->source->name }} → {{ $transfer->destination->name }}</span></span>
                <span class="text-xs uppercase tracking-wide text-stone-500">{{ str_replace('_', ' ', $transfer->status) }}</span>
            </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $transfers->links() }}</div>
@endsection
