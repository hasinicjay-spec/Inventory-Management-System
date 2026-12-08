@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Receive a transfer</h1>
    <p class="mt-2 max-w-2xl text-stone-600">Scan the TOG. Then scan the rack and only the pieces that arrived. Packs and singles of the same SKU both count.</p>
    <form method="POST" action="{{ route('receiving.open') }}" class="scan-well mt-6 p-5">
        @csrf
        <input data-scan-input class="field font-mono text-lg" name="barcode" placeholder="Scan TOG barcode" autocomplete="off" autofocus>
        <button class="btn btn-primary mt-3" type="submit">Open</button>
    </form>
    <div class="mt-6 grid gap-3">
        @forelse ($incoming as $transfer)
            <form method="POST" action="{{ route('receiving.open') }}">
                @csrf
                <input type="hidden" name="barcode" value="{{ $transfer->number }}">
                <button class="card flex w-full items-center justify-between px-4 py-3 text-left" type="submit">
                    <span><span class="font-semibold">{{ $transfer->number }}</span> <span class="text-stone-500">{{ $transfer->source->name }} → {{ $transfer->destination->name }}</span></span>
                    <span class="text-xs uppercase tracking-wide">{{ str_replace('_', ' ', $transfer->status) }}</span>
                </button>
            </form>
        @empty
            <p class="text-stone-500">No open transfers for your locations.</p>
        @endforelse
    </div>
@endsection
