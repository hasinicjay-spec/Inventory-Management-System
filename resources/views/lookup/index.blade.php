@extends('layouts.app')
@section('content')
    <h1 class="text-3xl font-semibold">Stock lookup</h1>
    <form method="GET" class="scan-well mt-4 p-4">
        <input data-scan-input class="field font-mono text-lg" name="q" value="{{ $q }}" placeholder="Style, barcode, colour or size" autocomplete="off" autofocus>
        <button class="btn btn-primary mt-3" type="submit">Look up</button>
    </form>
    @if ($rack)
        <h2 class="mt-6 text-xl font-semibold">Rack {{ $rack->code }}</h2>
        <div class="mt-2 grid gap-2">
            @forelse ($rackBalances as $balance)
                <a class="card px-4 py-3" href="{{ route('lookup.show', $balance->sku) }}">{{ $balance->sku->label() }} · {{ $balance->quantity }} pieces</a>
            @empty
                <p class="text-stone-500">This rack is empty.</p>
            @endforelse
        </div>
    @endif
    <div class="mt-6 grid gap-2">
        @foreach ($skus as $sku)
            <a class="card flex justify-between px-4 py-3" href="{{ route('lookup.show', $sku) }}">
                <span>{{ $sku->label() }}</span>
                <span class="font-mono text-sm">{{ $sku->unit_barcode }}</span>
            </a>
        @endforeach
    </div>
@endsection
