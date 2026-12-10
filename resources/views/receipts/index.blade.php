@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Receive from factory</h1>
    <p class="mt-2 max-w-2xl text-stone-600">Goods from Sarathee Factory are received into a warehouse slot. Scan the slot, then scan the dozen. One dozen is 12 pieces of the same style, colour and size.</p>
    <form method="POST" action="{{ route('receipts.store') }}" class="card mt-6 grid gap-3 p-5 sm:grid-cols-[1fr_1fr_auto] sm:items-end" data-no-refocus>
        @csrf
        <label class="block text-sm">Receiving location
            <select class="field mt-1" name="location_id" data-no-refocus required>
                @foreach ($locations as $location)
                    <option value="{{ $location->id }}">{{ $location->name }}</option>
                @endforeach
            </select>
        </label>
        <label class="block text-sm">Factory delivery note
            <input class="field mt-1" name="factory_reference" data-no-refocus required maxlength="120">
        </label>
        <button class="btn btn-primary" type="submit">Start receipt</button>
    </form>
    <div class="mt-6 grid gap-3">
        @foreach ($receipts as $receipt)
            <a class="card flex items-center justify-between px-4 py-3" href="{{ route('receipts.show', $receipt) }}">
                <span>
                    <span class="font-semibold">{{ $receipt->number ?? 'Draft' }}</span>
                    <span class="text-stone-500"> · {{ $receipt->location->name }} · {{ $receipt->factory_reference }}</span>
                </span>
                <span class="text-xs uppercase tracking-wide text-stone-500">{{ $receipt->status }}</span>
            </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $receipts->links() }}</div>
@endsection
